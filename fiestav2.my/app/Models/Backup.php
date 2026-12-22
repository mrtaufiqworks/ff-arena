<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Backup extends Model
{
    protected $fillable = [];

    protected function casts(): array
    {
        return ['contents' => 'array'];
    }
}
