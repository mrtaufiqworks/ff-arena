<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Exceptions\BusinessRuleException;
use App\Models\Court;
use App\Models\GameMatch;
use App\Models\School;
use App\Models\Standing;
use App\Models\Team;
use App\Models\TournamentGroup;
use App\Services\Accreditation\CheckinService;
use App\Services\Competition\DisciplineService;
use App\Services\Competition\FixtureService;
use App\Services\Competition\GroupService;
use App\Services\Competition\MatchService;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class CompetitionTest extends TestCase
{
    private function teams(int $n): array
    {
        $out = [];
        for ($i = 1; $i <= $n; $i++) {
            $s = School::create(['name' => "SCHOOL {$i}", 'name_normalized' => "SCHOOL {$i}", 'category' => 'SMK', 'is_active' => true]);
            $out[] = $this->makeApprovedTeam(school: $s, name: "TEAM {$i}");
        }

        return $out;
    }

    private function setupGroups(int $teams = 8, int $groups = 2, int $courts = 2): void
    {
        $this->teams($teams);
        for ($c = 1; $c <= $courts; $c++) {
            Court::create(['tournament_id' => $this->tournament->id, 'name' => "COURT {$c}", 'is_active' => true]);
        }
        app(GroupService::class)->createGroups($this->tournament, $groups, 2);
        app(GroupService::class)->randomDraw($this->tournament);
    }

    private function play(GameMatch $m, int $h, int $a, ?int $ph = null, ?int $pa = null): void
    {
        $admin = $this->makeAdmin();
        app(MatchService::class)->submitResult($m->fresh(), $admin, $h, $a, $ph, $pa);
        app(MatchService::class)->approve($m->fresh(), $admin);
    }

    #[Test] public function round_robin_pairs_every_team_once(): void
    {
        foreach ([3, 4, 5, 6] as $n) {
            $ids = range(1, $n);
            $pairs = collect(FixtureService::roundRobin($ids))->flatten(1);
            $this->assertCount($n * ($n - 1) / 2, $pairs);
            $this->assertCount($pairs->count(), $pairs->map(fn ($p) => min($p).'-'.max($p))->unique());
        }
    }

    #[Test] public function random_draw_balances_groups_and_fixtures_respect_rest_and_courts(): void
    {
        $this->setupGroups(8, 2, 2);
        $sizes = TournamentGroup::withCount('teams')->get()->pluck('teams_count')->all();
        $this->assertSame([4, 4], $sizes);
        $n = app(FixtureService::class)->generateGroupFixtures($this->tournament, $this->makeAdmin());
        $this->assertSame(12, $n);
        $rest = (int) $this->tournament->setting('min_rest_minutes') * 60;
        $matches = GameMatch::all();
        foreach ($matches as $a) {
            foreach ($matches as $b) {
                if ($a->id === $b->id) {
                    continue;
                }
                $overlap = $a->scheduled_at < $b->endsAt() && $b->scheduled_at < $a->endsAt();
                $this->assertFalse($overlap && $a->court_id === $b->court_id, 'court double-booked');
                foreach ([$a->home_team_id, $a->away_team_id] as $team) {
                    if ($b->involves($team)) {
                        $gap = $a->scheduled_at->getTimestamp() >= $b->endsAt()->getTimestamp()
                            ? $a->scheduled_at->getTimestamp() - $b->endsAt()->getTimestamp()
                            : $b->scheduled_at->getTimestamp() - $a->endsAt()->getTimestamp();
                        $this->assertGreaterThanOrEqual($rest, $gap, 'insufficient rest');
                    }
                }
            }
        }
        // Draw is locked once fixtures exist.
        $this->expectException(BusinessRuleException::class);
        app(GroupService::class)->randomDraw($this->tournament);
    }

    #[Test] public function t071_fixture_conflict_detection(): void
    {
        $this->setupGroups(4, 1, 2);
        app(FixtureService::class)->generateGroupFixtures($this->tournament, $this->makeAdmin());
        [$m1, $m2] = GameMatch::orderBy('scheduled_at')->take(2)->get()->all();
        $originalCourt = $m2->court_id;
        // Same court, same time as m1 → court conflict (and team conflicts if shared).
        $c = app(FixtureService::class)->conflicts($m2, $m1->scheduled_at, $m1->court_id);
        $this->assertNotEmpty($c);
        $this->assertNotEmpty(app(FixtureService::class)->reschedule($m2, $m1->scheduled_at, $m1->court_id, false, $this->makeAdmin()));
        $this->assertSame($originalCourt, $m2->fresh()->court_id); // conflicting change was not saved
        // A free late slot is accepted.
        $late = CarbonImmutable::parse($this->tournament->tournament_date->format('Y-m-d').' 16:00', $this->tournament->timezone)->utc();
        $this->assertSame([], app(FixtureService::class)->reschedule($m2, $late, $m1->court_id, false, $this->makeAdmin()));
    }

    #[Test] public function t072_standings_recalculate_with_tie_breakers(): void
    {
        $this->setupGroups(4, 1, 2);
        app(FixtureService::class)->generateGroupFixtures($this->tournament, $this->makeAdmin());
        $g = TournamentGroup::first();
        $ids = $g->teams->pluck('id')->all();
        $find = fn ($x, $y) => GameMatch::where(fn ($q) => $q->where('home_team_id', $x)->where('away_team_id', $y))->orWhere(fn ($q) => $q->where('home_team_id', $y)->where('away_team_id', $x))->first();
        $score = function ($x, $y, $gx, $gy) use ($find) {
            $m = $find($x, $y);
            $m->home_team_id === $x ? $this->play($m, $gx, $gy) : $this->play($m, $gy, $gx);
        };
        [$A, $B, $C, $D] = $ids;
        $score($A, $B, 2, 1);
        $score($C, $D, 1, 0);
        $score($A, $C, 0, 1);
        $score($B, $D, 3, 0);
        $score($A, $D, 1, 0); // A: 6 pts GD +1 GF 3
        $score($B, $C, 1, 0); // B: 6 pts GD +3 GF 5 ; C: 6 pts GD +0 GF 2
        $rows = Standing::where('tournament_group_id', $g->id)->orderBy('position')->get();
        $this->assertSame([$B, $A, $C, $D], $rows->pluck('team_id')->all());
        $this->assertSame([6, 6, 6, 0], $rows->pluck('points')->all());
        $this->assertSame(3, $rows[0]->played);

        // Correction recalculates and keeps history.
        $m = $find($B, $D);
        app(MatchService::class)->correct($m, $this->makeAdmin(), $m->home_team_id === $B ? 0 : 0, 0, null, null, 'Score entry error');
        $this->assertGreaterThanOrEqual(3, $m->history()->count());
        $top = Standing::where('tournament_group_id', $g->id)->orderBy('position')->first();
        $this->assertSame($A, $top->team_id); // B now 4 pts
    }

    #[Test] public function head_to_head_breaks_ties_before_goal_difference_when_configured(): void
    {
        $this->setupGroups(3, 1, 1);
        $this->tournament->putSetting('tie_breakers', ['points', 'head_to_head', 'goal_difference', 'goals_for', 'drawing_of_lots']);
        app(FixtureService::class)->generateGroupFixtures($this->tournament, $this->makeAdmin());
        $g = TournamentGroup::first();
        [$A, $B, $C] = $g->teams->pluck('id')->all();
        $m = fn ($x, $y) => GameMatch::whereIn('home_team_id', [$x, $y])->whereIn('away_team_id', [$x, $y])->first();
        $set = function ($x, $y, $gx, $gy) use ($m) { $mm = $m($x, $y); $mm->home_team_id === $x ? $this->play($mm, $gx, $gy) : $this->play($mm, $gy, $gx); };
        $set($A, $B, 1, 0);  // A beats B
        $set($B, $C, 9, 0);  // B big win
        $set($C, $A, 1, 0);  // C beats A → all on 3 pts: three-way h2h equal (each 3 pts within mini-league)
        $order = Standing::where('tournament_group_id', $g->id)->orderBy('position')->pluck('team_id')->all();
        $this->assertSame($B, $order[0]); // mini-league tied → falls through to goal difference
    }

    #[Test] public function t073_unauthorised_result_modification_is_rejected(): void
    {
        $this->setupGroups(4, 1, 2);
        app(FixtureService::class)->generateGroupFixtures($this->tournament, $this->makeAdmin());
        $m = GameMatch::first();
        $captain = Team::find($m->home_team_id)->captain;
        $this->actingAsUser($captain)->post(route('marshal.match.result', $m), ['home_score' => 9, 'away_score' => 0])->assertForbidden();
        $marshal = $this->makeUser(Role::MARSHAL);
        $this->actingAsUser($marshal)->post(route('marshal.match.result', $m), ['home_score' => 2, 'away_score' => 1])->assertSessionHasNoErrors();
        $this->assertSame('SUBMITTED', $m->fresh()->status);
        $this->assertFalse((bool) $m->fresh()->is_published);
        $this->actingAsUser($marshal)->post(route('admin.matches.approve', $m))->assertForbidden();
        $this->actingAsUser($this->makeAdmin())->post(route('admin.matches.approve', $m))->assertSessionHasNoErrors();
        $this->assertSame('APPROVED', $m->fresh()->status);
        $this->actingAsUser($marshal)->post(route('admin.matches.correct', $m), ['home_score' => 0, 'away_score' => 5, 'reason' => 'tamper'])->assertForbidden();
    }

    #[Test] public function knockout_generation_penalties_and_progression(): void
    {
        $this->setupGroups(8, 2, 2);
        app(FixtureService::class)->generateGroupFixtures($this->tournament, $this->makeAdmin());
        foreach (GameMatch::where('stage', 'GROUP')->get() as $i => $m) {
            $this->play($m, $i % 3, ($i + 1) % 2);
        }
        $n = app(MatchService::class)->generateKnockoutFromGroups($this->tournament, 'SF', true, $this->makeAdmin());
        $this->assertSame(2, $n);
        $sf = GameMatch::where('stage', 'SF')->orderBy('bracket_position')->get();
        foreach ($sf as $m) {
            $this->assertNotSame(Standing::where('team_id', $m->home_team_id)->value('tournament_group_id'), Standing::where('team_id', $m->away_team_id)->value('tournament_group_id'));
            $this->assertNotNull($m->scheduled_at);
        }
        try {
            $this->play($sf[0], 1, 1); // draw without penalties is refused
            $this->fail('knockout draw accepted');
        } catch (BusinessRuleException) {
        }
        $this->play($sf[0]->fresh(), 1, 1, 4, 3);
        $this->assertSame($sf[0]->home_team_id, $sf[0]->fresh()->winner_team_id);
        app(MatchService::class)->walkover($sf[1]->fresh(), $this->makeAdmin(), $sf[1]->away_team_id, 'Team did not appear');
        $this->assertSame(2, app(MatchService::class)->generateNextRound($this->tournament, 'SF', $this->makeAdmin()));
        $final = GameMatch::where('stage', 'FINAL')->first();
        $this->assertEqualsCanonicalizing([$sf[0]->home_team_id, $sf[1]->away_team_id], [$final->home_team_id, $final->away_team_id]);
        $this->assertSame(1, GameMatch::where('stage', 'THIRD')->count());
    }

    #[Test] public function red_card_creates_automatic_suspension_served_by_next_match(): void
    {
        $team = $this->lockedTeam(6);
        $other = $this->lockedTeam(6, School::create(['name' => 'OPP', 'name_normalized' => 'OPP', 'category' => 'SMK', 'is_active' => true]), 'OPP FC');
        Court::create(['tournament_id' => $this->tournament->id, 'name' => 'C1', 'is_active' => true]);
        $fx = app(FixtureService::class);
        $t0 = CarbonImmutable::parse($this->tournament->tournament_date->format('Y-m-d').' 09:00', $this->tournament->timezone)->utc();
        $m1 = $fx->newMatch($this->tournament, 'GROUP', 1, null, $team->id, $other->id, $t0, Court::first()->id);
        $m2 = $fx->newMatch($this->tournament, 'GROUP', 2, null, $team->id, $other->id, $t0->addHour(), Court::first()->id);
        $admin = $this->makeAdmin();
        $p = $team->players()->first();
        app(MatchService::class)->addEvent($m1, $admin, $team->id, $p->id, 'RED', 12);
        $this->play($m1, 0, 1);
        $disc = app(DisciplineService::class);
        $this->assertTrue($disc->isSuspended($p->fresh()));
        $this->assertSame(1, $disc->remainingSuspension($p->fresh()));
        // Suspended player cannot be selected for the next match squad.
        $this->openCheckinSession();
        foreach ($team->players as $pl) {
            try {
                app(CheckinService::class)->manual($pl->fresh(), $admin, 'MANUAL', 'Desk verification during test');
            } catch (BusinessRuleException) {
            }
        }
        $cands = collect(app(MatchService::class)->squadCandidates($m2, $team->fresh()));
        $this->assertFalse($cands->firstWhere('player.id', $p->id)['eligible']);
        $this->play($m2, 1, 1);
        $this->assertFalse($disc->isSuspended($p->fresh())); // served
    }

    #[Test] public function match_squad_requires_checked_in_players_and_limits(): void
    {
        $team = $this->lockedTeam(6);
        $other = $this->lockedTeam(6, School::create(['name' => 'OPP2', 'name_normalized' => 'OPP2', 'category' => 'SMK', 'is_active' => true]), 'OPP2 FC');
        $m = app(FixtureService::class)->newMatch($this->tournament, 'GROUP', 1, null, $team->id, $other->id, null, null);
        $ids = $team->players()->pluck('id')->all();
        try {
            app(MatchService::class)->setSquad($m, $team, $ids, 'HOME', $team->captain);
            $this->fail('accepted players who are not checked in');
        } catch (BusinessRuleException) {
        }
        $this->openCheckinSession();
        $admin = $this->makeAdmin();
        foreach ($team->players as $pl) {
            app(CheckinService::class)->manual($pl, $admin, 'MANUAL', 'Desk verification during test');
        }
        app(MatchService::class)->setSquad($m, $team, $ids, 'AWAY', $team->captain);
        $this->assertSame(6, $m->squads()->count());
        $this->actingAsUser($team->captain)->get(route('captain.matches.squad', $m))->assertOk();
        $this->actingAsUser($other->captain)->post(route('captain.matches.squad.save', $m), ['players' => $ids, 'kit' => 'HOME'])->assertSessionHasErrors();
    }

    #[Test] public function event_for_a_player_of_the_other_team_is_refused_with_a_clear_message(): void
    {
        $team = $this->lockedTeam(6);
        $other = $this->lockedTeam(6, School::create(['name' => 'OPP3', 'name_normalized' => 'OPP3', 'category' => 'SMK', 'is_active' => true]), 'OPP3 FC');
        Court::create(['tournament_id' => $this->tournament->id, 'name' => 'C1', 'is_active' => true]);
        $t0 = CarbonImmutable::parse($this->tournament->tournament_date->format('Y-m-d').' 09:00', $this->tournament->timezone)->utc();
        $m = app(FixtureService::class)->newMatch($this->tournament, 'GROUP', 1, null, $team->id, $other->id, $t0, Court::first()->id);
        $admin = $this->makeAdmin();
        try {
            app(MatchService::class)->addEvent($m, $admin, $team->id, $other->players()->first()->id, 'GOAL', 3);
            $this->fail('expected exception');
        } catch (\App\Exceptions\BusinessRuleException $e) {
            $this->assertSame(__('competition.event_wrong_team'), $e->getMessage());
            $this->assertSame('player_id', $e->field);
        }
        // An own goal is recorded against the scorer's own team and counts for the opponent.
        app(MatchService::class)->addEvent($m, $admin, $other->id, $other->players()->first()->id, 'OWN_GOAL', 5);
        $this->assertSame(1, \App\Models\MatchEvent::where('match_id', $m->id)->count());
        $this->actingAsUser($admin)->get(route('marshal.match', $m))->assertOk()->assertSee('data-event-team', false);
    }
}
