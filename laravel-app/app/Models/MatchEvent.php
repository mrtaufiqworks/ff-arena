<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MatchEvent extends Model
{
    protected $fillable = [];

    public const TYPES = ['GOAL', 'OWN_GOAL', 'PENALTY_GOAL', 'YELLOW', 'RED'];

    protected function casts(): array
    {
        return ['is_void' => 'bool'];
    }

    public function player()
    {
        return $this->belongsTo(Player::class);
    }

    public function team()
    {
        return $this->belongsTo(Team::class);
    }
}
