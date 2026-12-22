<?php

namespace App\Policies;

use App\Models\Player;
use App\Models\PrivateDocument;
use App\Models\Team;
use App\Models\User;

/**
 * Checked before EVERY private file retrieval (spec §5.3).
 * - SPM certificates / receipts: owning Captain or Admin with documents.view
 * - Photos: additionally Marshals (needed for physical identity verification)
 */
class DocumentPolicy
{
    public function view(User $user, PrivateDocument $doc): bool
    {
        if ($user->hasPermission('documents.view')) {
            return true;
        }
        $captainId = match ($doc->owner_type) {
            'TEAM' => Team::whereKey($doc->owner_id)->value('captain_user_id'),
            'PLAYER' => Team::whereKey(Player::whereKey($doc->owner_id)->value('team_id'))->value('captain_user_id'),
            default => null,
        };
        if ($captainId !== null && $captainId === $user->id) {
            return true;
        }

        return $doc->kind === 'PHOTO' && $user->hasPermission('checkin.scan');
    }
}
