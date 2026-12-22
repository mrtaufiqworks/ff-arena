<?php

namespace App\Models;

use App\Models\Concerns\UsesRandomUuid;
use Illuminate\Database\Eloquent\Model;

class Attendance extends Model
{
    use UsesRandomUuid;

    protected $table = 'attendance';

    protected $fillable = [];

    protected function casts(): array
    {
        return ['checked_in_at' => 'datetime', 'reversed_at' => 'datetime'];
    }

    public function player()
    {
        return $this->belongsTo(Player::class);
    }

    public function verifier()
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function session()
    {
        return $this->belongsTo(CheckinSession::class, 'checkin_session_id');
    }
}
