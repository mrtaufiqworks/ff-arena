<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Court;
use App\Models\GameMatch;
use App\Models\TournamentGroup;
use App\Services\AuditLogger;
use App\Services\Competition\FixtureService;
use App\Services\Competition\GroupService;
use App\Services\Competition\MatchService;
use App\Services\Competition\StandingsService;
use App\Services\CurrentTournament;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Courts, groups, draws, fixtures, knockout generation and publication. */
class CompetitionController extends Controller
{
    public function index(CurrentTournament $current, GroupService $groups)
    {
        $t = $current->require();

        return view('admin.competition', [
            't' => $t,
            'courts' => Court::where('tournament_id', $t->id)->orderBy('name')->get(),
            'groups' => TournamentGroup::with(['teams', 'standings.team'])->where('tournament_id', $t->id)->orderBy('sort_order')->get(),
            'eligible' => $groups->eligibleTeams($t),
            'assigned' => DB::table('group_teams')->whereIn('tournament_group_id', TournamentGroup::where('tournament_id', $t->id)->pluck('id'))->pluck('tournament_group_id', 'team_id'),
            'matches' => GameMatch::with(['home', 'away', 'court', 'group'])->where('tournament_id', $t->id)->orderBy('scheduled_at')->orderBy('code')->get(),
        ]);
    }

    public function storeCourt(Request $request, CurrentTournament $current, AuditLogger $audit)
    {
        $t = $current->require();
        $name = mb_strtoupper(trim($request->validate(['name' => 'required|string|max:40'])['name']));
        Court::firstOrCreate(['tournament_id' => $t->id, 'name' => $name], ['is_active' => true]);
        $audit->log('court.created', 'tournament', $t->id, null, ['name' => $name]);

        return back()->with('status', __('competition.court_saved'));
    }

    public function toggleCourt(Court $court)
    {
        $court->forceFill(['is_active' => ! $court->is_active])->save();

        return back();
    }

    public function createGroups(Request $request, CurrentTournament $current, GroupService $groups)
    {
        $d = $request->validate(['count' => 'required|integer|min:1|max:26', 'qualifiers' => 'required|integer|min:1|max:8']);
        $groups->createGroups($current->require(), (int) $d['count'], (int) $d['qualifiers']);

        return back()->with('status', __('competition.groups_created'));
    }

    public function randomDraw(CurrentTournament $current, GroupService $groups)
    {
        $groups->randomDraw($current->require());

        return back()->with('status', __('competition.draw_done'));
    }

    public function assign(Request $request, CurrentTournament $current, GroupService $groups)
    {
        $groups->assign($current->require(), (array) $request->input('assign', []));

        return back()->with('status', __('competition.draw_done'));
    }

    public function publishGroups(Request $request, CurrentTournament $current, GroupService $groups)
    {
        $groups->setPublished($current->require(), $request->boolean('publish'));

        return back()->with('status', __('competition.publication_updated'));
    }

    public function generateFixtures(Request $request, CurrentTournament $current, FixtureService $fx)
    {
        $n = $fx->generateGroupFixtures($current->require(), $request->user());

        return back()->with('status', __('competition.fixtures_generated', ['n' => $n]));
    }

    public function clearFixtures(Request $request, CurrentTournament $current, FixtureService $fx)
    {
        $stage = $request->validate(['stage' => 'required|in:'.implode(',', GameMatch::STAGES)])['stage'];
        $n = $fx->clearUnplayed($current->require(), $stage);

        return back()->with('status', __('competition.fixtures_cleared', ['n' => $n]));
    }

    public function publishFixtures(Request $request, CurrentTournament $current, FixtureService $fx)
    {
        $fx->setPublished($current->require(), $request->boolean('publish'));

        return back()->with('status', __('competition.publication_updated'));
    }

    public function reschedule(Request $request, GameMatch $match, FixtureService $fx)
    {
        $t = $match->tournament;
        $d = $request->validate(['scheduled_at' => 'required|date_format:Y-m-d\TH:i', 'court_id' => 'nullable|integer', 'force' => 'boolean']);
        $at = CarbonImmutable::createFromFormat('Y-m-d\TH:i', $d['scheduled_at'], $t->timezone)->utc();
        $court = $d['court_id'] ? Court::where('tournament_id', $t->id)->findOrFail($d['court_id'])->id : null;
        $conflicts = $fx->reschedule($match, $at, $court, $request->boolean('force'), $request->user());
        if ($conflicts) {
            return back()->withInput()->with('conflicts', $conflicts)->with('conflict_match', $match->id)->with('error', __('competition.conflicts_found'));
        }

        return back()->with('status', __('competition.rescheduled'));
    }

    public function knockout(Request $request, CurrentTournament $current, MatchService $svc)
    {
        $d = $request->validate(['stage' => 'required|in:R32,R16,QF,SF,FINAL', 'third_place' => 'boolean']);
        $n = $svc->generateKnockoutFromGroups($current->require(), $d['stage'], $request->boolean('third_place'), $request->user());

        return back()->with('status', __('competition.knockout_generated', ['n' => $n]));
    }

    public function nextRound(Request $request, CurrentTournament $current, MatchService $svc)
    {
        $d = $request->validate(['from' => 'required|in:R32,R16,QF,SF']);
        $n = $svc->generateNextRound($current->require(), $d['from'], $request->user());

        return back()->with('status', __('competition.knockout_generated', ['n' => $n]));
    }

    public function recalc(CurrentTournament $current, StandingsService $s)
    {
        $s->recalculateAll($current->require());

        return back()->with('status', __('competition.standings_recalculated'));
    }
}
