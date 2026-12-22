<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SquadAmendment extends Model
{
    protected $fillable = ['team_id', 'player_id', 'action', 'before', 'after', 'user_id'];

    protected function casts(): array
    {
        return ['before' => 'array', 'after' => 'array'];
    }
}
