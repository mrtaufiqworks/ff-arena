<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MatchSquad extends Model
{
    protected $fillable = [];

    public function player()
    {
        return $this->belongsTo(Player::class);
    }
}
