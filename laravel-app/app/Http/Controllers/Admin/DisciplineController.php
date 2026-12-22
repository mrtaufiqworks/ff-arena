<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DisciplinaryRecord;
use App\Models\GameMatch;
use App\Models\Player;
use App\Services\Competition\DisciplineService;
use App\Services\CurrentTournament;
use Illuminate\Http\Request;

class DisciplineController extends Controller
{
    public function index(CurrentTournament $current, DisciplineService $svc)
    {
        $t = $current->require();
        $records = DisciplinaryRecord::with(['player.team', 'match'])->where('tournament_id', $t->id)->latest('id')->paginate(50);
        $suspended = Player::with('team')->where('tournament_id', $t->id)->whereIn('status', ['APPROVED', 'SUSPENDED'])->get()
            ->filter(fn ($p) => $svc->isSuspended($p))->map(fn ($p) => ['player' => $p, 'remaining' => $svc->remainingSuspension($p)]);

        return view('admin.discipline', ['records' => $records, 'suspended' => $suspended,
            'players' => Player::with('team')->where('tournament_id', $t->id)->whereIn('status', ['APPROVED', 'SUSPENDED'])->orderBy('code')->get(),
            'matches' => GameMatch::with(['home', 'away'])->where('tournament_id', $t->id)->orderBy('scheduled_at')->get()]);
    }

    public function store(Request $request, DisciplineService $svc)
    {
        $d = $request->validate(['player_id' => 'required|uuid', 'type' => 'required|in:YELLOW,RED,SUSPENSION,DISQUALIFICATION,WARNING',
            'matches' => 'required|integer|min:0|max:20', 'notes' => 'required|string|min:5|max:500', 'match_id' => 'nullable|uuid']);
        $svc->record(Player::findOrFail($d['player_id']), $request->user(), $d['type'], (int) $d['matches'], $d['notes'],
            $d['match_id'] ? GameMatch::findOrFail($d['match_id']) : null);

        return back()->with('status', __('discipline.recorded'));
    }

    public function lift(Request $request, DisciplinaryRecord $record, DisciplineService $svc)
    {
        $svc->deactivate($record, $request->user(), $request->validate(['reason' => 'required|string|min:5|max:300'])['reason']);

        return back()->with('status', __('discipline.lifted'));
    }

    public function suspend(Request $request, Player $player, DisciplineService $svc)
    {
        $svc->suspendPlayer($player, $request->user(), $request->validate(['reason' => 'required|string|min:5|max:300'])['reason']);

        return back()->with('status', __('discipline.player_suspended'));
    }

    public function reinstate(Request $request, Player $player, DisciplineService $svc)
    {
        $svc->reinstatePlayer($player, $request->user(), $request->validate(['reason' => 'required|string|min:5|max:300'])['reason']);

        return back()->with('status', __('discipline.player_reinstated'));
    }
}
