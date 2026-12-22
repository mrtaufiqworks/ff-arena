<?php

namespace App\Models;

use App\Models\Concerns\UsesRandomUuid;
use Illuminate\Database\Eloquent\Model;

/** A fixture. Named GameMatch because "match" is a PHP keyword; table is `matches`. */
class GameMatch extends Model
{
    use UsesRandomUuid;

    protected $table = 'matches';

    protected $fillable = [];

    public const DONE = ['APPROVED', 'WALKOVER'];

    public const STAGES = ['GROUP', 'R32', 'R16', 'QF', 'SF', 'THIRD', 'FINAL'];

    protected function casts(): array
    {
        return ['scheduled_at' => 'immutable_datetime', 'approved_at' => 'datetime', 'is_published' => 'bool'];
    }

    public function tournament()
    {
        return $this->belongsTo(Tournament::class);
    }

    public function home()
    {
        return $this->belongsTo(Team::class, 'home_team_id');
    }

    public function away()
    {
        return $this->belongsTo(Team::class, 'away_team_id');
    }

    public function court()
    {
        return $this->belongsTo(Court::class);
    }

    public function group()
    {
        return $this->belongsTo(TournamentGroup::class, 'tournament_group_id');
    }

    public function events()
    {
        return $this->hasMany(MatchEvent::class, 'match_id')->where('is_void', false)->orderBy('minute')->orderBy('id');
    }

    public function squads()
    {
        return $this->hasMany(MatchSquad::class, 'match_id');
    }

    public function history()
    {
        return $this->hasMany(MatchResultHistory::class, 'match_id')->latest('id');
    }

    public function isDone(): bool
    {
        return in_array($this->status, self::DONE, true);
    }

    public function endsAt()
    {
        return $this->scheduled_at?->addMinutes($this->duration_minutes);
    }

    public function involves(string $teamId): bool
    {
        return $this->home_team_id === $teamId || $this->away_team_id === $teamId;
    }
}
