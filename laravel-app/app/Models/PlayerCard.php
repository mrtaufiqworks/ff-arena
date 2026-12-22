<?php

namespace App\Models;

use App\Enums\CardStatus;
use App\Models\Concerns\UsesRandomUuid;
use Illuminate\Database\Eloquent\Model;

class PlayerCard extends Model
{
    use UsesRandomUuid;

    protected $fillable = [];

    protected function casts(): array
    {
        return ['status' => CardStatus::class];
    }

    public function player()
    {
        return $this->belongsTo(Player::class);
    }

    public function credentials()
    {
        return $this->hasMany(QrCredential::class);
    }
}
