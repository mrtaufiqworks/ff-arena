<?php

namespace App\Services;

use App\Models\Team;
use App\Models\User;
use App\Notifications\TournamentNotice;
use Illuminate\Support\Facades\Log;

/**
 * In-app + email notifications (spec §30). Email is queued in the database
 * queue and sent by the cron-triggered worker; a mail failure never blocks
 * the business action and the in-app notification is always stored.
 */
class Notify
{
    public function captain(Team $team, string $key, array $params = []): void
    {
        $this->user($team->captain, $key, $params);
    }

    public function user(?User $user, string $key, array $params = []): void
    {
        if (! $user) {
            return;
        }
        try {
            $user->notify(new TournamentNotice($key, $params));
        } catch (\Throwable $e) {
            Log::warning('Notification dispatch failed', ['key' => $key, 'user' => $user->id, 'error' => class_basename($e)]);
        }
    }
}
