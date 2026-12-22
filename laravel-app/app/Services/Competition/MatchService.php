<?php

namespace App\Services\Competition;

use App\Enums\PlayerStatus;
use App\Enums\SquadStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\GameMatch;
use App\Models\MatchEvent;
use App\Models\MatchResultHistory;
use App\Models\MatchSquad;
use App\Models\Player;
use App\Models\Standing;
use App\Models\Team;
use App\Models\Tournament;
use App\Models\TournamentGroup;
use App\Models\User;
use App\Services\Accreditation\CheckinService;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Match operations: squads, events, result submission, approval, walkovers,
 * corrections with history, and knockout progression (spec §23).
 * Results reach the public site only after approval.
 */
class MatchService
{
    public const KO_ORDER = ['R32', 'R16', 'QF', 'SF', 'FINAL'];

    public function __construct(
        private readonly StandingsService $standings,
        private readonly DisciplineService $discipline,
        private readonly FixtureService $fixtures,
        private readonly AuditLogger $audit,
    ) {}

    /* ---------------- Match squads ---------------- */

    /** @return list<array{player:Player, eligible:bool, reason:?string}> */
    public function squadCandidates(GameMatch $m, Team $team): array
    {
        $checkin = app(CheckinService::class);
        $out = [];
        foreach ($team->players()->whereIn('status', [PlayerStatus::APPROVED->value, PlayerStatus::SUSPENDED->value])->orderBy('home_jersey')->get() as $p) {
            $reason = match (true) {
                $p->status !== PlayerStatus::APPROVED || $this->discipline->isSuspended($p) => __('competition.reason_suspended'),
                ! $checkin->isCheckedIn($p) => __('competition.reason_not_checked_in'),
                default => null,
            };
            $out[] = ['player' => $p, 'eligible' => $reason === null, 'reason' => $reason];
        }

        return $out;
    }

    public function setSquad(GameMatch $m, Team $team, array $playerIds, string $kit, User $by): void
    {
        if (! $m->involves($team->id)) {
            abort(403);
        }
        if ($m->status !== 'SCHEDULED') {
            throw new BusinessRuleException(__('competition.squad_closed'));
        }
        if ($team->squad?->status !== SquadStatus::LOCKED) {
            throw new BusinessRuleException(__('competition.squad_not_locked'));
        }
        $t = $m->tournament;
        $playerIds = array_values(array_unique($playerIds));
        $max = (int) $t->setting('match_squad_max');
        $min = (int) $t->min_matchday_attendance;
        if (count($playerIds) > $max) {
            throw new BusinessRuleException(__('competition.squad_too_many', ['max' => $max]));
        }
        if (count($playerIds) < $min) {
            throw new BusinessRuleException(__('competition.squad_too_few', ['min' => $min]));
        }
        $eligible = collect($this->squadCandidates($m, $team))->filter(fn ($c) => $c['eligible'])->map(fn ($c) => $c['player']->id)->all();
        foreach ($playerIds as $pid) {
            if (! in_array($pid, $eligible, true)) {
                throw new BusinessRuleException(__('competition.squad_ineligible_player'));
            }
        }
        $kit = $kit === 'AWAY' ? 'AWAY' : 'HOME';
        DB::transaction(function () use ($m, $team, $playerIds, $kit) {
            MatchSquad::where('match_id', $m->id)->where('team_id', $team->id)->delete();
            foreach ($playerIds as $pid) {
                $s = new MatchSquad;
                $s->forceFill(['match_id' => $m->id, 'team_id' => $team->id, 'player_id' => $pid, 'kit' => $kit])->save();
            }
        });
        $this->audit->log('match.squad_set', 'match', $m->id, null, ['team' => $team->code, 'players' => count($playerIds), 'kit' => $kit]);
    }

    /* ---------------- Events ---------------- */

    public function addEvent(GameMatch $m, User $by, string $teamId, ?string $playerId, string $type, ?int $minute): MatchEvent
    {
        if (! in_array($type, MatchEvent::TYPES, true) || ! $m->involves($teamId)) {
            throw new BusinessRuleException(__('competition.event_invalid'));
        }
        if ($m->isDone()) {
            throw new BusinessRuleException(__('competition.match_completed'));
        }
        if ($playerId) {
            $p = Player::where('id', $playerId)->where('team_id', $teamId)->first();
            if (! $p) {
                // For an own goal choose the team of the player who put the ball in his own net.
                throw new BusinessRuleException(__('competition.event_wrong_team'), 'player_id');
            }
            $inSquad = MatchSquad::where('match_id', $m->id)->exists();
            if ($inSquad && ! MatchSquad::where('match_id', $m->id)->where('player_id', $playerId)->exists()) {
                throw new BusinessRuleException(__('competition.event_not_in_squad'));
            }
        }
        if ($minute !== null && ($minute < 0 || $minute > 200)) {
            throw new BusinessRuleException(__('competition.event_invalid'));
        }
        $e = new MatchEvent;
        $e->forceFill(['match_id' => $m->id, 'team_id' => $teamId, 'player_id' => $playerId, 'type' => $type, 'minute' => $minute, 'recorded_by' => $by->id])->save();
        if ($m->status === 'SCHEDULED') {
            $m->forceFill(['status' => 'LIVE'])->save();
        }
        $this->audit->log('match.event_added', 'match', $m->id, null, ['type' => $type, 'minute' => $minute]);

        return $e;
    }

    public function voidEvent(MatchEvent $e, User $by): void
    {
        $m = GameMatch::find($e->match_id);
        if ($m->isDone()) {
            throw new BusinessRuleException(__('competition.match_completed'));
        }
        $e->forceFill(['is_void' => true])->save();
        $this->audit->log('match.event_voided', 'match', $m->id, null, ['event' => $e->id]);
    }

    /** Goals implied by recorded events (own goals count for the opponent). */
    public function scoreFromEvents(GameMatch $m): array
    {
        $h = 0;
        $a = 0;
        foreach (MatchEvent::where('match_id', $m->id)->where('is_void', false)->whereIn('type', ['GOAL', 'PENALTY_GOAL', 'OWN_GOAL'])->get() as $e) {
            $forHome = ($e->team_id === $m->home_team_id) xor ($e->type === 'OWN_GOAL');
            $forHome ? $h++ : $a++;
        }

        return [$h, $a];
    }

    /* ---------------- Results ---------------- */

    public function submitResult(GameMatch $m, User $by, int $home, int $away, ?int $penHome, ?int $penAway): void
    {
        if (! in_array($m->status, ['SCHEDULED', 'LIVE', 'SUBMITTED'], true)) {
            throw new BusinessRuleException(__('competition.match_completed'));
        }
        if (! $m->home_team_id || ! $m->away_team_id) {
            throw new BusinessRuleException(__('competition.teams_not_set'));
        }
        $this->validateScore($m, $home, $away, $penHome, $penAway);
        $before = $this->snapshot($m);
        $m->forceFill(['home_score' => $home, 'away_score' => $away, 'home_penalties' => $penHome, 'away_penalties' => $penAway,
            'status' => 'SUBMITTED', 'submitted_by' => $by->id])->save();
        $this->history($m, $before, $by, 'submitted');
        $this->audit->log('match.result_submitted', 'match', $m->id, $before, $this->snapshot($m));
    }

    public function approve(GameMatch $m, User $by): void
    {
        if ($m->status !== 'SUBMITTED') {
            throw new BusinessRuleException(__('competition.not_submitted'));
        }
        DB::transaction(function () use ($m, $by) {
            $before = $this->snapshot($m);
            $m->forceFill(['status' => 'APPROVED', 'approved_by' => $by->id, 'approved_at' => now(), 'is_published' => true,
                'winner_team_id' => $this->winner($m)])->save();
            $this->history($m, $before, $by, 'approved');
            $this->afterResultChange($m);
            $this->audit->log('match.result_approved', 'match', $m->id, $before, $this->snapshot($m));
        });
    }

    public function walkover(GameMatch $m, User $by, string $winnerId, string $reason): void
    {
        if (! $m->involves($winnerId) || $m->isDone()) {
            throw new BusinessRuleException(__('competition.event_invalid'));
        }
        $goals = (int) $m->tournament->setting('walkover_goals');
        DB::transaction(function () use ($m, $by, $winnerId, $reason, $goals) {
            $before = $this->snapshot($m);
            $homeWins = $winnerId === $m->home_team_id;
            $m->forceFill(['status' => 'WALKOVER', 'walkover_winner_id' => $winnerId, 'winner_team_id' => $winnerId,
                'home_score' => $homeWins ? $goals : 0, 'away_score' => $homeWins ? 0 : $goals,
                'home_penalties' => null, 'away_penalties' => null,
                'approved_by' => $by->id, 'approved_at' => now(), 'is_published' => true, 'notes' => $reason])->save();
            $this->history($m, $before, $by, 'walkover: '.$reason);
            $this->afterResultChange($m);
            $this->audit->log('match.walkover', 'match', $m->id, $before, $this->snapshot($m), $reason);
        });
    }

    /** Correct an approved result; full history is preserved and dependent data recalculated. */
    public function correct(GameMatch $m, User $by, int $home, int $away, ?int $penHome, ?int $penAway, string $reason): void
    {
        if (! $m->isDone()) {
            throw new BusinessRuleException(__('competition.not_approved'));
        }
        $this->validateScore($m, $home, $away, $penHome, $penAway);
        DB::transaction(function () use ($m, $by, $home, $away, $penHome, $penAway, $reason) {
            $before = $this->snapshot($m);
            $m->forceFill(['home_score' => $home, 'away_score' => $away, 'home_penalties' => $penHome, 'away_penalties' => $penAway,
                'status' => 'APPROVED', 'walkover_winner_id' => null, 'approved_by' => $by->id, 'approved_at' => now()]);
            $m->winner_team_id = $this->winner($m);
            $m->save();
            $this->history($m, $before, $by, 'corrected: '.$reason);
            $this->discipline->voidMatchRecords($m);
            $this->afterResultChange($m);
            $this->audit->log('match.result_corrected', 'match', $m->id, $before, $this->snapshot($m), $reason);
        });
    }

    /* ---------------- Knockout ---------------- */

    /** Seed the first knockout round from group standings. */
    public function generateKnockoutFromGroups(Tournament $t, string $stage, bool $thirdPlace, User $by): int
    {
        if (! in_array($stage, self::KO_ORDER, true)) {
            throw new BusinessRuleException(__('competition.event_invalid'));
        }
        if (GameMatch::where('tournament_id', $t->id)->where('stage', 'GROUP')->whereNotIn('status', array_merge(GameMatch::DONE, ['CANCELLED']))->exists()) {
            throw new BusinessRuleException(__('competition.groups_unfinished'));
        }
        if (GameMatch::where('tournament_id', $t->id)->whereIn('stage', self::KO_ORDER)->exists()) {
            throw new BusinessRuleException(__('competition.knockout_exists'));
        }
        $this->standings->recalculateAll($t);
        $groups = TournamentGroup::where('tournament_id', $t->id)->orderBy('sort_order')->get();
        // Qualifiers ordered by finishing position, then by points/GD/GF across groups.
        $qualified = [];
        foreach ($groups as $g) {
            foreach (Standing::where('tournament_group_id', $g->id)->orderBy('position')->limit($g->qualifiers)->get() as $s) {
                $qualified[] = ['team' => $s->team_id, 'group' => $g->id, 'pos' => $s->position, 'pts' => $s->points, 'gd' => $s->goal_difference, 'gf' => $s->goals_for];
            }
        }
        $need = ['R32' => 32, 'R16' => 16, 'QF' => 8, 'SF' => 4, 'FINAL' => 2][$stage];
        if (count($qualified) !== $need) {
            throw new BusinessRuleException(__('competition.qualifier_count', ['need' => $need, 'have' => count($qualified)]));
        }
        usort($qualified, fn ($a, $b) => [$a['pos'], -$a['pts'], -$a['gd'], -$a['gf']] <=> [$b['pos'], -$b['pts'], -$b['gd'], -$b['gf']]);
        // Best vs worst, swapping to avoid same-group pairings where possible.
        $pairs = [];
        $pool = $qualified;
        while ($pool) {
            $top = array_shift($pool);
            $idx = count($pool) - 1;
            for ($i = count($pool) - 1; $i >= 0; $i--) {
                if ($pool[$i]['group'] !== $top['group']) {
                    $idx = $i;
                    break;
                }
            }
            $opp = array_splice($pool, $idx, 1)[0];
            $pairs[] = [$top['team'], $opp['team']];
        }

        return DB::transaction(function () use ($t, $stage, $pairs, $by, $thirdPlace) {
            foreach ($pairs as $i => [$h, $a]) {
                $m = $this->fixtures->newMatch($t, $stage, 1, null, $h, $a, null, null, $i + 1);
                $this->fixtures->scheduleMatch($m);
            }
            $t->putSetting('knockout_third_place', $thirdPlace);
            $this->audit->log('knockout.generated', 'tournament', $t->id, null, ['stage' => $stage, 'matches' => count($pairs)]);

            return count($pairs);
        });
    }

    /** Create the next round from the winners of a completed round. */
    public function generateNextRound(Tournament $t, string $fromStage, User $by): int
    {
        $idx = array_search($fromStage, self::KO_ORDER, true);
        if ($idx === false || $fromStage === 'FINAL') {
            throw new BusinessRuleException(__('competition.event_invalid'));
        }
        $next = self::KO_ORDER[$idx + 1];
        $round = GameMatch::where('tournament_id', $t->id)->where('stage', $fromStage)->orderBy('bracket_position')->get();
        if ($round->isEmpty() || $round->contains(fn ($m) => ! $m->isDone())) {
            throw new BusinessRuleException(__('competition.round_unfinished'));
        }
        if (GameMatch::where('tournament_id', $t->id)->where('stage', $next)->exists()) {
            throw new BusinessRuleException(__('competition.knockout_exists'));
        }

        return DB::transaction(function () use ($t, $round, $next, $fromStage) {
            $winners = $round->pluck('winner_team_id')->all();
            $n = 0;
            for ($i = 0; $i < count($winners); $i += 2) {
                $m = $this->fixtures->newMatch($t, $next, 1, null, $winners[$i], $winners[$i + 1] ?? null, null, null, intdiv($i, 2) + 1);
                $this->fixtures->scheduleMatch($m);
                $n++;
            }
            if ($fromStage === 'SF' && $t->setting('knockout_third_place', false)) {
                $losers = $round->map(fn ($m) => $m->winner_team_id === $m->home_team_id ? $m->away_team_id : $m->home_team_id)->values()->all();
                $m = $this->fixtures->newMatch($t, 'THIRD', 1, null, $losers[0], $losers[1] ?? null, null, null, 1);
                $this->fixtures->scheduleMatch($m);
                $n++;
            }
            $this->audit->log('knockout.next_round', 'tournament', $t->id, null, ['stage' => $next, 'matches' => $n]);

            return $n;
        });
    }

    /* ---------------- helpers ---------------- */

    private function validateScore(GameMatch $m, int $home, int $away, ?int $penHome, ?int $penAway): void
    {
        foreach ([$home, $away, $penHome ?? 0, $penAway ?? 0] as $v) {
            if ($v < 0 || $v > 99) {
                throw new BusinessRuleException(__('competition.score_invalid'));
            }
        }
        $knockout = $m->stage !== 'GROUP';
        if ($knockout && $home === $away) {
            if (! $m->tournament->setting('knockout_penalties')) {
                throw new BusinessRuleException(__('competition.knockout_needs_winner'));
            }
            if ($penHome === null || $penAway === null || $penHome === $penAway) {
                throw new BusinessRuleException(__('competition.penalties_required'));
            }
        } elseif ($penHome !== null || $penAway !== null) {
            throw new BusinessRuleException(__('competition.penalties_not_allowed'));
        }
    }

    private function winner(GameMatch $m): ?string
    {
        if ($m->walkover_winner_id) {
            return $m->walkover_winner_id;
        }
        if ($m->home_score > $m->away_score) {
            return $m->home_team_id;
        }
        if ($m->away_score > $m->home_score) {
            return $m->away_team_id;
        }
        if ($m->home_penalties !== null && $m->home_penalties !== $m->away_penalties) {
            return $m->home_penalties > $m->away_penalties ? $m->home_team_id : $m->away_team_id;
        }

        return null;
    }

    private function afterResultChange(GameMatch $m): void
    {
        if ($m->stage === 'GROUP' && $m->tournament_group_id) {
            $this->standings->recalculate(TournamentGroup::find($m->tournament_group_id));
        }
        if ($m->status === 'APPROVED') {
            $this->discipline->applyMatchCards($m);
        }
    }

    private function snapshot(GameMatch $m): array
    {
        return ['status' => $m->status, 'home' => $m->home_score, 'away' => $m->away_score, 'pen_home' => $m->home_penalties, 'pen_away' => $m->away_penalties];
    }

    private function history(GameMatch $m, array $before, User $by, string $reason): void
    {
        $h = new MatchResultHistory;
        $h->forceFill(['match_id' => $m->id, 'before' => $before, 'after' => $this->snapshot($m), 'reason' => mb_substr($reason, 0, 480), 'user_id' => $by->id])->save();
    }
}
