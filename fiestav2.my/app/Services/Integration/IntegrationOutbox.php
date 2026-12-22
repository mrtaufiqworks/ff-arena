<?php

namespace App\Services\Integration;

use App\Exceptions\IntegrationException;
use App\Models\IntegrationJob;
use App\Services\AuditLogger;
use App\Services\Crypto\AeadCipher;
use App\Services\Vault\DocumentVault;
use App\Services\Vault\PrivateDataStore;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Transactional outbox for MySQL → Google Sheets / Drive (spec §5.5).
 *
 * 1. Business code calls enqueue() INSIDE its MySQL transaction, so the job row
 *    commits atomically with the operational record.
 * 2. After commit, processEntity() attempts delivery immediately (short budget);
 *    the cron worker (ffarena:sync, every 5 minutes) retries the rest with
 *    exponential backoff.
 * 3. Idempotency keys are unique; vault writes are upserts keyed by record ID,
 *    so a retried job cannot create duplicate rows.
 * 4. Encrypted payloads are deleted as soon as the job succeeds.
 */
class IntegrationOutbox
{
    public const VAULT_UPSERT = 'VAULT_UPSERT';
    public const VAULT_DELETE = 'VAULT_DELETE';
    public const DOCUMENT_UPLOAD = 'DOCUMENT_UPLOAD';
    public const DOCUMENT_DELETE = 'DOCUMENT_DELETE';

    public function __construct(
        private readonly PrivateDataStore $store,
        private readonly DocumentVault $documents,
        private readonly SyncCompletionHandler $completion,
        private readonly AuditLogger $audit,
    ) {}

    public function enqueue(string $type, string $entityType, string $entityId, string $idempotencyKey, array $payload = [], ?string $target = null): IntegrationJob
    {
        $existing = IntegrationJob::where('idempotency_key', $idempotencyKey)->first();
        if ($existing) {
            return $existing;
        }
        $job = new IntegrationJob;
        $job->forceFill([
            'idempotency_key' => $idempotencyKey,
            'type' => $type,
            'target' => $target,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'payload_enc' => $payload ? AeadCipher::forPurpose('data')->encrypt(json_encode($payload, JSON_THROW_ON_ERROR), $idempotencyKey) : null,
            'status' => 'PENDING',
            'available_at' => now(),
        ])->save();

        return $job;
    }

    /** Try to deliver all pending jobs for one entity right now (called after commit). */
    public function processEntity(string $entityType, string $entityId): void
    {
        if (! config('ffarena.integration.process_inline')) {
            return;
        }
        $jobs = IntegrationJob::where('entity_type', $entityType)->where('entity_id', $entityId)
            ->where('status', 'PENDING')->where('available_at', '<=', now())->orderBy('created_at')->get();
        foreach ($jobs as $job) {
            $this->attempt($job);
        }
    }

    /** Cron worker entry point with a strict time budget (shared hosting friendly). */
    public function processDue(int $budgetSeconds, int $limit = 200): array
    {
        $deadline = microtime(true) + $budgetSeconds;
        $stats = ['processed' => 0, 'done' => 0, 'failed' => 0];
        $ids = IntegrationJob::where('status', 'PENDING')->where('available_at', '<=', now())
            ->orderBy('available_at')->limit($limit)->pluck('id');
        foreach ($ids as $id) {
            if (microtime(true) > $deadline) {
                break;
            }
            $job = IntegrationJob::find($id);
            if (! $job) {
                continue;
            }
            $stats['processed']++;
            $this->attempt($job) ? $stats['done']++ : $stats['failed']++;
        }
        // Recover jobs stuck in PROCESSING after a crashed worker.
        IntegrationJob::where('status', 'PROCESSING')->where('locked_until', '<', now())
            ->update(['status' => 'PENDING']);

        return $stats;
    }

    /** Admin "retry now": reset a FAILED job for another round of attempts. */
    public function retry(IntegrationJob $job): bool
    {
        if (! in_array($job->status, ['FAILED', 'PENDING'], true)) {
            return false;
        }
        $job->forceFill(['status' => 'PENDING', 'attempts' => 0, 'available_at' => now(), 'last_error' => null])->save();
        $this->audit->log('integration.retry', 'integration_job', $job->id);

        return $this->attempt($job->fresh());
    }

    public function attempt(IntegrationJob $job): bool
    {
        // Claim atomically so two workers never process the same job.
        $claimed = IntegrationJob::where('id', $job->id)->where('status', 'PENDING')
            ->update(['status' => 'PROCESSING', 'locked_until' => now()->addMinutes(5), 'attempts' => DB::raw('attempts + 1')]);
        if ($claimed !== 1) {
            return false;
        }
        $job->refresh();

        try {
            $payload = $job->payload_enc
                ? json_decode(AeadCipher::forPurpose('data')->decrypt($job->payload_enc, $job->idempotency_key), true, 512, JSON_THROW_ON_ERROR)
                : [];
            $this->execute($job, $payload);

            $job->forceFill(['status' => 'DONE', 'payload_enc' => null, 'completed_at' => now(), 'locked_until' => null, 'last_error' => null])->save();
            $this->completion->jobSucceeded($job);

            return true;
        } catch (Throwable $e) {
            $retryable = ! ($e instanceof IntegrationException) || $e->retryable;
            $exhausted = $job->attempts >= config('ffarena.integration.max_attempts');
            $delay = min(3600, config('ffarena.integration.base_backoff_seconds') * (2 ** max(0, $job->attempts - 1)));
            $message = $e instanceof IntegrationException ? $e->getMessage() : class_basename($e).': integration error';
            $job->forceFill([
                'status' => ($exhausted || ! $retryable) ? 'FAILED' : 'PENDING',
                'available_at' => now()->addSeconds($delay),
                'locked_until' => null,
                'last_error' => mb_substr($message, 0, 480),
            ])->save();
            Log::warning('Integration job failed', ['job' => $job->id, 'type' => $job->type, 'attempts' => $job->attempts, 'error' => $message]);
            if ($job->status === 'FAILED') {
                $this->completion->jobFailed($job);
                $this->audit->log('integration.failed', 'integration_job', $job->id, null, ['type' => $job->type, 'entity' => $job->entity_type], $message);
            }

            return false;
        }
    }

    private function execute(IntegrationJob $job, array $payload): void
    {
        match ($job->type) {
            self::VAULT_UPSERT => $this->store->upsert($job->target, $payload['record_id'], $payload['fields']),
            self::VAULT_DELETE => $this->store->delete($job->target, $payload['record_id']),
            self::DOCUMENT_UPLOAD => app(DocumentService::class)->deliverStaged($payload['document_id'], $payload['owner_code'] ?? '', $payload['original_filename'] ?? ''),
            self::DOCUMENT_DELETE => app(DocumentService::class)->deleteFromVault($payload['document_id']),
            default => throw new IntegrationException("Unknown job type {$job->type}", false),
        };
    }

    /** @return array{pending:int, failed:int, done_24h:int} */
    public function health(): array
    {
        return [
            'pending' => IntegrationJob::whereIn('status', ['PENDING', 'PROCESSING'])->count(),
            'failed' => IntegrationJob::where('status', 'FAILED')->count(),
            'done_24h' => IntegrationJob::where('status', 'DONE')->where('completed_at', '>=', now()->subDay())->count(),
        ];
    }
}
