<?php

namespace App\Http\Controllers\Captain;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\GameMatch;
use App\Models\MatchSquad;
use App\Models\Team;
use App\Services\Competition\MatchService;
use App\Services\CurrentTournament;
use App\Services\Vault\PrivateDataStore;
use Illuminate\Http\Request;

/** Captain: attendance status, own fixtures and match squad selection. */
class CaptainMatchController extends Controller
{
    public function attendance(Request $request, CurrentTournament $current, PrivateDataStore $vault)
    {
        $team = $this->team($request, $current);
        $players = $team->activePlayers()->orderBy('home_jersey')->get();
        $att = Attendance::whereIn('player_id', $players->pluck('id'))->where('status', 'CHECKED_IN')->get()->keyBy('player_id');

        return view('captain.attendance', ['team' => $team, 'players' => $players, 'attendance' => $att, 'names' => $this->names($vault, $players)]);
    }

    public function matches(Request $request, CurrentTournament $current)
    {
        $team = $this->team($request, $current);
        $matches = GameMatch::with(['home', 'away', 'court'])->where('tournament_id', $team->tournament_id)
            ->where(fn ($q) => $q->where('home_team_id', $team->id)->orWhere('away_team_id', $team->id))->orderBy('scheduled_at')->get();

        return view('captain.matches', ['team' => $team, 'matches' => $matches]);
    }

    public function squad(Request $request, GameMatch $match, CurrentTournament $current, MatchService $svc, PrivateDataStore $vault)
    {
        $team = $this->team($request, $current);
        abort_unless($match->involves($team->id), 403);
        $candidates = $svc->squadCandidates($match, $team);

        return view('captain.match-squad', [
            'team' => $team, 'match' => $match->load(['home', 'away', 'court']), 'candidates' => $candidates,
            'selected' => MatchSquad::where('match_id', $match->id)->where('team_id', $team->id)->pluck('player_id')->all(),
            'kit' => MatchSquad::where('match_id', $match->id)->where('team_id', $team->id)->value('kit') ?? 'HOME',
            'names' => $this->names($vault, collect($candidates)->pluck('player')),
        ]);
    }

    public function saveSquad(Request $request, GameMatch $match, CurrentTournament $current, MatchService $svc)
    {
        $team = $this->team($request, $current);
        $data = $request->validate(['players' => 'array', 'players.*' => 'uuid', 'kit' => 'required|in:HOME,AWAY']);
        $svc->setSquad($match, $team, $data['players'] ?? [], $data['kit'], $request->user());

        return back()->with('status', __('competition.squad_saved'));
    }

    private function team(Request $request, CurrentTournament $current): Team
    {
        $team = Team::with('squad')->where('tournament_id', $current->require()->id)->where('captain_user_id', $request->user()->id)->first();
        abort_unless($team && $team->isApprovedAndPaid(), 403, __('errors.player_registration_locked'));

        return $team;
    }

    private function names(PrivateDataStore $vault, $players): array
    {
        try {
            return collect($vault->getMany('PRIVATE_PLAYERS', $players->pluck('id')->all()))->map(fn ($r) => $r['full_name'])->all();
        } catch (\Throwable) {
            return [];
        }
    }
}
