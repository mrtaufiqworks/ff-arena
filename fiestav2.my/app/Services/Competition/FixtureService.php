<?php

namespace App\Services\Competition;

use App\Exceptions\BusinessRuleException;
use App\Models\Court;
use App\Models\GameMatch;
use App\Models\Tournament;
use App\Models\TournamentGroup;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\IdentifierService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Round-robin fixture generation and court/time scheduling (spec §23).
 * Scheduling is greedy over time slots: a match takes the earliest slot where
 * its court is free, neither team is already playing, and both teams have had
 * the configured minimum rest since their previous match.
 */
class FixtureService
{
    public function __construct(private readonly IdentifierService $ids, private readonly AuditLogger $audit) {}

    /** Circle-method pairings: list of rounds, each a list of [homeId, awayId]. */
    public static function roundRobin(array $teamIds): array
    {
        $teams = array_values($teamIds);
        if (count($teams) < 2) {
            return [];
        }
        if (count($teams) % 2 === 1) {
            $teams[] = null; // bye
        }
        $n = count($teams);
        $rounds = [];
        for ($r = 0; $r < $n - 1; $r++) {
            $pairs = [];
            for ($i = 0; $i < $n / 2; $i++) {
                $a = $teams[$i];
                $b = $teams[$n - 1 - $i];
                if ($a !== null && $b !== null) {
                    $pairs[] = ($r % 2 === 0) ? [$a, $b] : [$b, $a]; // alternate home/away
                }
            }
            $rounds[] = $pairs;
            // rotate all but the first
            $fixed = array_shift($teams);
            array_unshift($teams, array_pop($teams));
            array_unshift($teams, $fixed);
        }

        return $rounds;
    }

    public function generateGroupFixtures(Tournament $t, User $by): int
    {
        if (GameMatch::where('tournament_id', $t->id)->where('stage', 'GROUP')->exists()) {
            throw new BusinessRuleException(__('competition.fixtures_exist'));
        }
        $courts = $this->courts($t);
        $groups = TournamentGroup::with('teams')->where('tournament_id', $t->id)->orderBy('sort_order')->get();
        if ($groups->isEmpty() || $groups->sum(fn ($g) => $g->teams->count()) < 2) {
            throw new BusinessRuleException(__('competition.no_groups'));
        }

        // Interleave groups round by round so every group progresses evenly.
        $queue = [];
        $byGroup = $groups->mapWithKeys(fn ($g) => [$g->id => self::roundRobin($g->teams->pluck('id')->all())]);
        $maxRounds = $byGroup->map(fn ($r) => count($r))->max();
        for ($r = 0; $r < $maxRounds; $r++) {
            foreach ($byGroup as $gid => $rounds) {
                foreach ($rounds[$r] ?? [] as [$h, $a]) {
                    $queue[] = ['group' => $gid, 'round' => $r + 1, 'home' => $h, 'away' => $a];
                }
            }
        }

        return DB::transaction(function () use ($t, $queue, $courts, $by) {
            $created = 0;
            $state = $this->scheduleState($t);
            foreach ($queue as $q) {
                [$at, $courtId] = $this->nextSlot($t, $state, $courts, [$q['home'], $q['away']]);
                $m = $this->newMatch($t, 'GROUP', $q['round'], $q['group'], $q['home'], $q['away'], $at, $courtId);
                $this->occupy($state, $m);
                $created++;
            }
            $this->audit->log('fixtures.generated', 'tournament', $t->id, null, ['matches' => $created], null);

            return $created;
        });
    }

    /** Schedule an already-created match (knockout) into the next free slot. */
    public function scheduleMatch(GameMatch $m): void
    {
        $t = $m->tournament;
        $state = $this->scheduleState($t, $m->id);
        [$at, $courtId] = $this->nextSlot($t, $state, $this->courts($t), array_filter([$m->home_team_id, $m->away_team_id]));
        $m->forceFill(['scheduled_at' => $at, 'court_id' => $courtId])->save();
    }

    /** Manual adjustment with conflict detection. Returns list of conflict messages (empty = saved). */
    public function reschedule(GameMatch $m, CarbonImmutable $at, ?int $courtId, bool $force, User $by): array
    {
        if ($m->isDone()) {
            throw new BusinessRuleException(__('competition.match_completed'));
        }
        $conflicts = $this->conflicts($m, $at, $courtId);
        if ($conflicts && ! $force) {
            return $conflicts;
        }
        $before = ['at' => $m->scheduled_at?->toIso8601String(), 'court' => $m->court_id];
        $m->forceFill(['scheduled_at' => $at, 'court_id' => $courtId])->save();
        $this->audit->log('fixtures.rescheduled', 'match', $m->id, $before, ['at' => $at->toIso8601String(), 'court' => $courtId, 'forced' => $force && $conflicts !== []]);

        return [];
    }

    /** @return list<string> */
    public function conflicts(GameMatch $m, CarbonImmutable $at, ?int $courtId): array
    {
        $t = $m->tournament;
        $end = $at->addMinutes($m->duration_minutes);
        $rest = (int) $t->setting('min_rest_minutes');
        $out = [];
        $others = GameMatch::where('tournament_id', $t->id)->where('id', '!=', $m->id)->whereNotNull('scheduled_at')->where('status', '!=', 'CANCELLED')->get();
        foreach ($others as $o) {
            $oEnd = $o->endsAt();
            $overlap = $at < $oEnd && $o->scheduled_at < $end;
            if ($courtId && $o->court_id === $courtId && $overlap) {
                $out[] = __('competition.conflict_court', ['code' => $o->code]);
            }
            foreach (array_filter([$m->home_team_id, $m->away_team_id]) as $team) {
                if (! $o->involves($team)) {
                    continue;
                }
                if ($overlap) {
                    $out[] = __('competition.conflict_team', ['code' => $o->code]);
                } elseif ($at < $oEnd->addMinutes($rest) && $o->scheduled_at < $end->addMinutes($rest)) {
                    $out[] = __('competition.conflict_rest', ['code' => $o->code, 'min' => $rest]);
                }
            }
        }
        $tEnd = $t->endsAt();
        if ($end > $tEnd) {
            $out[] = __('competition.conflict_after_end');
        }

        return array_values(array_unique($out));
    }

    public function clearUnplayed(Tournament $t, string $stage): int
    {
        $q = GameMatch::where('tournament_id', $t->id)->where('stage', $stage)->whereNotIn('status', array_merge(GameMatch::DONE, ['SUBMITTED', 'LIVE']));
        $played = GameMatch::where('tournament_id', $t->id)->where('stage', $stage)->whereIn('status', array_merge(GameMatch::DONE, ['SUBMITTED', 'LIVE']))->exists();
        if ($played) {
            throw new BusinessRuleException(__('competition.cannot_clear_played'));
        }
        $n = $q->count();
        $q->delete();
        $this->audit->log('fixtures.cleared', 'tournament', $t->id, null, ['stage' => $stage, 'deleted' => $n]);

        return $n;
    }

    public function setPublished(Tournament $t, bool $published): void
    {
        GameMatch::where('tournament_id', $t->id)->update(['is_published' => $published]);
        $this->audit->log($published ? 'fixtures.published' : 'fixtures.unpublished', 'tournament', $t->id);
    }

    public function newMatch(Tournament $t, string $stage, int $round, ?int $groupId, ?string $home, ?string $away, ?CarbonImmutable $at, ?int $courtId, ?int $bracket = null): GameMatch
    {
        $m = new GameMatch;
        $m->forceFill([
            'tournament_id' => $t->id,
            'code' => $this->ids->next(IdentifierService::MATCH, $t->code_prefix),
            'stage' => $stage, 'round' => $round, 'bracket_position' => $bracket,
            'tournament_group_id' => $groupId,
            'home_team_id' => $home, 'away_team_id' => $away,
            'scheduled_at' => $at, 'court_id' => $courtId,
            'duration_minutes' => (int) $t->setting('match_duration_minutes'),
            'status' => 'SCHEDULED',
        ])->save();

        return $m;
    }

    private function courts(Tournament $t): Collection
    {
        $courts = Court::where('tournament_id', $t->id)->where('is_active', true)->orderBy('name')->get();
        if ($courts->isEmpty()) {
            throw new BusinessRuleException(__('competition.no_courts'));
        }

        return $courts;
    }

    /** Busy intervals per court and per team from already-scheduled matches. */
    private function scheduleState(Tournament $t, ?string $exceptId = null): array
    {
        $state = ['court' => [], 'team' => []];
        foreach (GameMatch::where('tournament_id', $t->id)->whereNotNull('scheduled_at')->where('status', '!=', 'CANCELLED')
            ->when($exceptId, fn ($q) => $q->where('id', '!=', $exceptId))->get() as $m) {
            $this->occupy($state, $m);
        }

        return $state;
    }

    private function occupy(array &$state, GameMatch $m): void
    {
        $iv = [$m->scheduled_at->getTimestamp(), $m->endsAt()->getTimestamp()];
        if ($m->court_id) {
            $state['court'][$m->court_id][] = $iv;
        }
        foreach (array_filter([$m->home_team_id, $m->away_team_id]) as $team) {
            $state['team'][$team][] = $iv;
        }
    }

    /** @return array{0:CarbonImmutable,1:int} */
    private function nextSlot(Tournament $t, array $state, Collection $courts, array $teams): array
    {
        $duration = (int) $t->setting('match_duration_minutes') * 60;
        $step = $duration + (int) $t->setting('match_interval_minutes') * 60;
        $rest = (int) $t->setting('min_rest_minutes') * 60;
        $start = CarbonImmutable::parse($t->tournament_date->format('Y-m-d').' '.$t->setting('matchday_first_kickoff'), $t->timezone)->getTimestamp();
        for ($slot = $start, $guard = 0; $guard < 2000; $slot += $step, $guard++) {
            $end = $slot + $duration;
            $teamsFree = true;
            foreach ($teams as $team) {
                foreach ($state['team'][$team] ?? [] as [$s, $e]) {
                    if ($slot < $e + $rest && $s < $end + $rest) {
                        $teamsFree = false;
                        break 2;
                    }
                }
            }
            if (! $teamsFree) {
                continue;
            }
            foreach ($courts as $c) {
                $free = true;
                foreach ($state['court'][$c->id] ?? [] as [$s, $e]) {
                    if ($slot < $e && $s < $end) {
                        $free = false;
                        break;
                    }
                }
                if ($free) {
                    return [CarbonImmutable::createFromTimestampUTC($slot), $c->id];
                }
            }
        }
        throw new BusinessRuleException(__('competition.no_slot'));
    }
}
