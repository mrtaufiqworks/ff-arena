<?php

namespace App\Policies;

use App\Models\Team;
use App\Models\User;

/** Object-level authorisation: a Captain only ever sees their own team (spec §6.4). */
class TeamPolicy
{
    public function view(User $user, Team $team): bool
    {
        return $team->captain_user_id === $user->id || $user->hasPermission('teams.review');
    }

    public function update(User $user, Team $team): bool
    {
        return $team->captain_user_id === $user->id && $user->hasRole('CAPTAIN');
    }

    public function review(User $user, Team $team): bool
    {
        return $user->hasPermission('teams.review');
    }
}
