<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TournamentGroup extends Model
{
    protected $fillable = ['tournament_id', 'name', 'sort_order', 'qualifiers'];

    protected function casts(): array
    {
        return ['is_published' => 'bool'];
    }

    public function teams()
    {
        return $this->belongsToMany(Team::class, 'group_teams')->withPivot('seed')->orderBy('group_teams.seed');
    }

    public function standings()
    {
        return $this->hasMany(Standing::class)->orderBy('position');
    }

    public function matches()
    {
        return $this->hasMany(GameMatch::class, 'tournament_group_id');
    }
}
