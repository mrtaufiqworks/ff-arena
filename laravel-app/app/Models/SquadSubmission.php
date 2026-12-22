<?php

namespace App\Models;

use App\Enums\SquadStatus;
use App\Models\Concerns\UsesRandomUuid;
use Illuminate\Database\Eloquent\Model;

class SquadSubmission extends Model
{
    use UsesRandomUuid;

    protected $fillable = [];

    protected function casts(): array
    {
        return ['status' => SquadStatus::class, 'submitted_at' => 'datetime', 'approved_at' => 'datetime', 'locked_at' => 'datetime', 'regulations_accepted_at' => 'datetime'];
    }

    public function team()
    {
        return $this->belongsTo(Team::class);
    }
}
