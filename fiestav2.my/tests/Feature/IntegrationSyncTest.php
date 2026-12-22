<?php

namespace Tests\Feature;

use App\Enums\PlayerStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\IntegrationJob;
use App\Services\Integration\IntegrationOutbox;
use App\Services\Registration\PlayerRegistrationService;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class IntegrationSyncTest extends TestCase
{
    #[Test] public function t061_t063_failed_sync_blocks_approval_then_retry_recovers(): void
    {
        $team = $this->makeApprovedTeam();
        $this->sheets()->failNext = 1; // Google Sheets outage on the first write
        $p = $this->registerPlayer($team, $this->mykad('050315', 1));
        $this->assertSame(PlayerStatus::PENDING_SYNC, $p->status);
        $this->assertTrue(IntegrationJob::where('entity_id', $p->id)->where('status', 'PENDING')->where('attempts', 1)->exists());
        $this->assertNotNull(IntegrationJob::where('entity_id', $p->id)->where('status', 'PENDING')->first()->payload_enc);

        try {
            app(PlayerRegistrationService::class)->approve($p->fresh(), $this->makeAdmin());
            $this->fail('approved while unsynced');
        } catch (BusinessRuleException) {
        }

        IntegrationJob::where('status', 'PENDING')->update(['available_at' => now()->subMinute()]);
        app(IntegrationOutbox::class)->processDue(30);
        $p->refresh();
        $this->assertSame('SYNCED', $p->sync_status);
        $this->assertSame(PlayerStatus::SUBMITTED, $p->status);
        $this->assertSame(0, IntegrationJob::whereNotNull('payload_enc')->where('status', 'DONE')->count()); // payloads purged
    }

    #[Test] public function t062_retries_do_not_duplicate_vault_records(): void
    {
        $team = $this->makeApprovedTeam();
        $p = $this->registerPlayer($team, $this->mykad('050315', 2));
        $count = count($this->sheets()->rows['PRIVATE_PLAYERS']);
        $outbox = app(IntegrationOutbox::class);
        // Re-enqueueing with the same idempotency key returns the existing job.
        $job = IntegrationJob::where('entity_id', $p->id)->where('target', 'PRIVATE_PLAYERS')->first();
        $same = $outbox->enqueue($job->type, 'PLAYER', $p->id, $job->idempotency_key, ['record_id' => $p->id, 'fields' => []], 'PRIVATE_PLAYERS');
        $this->assertSame($job->id, $same->id);
        // Replaying a write is an upsert keyed by record ID.
        app(\App\Services\Vault\PrivateDataStore::class)->upsert('PRIVATE_PLAYERS', $p->id, ['full_name' => 'X']);
        $this->assertCount($count, $this->sheets()->rows['PRIVATE_PLAYERS']);
    }

    #[Test] public function exhausted_jobs_are_marked_failed_and_visible(): void
    {
        config(['ffarena.integration.max_attempts' => 2]);
        $team = $this->makeApprovedTeam();
        $this->sheets()->failNext = 10;
        $p = $this->registerPlayer($team, $this->mykad('050315', 3));
        IntegrationJob::where('status', 'PENDING')->update(['available_at' => now()->subMinute()]);
        app(IntegrationOutbox::class)->processDue(30);
        $this->assertSame('FAILED', $p->fresh()->sync_status);
        $this->assertTrue(IntegrationJob::where('status', 'FAILED')->exists());
        $this->actingAsUser($this->makeAdmin())->get(route('admin.integrations'))->assertOk()->assertSee('Simulated Google Sheets outage');
    }

    #[Test] public function local_encrypted_vault_round_trip(): void
    {
        $dir = storage_path('framework/testing/vault-'.uniqid());
        $t = new \App\Services\Vault\LocalEncryptedSheetTransport($dir);
        $store = new \App\Services\Vault\PrivateDataStore($t);
        $store->upsert('PRIVATE_USERS', 'abc-123', ['user_code' => 'FF27-U-0001', 'full_name' => 'ALI', 'email' => 'ali@example.test']);
        $this->assertSame('ALI', (new \App\Services\Vault\PrivateDataStore($t))->get('PRIVATE_USERS', 'abc-123')['full_name']);
        $this->assertStringNotContainsString('ALI', file_get_contents($dir.'/PRIVATE_USERS/abc-123.ffenc'));
        \Illuminate\Support\Facades\File::deleteDirectory($dir);
    }
}
