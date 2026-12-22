<?php

namespace App\Models;

use App\Models\Concerns\UsesRandomUuid;
use Illuminate\Database\Eloquent\Model;

class DataRequest extends Model
{
    use UsesRandomUuid;

    protected $fillable = [];

    protected function casts(): array
    {
        return ['handled_at' => 'datetime'];
    }

    public function requester()
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function player()
    {
        return $this->belongsTo(Player::class);
    }
}
