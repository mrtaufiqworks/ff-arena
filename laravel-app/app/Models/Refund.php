<?php

namespace App\Models;

use App\Models\Concerns\UsesRandomUuid;
use Illuminate\Database\Eloquent\Model;

class Refund extends Model
{
    use UsesRandomUuid;

    protected $fillable = [];

    protected function casts(): array
    {
        return ['refunded_at' => 'datetime'];
    }

    public function team()
    {
        return $this->belongsTo(Team::class);
    }
}
