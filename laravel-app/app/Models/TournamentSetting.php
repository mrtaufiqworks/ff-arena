<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TournamentSetting extends Model
{
    protected $fillable = ['tournament_id', 'key', 'value'];
}
