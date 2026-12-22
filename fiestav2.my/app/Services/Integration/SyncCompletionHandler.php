<?php

namespace App\Services\Integration;

use App\Enums\PlayerStatus;
use App\Models\IntegrationJob;
use App\Models\Player;
use App\Models\PrivateDocument;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Updates operational sync flags once all outbox jobs for an entity have
 * succeeded. A player only leaves PENDING_SYNC when every mandatory private
 * record and document has reached the vault (spec §5.5).
 */
class SyncCompletionHandler
{
    public function jobSucceeded(IntegrationJob $job): void
    {
        if ($this->hasOutstanding($job->entity_type, $job->entity_id)) {
            return;
        }
        DB::transaction(function () use ($job) {
            match ($job->entity_type) {
                'PLAYER' => $this->playerSynced($job->entity_id),
                'USER' => User::where('id', $job->entity_id)->update(['private_sync_status' => 'SYNCED']),
                'DOCUMENT' => PrivateDocument::where('id', $job->entity_id)->update(['sync_status' => 'SYNCED']),
                default => null,
            };
        });
    }

    public function jobFailed(IntegrationJob $job): void
    {
        match ($job->entity_type) {
            'PLAYER' => Player::where('id', $job->entity_id)->update(['sync_status' => 'FAILED']),
            'USER' => User::where('id', $job->entity_id)->update(['private_sync_status' => 'FAILED']),
            'DOCUMENT' => PrivateDocument::where('id', $job->entity_id)->update(['sync_status' => 'FAILED']),
            default => null,
        };
    }

    public function hasOutstanding(string $entityType, string $entityId): bool
    {
        return IntegrationJob::where('entity_type', $entityType)->where('entity_id', $entityId)
            ->whereIn('status', ['PENDING', 'PROCESSING', 'FAILED'])->exists();
    }

    private function playerSynced(string $playerId): void
    {
        $player = Player::lockForUpdate()->find($playerId);
        if (! $player) {
            return;
        }
        $player->sync_status = 'SYNCED';
        if ($player->status === PlayerStatus::PENDING_SYNC) {
            $player->status = PlayerStatus::SUBMITTED;
            $player->submitted_at = now();
        }
        $player->save();
    }
}
