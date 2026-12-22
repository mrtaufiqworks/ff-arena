<?php

namespace App\Models;

use App\Models\Concerns\UsesRandomUuid;
use Illuminate\Database\Eloquent\Model;

class CheckinSession extends Model
{
    use UsesRandomUuid;

    protected $fillable = ['name', 'opens_at', 'closes_at'];

    protected function casts(): array
    {
        return ['opens_at' => 'immutable_datetime', 'closes_at' => 'immutable_datetime', 'is_active' => 'bool'];
    }

    public function isOpen(): bool
    {
        return $this->is_active && now() >= $this->opens_at && now() < $this->closes_at;
    }
}
