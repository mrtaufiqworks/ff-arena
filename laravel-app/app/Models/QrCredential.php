<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class QrCredential extends Model
{
    protected $fillable = [];

    protected $hidden = ['nonce', 'credential_hash'];

    protected function casts(): array
    {
        return ['activated_at' => 'datetime', 'expires_at' => 'datetime', 'revoked_at' => 'datetime'];
    }

    public function card()
    {
        return $this->belongsTo(PlayerCard::class, 'player_card_id');
    }
}
