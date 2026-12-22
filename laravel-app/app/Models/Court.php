<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Court extends Model
{
    protected $fillable = ['tournament_id', 'name', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'bool'];
    }
}
