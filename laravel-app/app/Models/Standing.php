<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Calculated cache — always rebuilt from approved results by StandingsService. */
class Standing extends Model
{
    protected $fillable = [];

    public function team()
    {
        return $this->belongsTo(Team::class);
    }
}
