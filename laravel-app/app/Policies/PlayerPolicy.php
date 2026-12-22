<?php

namespace App\Policies;

use App\Models\Player;
use App\Models\User;

class PlayerPolicy
{
    public function view(User $user, Player $player): bool
    {
        return $player->team->captain_user_id === $user->id || $user->hasPermission('players.review');
    }

    public function update(User $user, Player $player): bool
    {
        return $player->team->captain_user_id === $user->id && $user->hasRole('CAPTAIN');
    }

    public function review(User $user, Player $player): bool
    {
        return $user->hasPermission('players.review');
    }

    /** Full private record (MyKad, contact, SPM number). Marshals never qualify. */
    public function viewPrivate(User $user, Player $player): bool
    {
        return $user->hasPermission('players.view_private') || $player->team->captain_user_id === $user->id;
    }
}
