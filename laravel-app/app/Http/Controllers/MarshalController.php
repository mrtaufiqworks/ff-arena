<?php

namespace App\Http\Controllers;

use App\Models\Announcement;
use App\Models\Attendance;
use App\Models\GameMatch;
use App\Models\MatchEvent;
use App\Models\MatchSquad;
use App\Services\Accreditation\CheckinService;
use App\Services\Competition\MatchService;
use App\Services\CurrentTournament;
use App\Services\Vault\PrivateDataStore;
use Illuminate\Http\Request;

/** Mobile-first matchday portal for Marshals (and Admins). */
class MarshalController extends Controller
{
    public function dashboard(CurrentTournament $current, CheckinService $checkin)
    {
        $t = $current->get();

        return view('marshal.dashboard', [
            'tournament' => $t,
            'session' => $t ? $checkin->activeSession($t) : null,
            'checkedIn' => $t ? Attendance::where('tournament_id', $t->id)->where('status', 'CHECKED_IN')->count() : 0,
            'mine' => $t ? Attendance::where('tournament_id', $t->id)->where('verified_by', auth()->id())->where('status', 'CHECKED_IN')->count() : 0,
            'upcoming' => $t ? GameMatch::with(['home', 'away', 'court'])->where('tournament_id', $t->id)->whereIn('status', ['SCHEDULED', 'LIVE', 'SUBMITTED'])
                ->orderBy('scheduled_at')->limit(6)->get() : collect(),
            'announcements' => $t ? Announcement::where('tournament_id', $t->id)->whereIn('audience', ['PUBLIC', 'STAFF'])->whereNotNull('published_at')->latest('published_at')->limit(5)->get() : collect(),
        ]);
    }

    public function scanner(CurrentTournament $current, CheckinService $checkin)
    {
        $t = $current->require();

        return view('marshal.scanner', ['session' => $checkin->activeSession($t)]);
    }

    public function scan(Request $request, CurrentTournament $current, CheckinService $checkin)
    {
        $data = $request->validate(['credential' => 'required|string|max:120']);
        $r = $checkin->scan($request->user(), $current->require(), $data['credential']);

        return response()->json($r)->header('Cache-Control', 'no-store');
    }

    public function confirm(Request $request, CheckinService $checkin)
    {
        $data = $request->validate(['token' => 'required|string|size:40']);
        $a = $checkin->confirm($request->user(), $data['token']);

        return response()->json(['ok' => true, 'message' => __('checkin.recorded', ['time' => $a->checked_in_at->timezone(config('ffarena.display_timezone'))->format('H:i')])])->header('Cache-Control', 'no-store');
    }

    public function attendance(Request $request, CurrentTournament $current, PrivateDataStore $vault)
    {
        $t = $current->require();
        $rows = Attendance::with(['player.team'])->where('tournament_id', $t->id)->where('verified_by', $request->user()->id)->latest('checked_in_at')->limit(100)->get();

        return view('marshal.attendance', ['rows' => $rows]);
    }

    public function matches(CurrentTournament $current)
    {
        $t = $current->require();

        return view('marshal.matches', ['matches' => GameMatch::with(['home', 'away', 'court'])->where('tournament_id', $t->id)->where('status', '!=', 'CANCELLED')->orderBy('scheduled_at')->get()]);
    }

    public function match(GameMatch $match, MatchService $svc, PrivateDataStore $vault)
    {
        $match->load(['home', 'away', 'court', 'events.player', 'history']);
        $squadPlayers = MatchSquad::with('player')->where('match_id', $match->id)->get()->groupBy('team_id');
        $ids = $squadPlayers->flatten()->pluck('player_id')->merge($match->events->pluck('player_id'))->filter()->unique()->values()->all();
        try {
            $names = collect($vault->getMany('PRIVATE_PLAYERS', $ids))->map(fn ($r) => $r['full_name'])->all();
        } catch (\Throwable) {
            $names = [];
        }

        return view('marshal.match', ['match' => $match, 'squads' => $squadPlayers, 'names' => $names,
            'eventScore' => $svc->scoreFromEvents($match), 'tournament' => $match->tournament]);
    }

    public function addEvent(Request $request, GameMatch $match, MatchService $svc)
    {
        $d = $request->validate(['team_id' => 'required|uuid', 'player_id' => 'nullable|uuid', 'type' => 'required|in:'.implode(',', MatchEvent::TYPES), 'minute' => 'nullable|integer|min:0|max:200']);
        $svc->addEvent($match, $request->user(), $d['team_id'], $d['player_id'] ?? null, $d['type'], isset($d['minute']) ? (int) $d['minute'] : null);

        return back()->with('status', __('competition.event_saved'));
    }

    public function voidEvent(Request $request, MatchEvent $event, MatchService $svc)
    {
        $svc->voidEvent($event, $request->user());

        return back()->with('status', __('competition.event_voided'));
    }

    public function submitResult(Request $request, GameMatch $match, MatchService $svc)
    {
        $d = $request->validate(['home_score' => 'required|integer|min:0|max:99', 'away_score' => 'required|integer|min:0|max:99',
            'home_penalties' => 'nullable|integer|min:0|max:99', 'away_penalties' => 'nullable|integer|min:0|max:99']);
        $svc->submitResult($match, $request->user(), (int) $d['home_score'], (int) $d['away_score'],
            isset($d['home_penalties']) ? (int) $d['home_penalties'] : null, isset($d['away_penalties']) ? (int) $d['away_penalties'] : null);

        return back()->with('status', __('competition.result_submitted'));
    }
}
