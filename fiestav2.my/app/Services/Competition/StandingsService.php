<?php

namespace App\Services\Competition;

use App\Models\GameMatch;
use App\Models\MatchEvent;
use App\Models\Standing;
use App\Models\Tournament;
use App\Models\TournamentGroup;
use Illuminate\Support\Facades\DB;

/**
 * Group standings, recalculated from approved results only (spec §23).
 * Tie-breakers are applied in the configured order; head-to-head is evaluated
 * among the teams still tied, and drawing of lots is a deterministic keyed hash
 * so the same data always yields the same table.
 */
class StandingsService
{
    public function recalculateAll(Tournament $t): void
    {
        foreach (TournamentGroup::where('tournament_id', $t->id)->get() as $g) {
            $this->recalculate($g);
        }
    }

    public function recalculate(TournamentGroup $group): array
    {
        $t = Tournament::find($group->tournament_id);
        $teamIds = DB::table('group_teams')->where('tournament_group_id', $group->id)->pluck('team_id')->all();
        $matches = GameMatch::where('tournament_group_id', $group->id)->where('stage', 'GROUP')->whereIn('status', GameMatch::DONE)->get();
        $rows = $this->table($t, $teamIds, $matches);
        $ranked = $this->rank($t, array_keys($rows), $rows, $matches);

        DB::transaction(function () use ($group, $ranked, $rows) {
            Standing::where('tournament_group_id', $group->id)->delete();
            foreach ($ranked as $pos => $teamId) {
                $r = $rows[$teamId];
                $s = new Standing;
                $s->forceFill([
                    'tournament_group_id' => $group->id, 'team_id' => $teamId, 'position' => $pos + 1,
                    'played' => $r['p'], 'won' => $r['w'], 'drawn' => $r['d'], 'lost' => $r['l'],
                    'goals_for' => $r['gf'], 'goals_against' => $r['ga'], 'goal_difference' => $r['gf'] - $r['ga'], 'points' => $r['pts'],
                ])->save();
            }
        });

        return $ranked;
    }

    /** @return array<string, array{p:int,w:int,d:int,l:int,gf:int,ga:int,pts:int,fair:int}> */
    public function table(Tournament $t, array $teamIds, $matches): array
    {
        $win = (int) $t->setting('points_win');
        $draw = (int) $t->setting('points_draw');
        $loss = (int) $t->setting('points_loss');
        $rows = [];
        foreach ($teamIds as $id) {
            $rows[$id] = ['p' => 0, 'w' => 0, 'd' => 0, 'l' => 0, 'gf' => 0, 'ga' => 0, 'pts' => 0, 'fair' => 0];
        }
        foreach ($matches as $m) {
            if (! isset($rows[$m->home_team_id], $rows[$m->away_team_id])) {
                continue;
            }
            [$h, $a] = [(int) $m->home_score, (int) $m->away_score];
            foreach ([[$m->home_team_id, $h, $a], [$m->away_team_id, $a, $h]] as [$id, $for, $against]) {
                $rows[$id]['p']++;
                $rows[$id]['gf'] += $for;
                $rows[$id]['ga'] += $against;
                if ($for > $against) {
                    $rows[$id]['w']++;
                    $rows[$id]['pts'] += $win;
                } elseif ($for === $against) {
                    $rows[$id]['d']++;
                    $rows[$id]['pts'] += $draw;
                } else {
                    $rows[$id]['l']++;
                    $rows[$id]['pts'] += $loss;
                }
            }
        }
        // Fair play: yellow = 1, red = 3 (lower is better).
        $ids = $matches->pluck('id');
        foreach (MatchEvent::whereIn('match_id', $ids)->where('is_void', false)->whereIn('type', ['YELLOW', 'RED'])->get() as $e) {
            if (isset($rows[$e->team_id])) {
                $rows[$e->team_id]['fair'] += $e->type === 'RED' ? 3 : 1;
            }
        }

        return $rows;
    }

    /** Recursive ranking: split by each criterion in turn, re-evaluating head-to-head within tied subsets. */
    public function rank(Tournament $t, array $teams, array $rows, $matches, int $level = 0): array
    {
        $criteria = $t->setting('tie_breakers') ?: ['points', 'goal_difference', 'goals_for', 'drawing_of_lots'];
        if (! in_array('drawing_of_lots', $criteria, true)) {
            $criteria[] = 'drawing_of_lots';
        }
        if (count($teams) <= 1 || $level >= count($criteria)) {
            return $teams;
        }
        $criterion = $criteria[$level];
        $keys = [];
        if ($criterion === 'head_to_head') {
            $sub = $matches->filter(fn ($m) => in_array($m->home_team_id, $teams, true) && in_array($m->away_team_id, $teams, true));
            $mini = $this->table($t, $teams, $sub);
            foreach ($teams as $id) {
                $keys[$id] = [$mini[$id]['pts'], $mini[$id]['gf'] - $mini[$id]['ga'], $mini[$id]['gf']];
            }
        } else {
            foreach ($teams as $id) {
                $r = $rows[$id];
                $keys[$id] = match ($criterion) {
                    'points' => [$r['pts']],
                    'goal_difference' => [$r['gf'] - $r['ga']],
                    'goals_for' => [$r['gf']],
                    'fair_play' => [-$r['fair']],
                    'drawing_of_lots' => [hexdec(substr(hash_hmac('sha256', $id, $t->id), 0, 12))],
                    default => [0],
                };
            }
        }
        // Group teams sharing identical keys, order groups descending.
        $buckets = [];
        foreach ($teams as $id) {
            $buckets[json_encode($keys[$id])][] = $id;
        }
        uksort($buckets, fn ($a, $b) => json_decode($b, true) <=> json_decode($a, true));
        $out = [];
        foreach ($buckets as $tied) {
            $out = array_merge($out, count($tied) > 1 ? $this->rank($t, $tied, $rows, $matches, $level + 1) : $tied);
        }

        return $out;
    }
}
