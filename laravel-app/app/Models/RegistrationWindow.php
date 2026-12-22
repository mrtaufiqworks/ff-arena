<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RegistrationWindow extends Model
{
    protected $fillable = ['tournament_id', 'window', 'opens_at', 'closes_at'];

    protected function casts(): array
    {
        return ['opens_at' => 'immutable_datetime', 'closes_at' => 'immutable_datetime'];
    }

    public function isOpen(?\DateTimeInterface $at = null): bool
    {
        $at ??= now();

        return $at >= $this->opens_at && $at < $this->closes_at;
    }
}
