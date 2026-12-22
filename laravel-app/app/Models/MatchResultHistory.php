<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MatchResultHistory extends Model
{
    protected $table = 'match_result_history';

    protected $fillable = [];

    protected function casts(): array
    {
        return ['before' => 'array', 'after' => 'array'];
    }
}
