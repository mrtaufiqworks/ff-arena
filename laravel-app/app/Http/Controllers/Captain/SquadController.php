<?php

namespace App\Http\Controllers\Captain;

use App\Enums\WindowType;
use App\Http\Controllers\Controller;
use App\Models\Team;
use App\Services\CurrentTournament;
use App\Services\Registration\SquadService;
use App\Services\Vault\PrivateDataStore;
use App\Services\WindowService;
use Illuminate\Http\Request;

class SquadController extends Controller
{
    public function show(Request $request, CurrentTournament $current, SquadService $squads, WindowService $windows, PrivateDataStore $vault)
    {
        $t = $current->require();
        $team = Team::with('squad')->where('tournament_id', $t->id)->where('captain_user_id', $request->user()->id)->firstOrFail();
        abort_unless($team->isApprovedAndPaid(), 403, __('errors.player_registration_locked'));
        $players = $team->activePlayers()->orderBy('home_jersey')->get();
        try {
            $names = collect($vault->getMany('PRIVATE_PLAYERS', $players->pluck('id')->all()))->map(fn ($r) => $r['full_name'])->all();
        } catch (\Throwable) {
            $names = [];
        }

        return view('captain.squad', [
            'team' => $team, 'players' => $players, 'names' => $names, 'summary' => $squads->summary($team),
            'finalOpen' => $windows->isOpen($t, WindowType::FINAL),
        ]);
    }

    public function submit(Request $request, CurrentTournament $current, SquadService $squads)
    {
        $team = Team::where('tournament_id', $current->require()->id)->where('captain_user_id', $request->user()->id)->firstOrFail();
        $this->authorize('update', $team);
        $squads->submitFinal($team, $request->user(), $request->boolean('accept_regulations'));

        return back()->with('status', __('squad.submitted'));
    }
}
