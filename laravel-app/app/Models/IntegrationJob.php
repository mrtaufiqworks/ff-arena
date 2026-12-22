<?php

namespace App\Models;

use App\Models\Concerns\UsesRandomUuid;
use Illuminate\Database\Eloquent\Model;

class IntegrationJob extends Model
{
    use UsesRandomUuid;

    protected $fillable = [];

    protected $hidden = ['payload_enc'];

    protected function casts(): array
    {
        return ['available_at' => 'datetime', 'locked_until' => 'datetime', 'completed_at' => 'datetime'];
    }
}
