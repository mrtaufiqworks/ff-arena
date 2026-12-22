<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SecurityEvent extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['type', 'user_id', 'ip_address', 'context'];

    protected function casts(): array
    {
        return ['context' => 'array'];
    }
}
