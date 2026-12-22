<?php

namespace App\Http\Controllers\Captain;

use App\Enums\WindowType;
use App\Http\Controllers\Controller;
use App\Models\School;
use App\Models\Team;
use App\Services\CurrentTournament;
use App\Services\Registration\TeamRegistrationService;
use App\Services\WindowService;
use Illuminate\Http\Request;

class TeamController extends Controller
{
    public function create(Request $request, CurrentTournament $current, WindowService $windows)
    {
        $t = $current->require();
        if ($this->ownTeam($request, $t->id)) {
            return redirect()->route('captain.team.show');
        }

        return view('captain.team-form', [
            'tournament' => $t, 'team' => null, 'windowOpen' => $windows->isOpen($t, WindowType::TEAM),
            'schools' => School::where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request, CurrentTournament $current, TeamRegistrationService $service)
    {
        $t = $current->require();
        $request->validate([
            'name' => 'required|string|max:120',
            'school_id' => 'required|uuid',
            'logo' => 'required|file|max:'.config('ffarena.uploads.max_kb'),
        ]);
        $service->create($t, $request->user(), $request->input('name'), $request->input('school_id'), $request->file('logo'));

        return redirect()->route('captain.team.show')->with('status', __('team.created'));
    }

    public function show(Request $request, CurrentTournament $current, WindowService $windows)
    {
        $t = $current->require();
        $team = $this->ownTeam($request, $t->id) ?? abort(404);
        $team->load(['school', 'receipts' => fn ($q) => $q->latest('uploaded_at'), 'receipts.document']);

        return view('captain.team-show', ['team' => $team, 'tournament' => $t, 'teamWindowOpen' => $windows->isOpen($t, WindowType::TEAM)]);
    }

    public function edit(Request $request, CurrentTournament $current, WindowService $windows)
    {
        $t = $current->require();
        $team = $this->ownTeam($request, $t->id) ?? abort(404);
        $this->authorize('update', $team);

        return view('captain.team-form', [
            'tournament' => $t, 'team' => $team, 'windowOpen' => $windows->isOpen($t, WindowType::TEAM) && $team->status->isEditableByCaptain(),
            'schools' => School::where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function update(Request $request, CurrentTournament $current, TeamRegistrationService $service)
    {
        $team = $this->ownTeam($request, $current->require()->id) ?? abort(404);
        $this->authorize('update', $team);
        $request->validate([
            'name' => 'required|string|max:120',
            'school_id' => 'required|uuid',
            'logo' => 'nullable|file|max:'.config('ffarena.uploads.max_kb'),
        ]);
        $service->update($team, $request->input('name'), $request->input('school_id'), $request->file('logo'));

        return redirect()->route('captain.team.show')->with('status', __('team.updated'));
    }

    public function submit(Request $request, CurrentTournament $current, TeamRegistrationService $service)
    {
        $team = $this->ownTeam($request, $current->require()->id) ?? abort(404);
        $this->authorize('update', $team);
        $team = $service->submit($team);

        return redirect()->route('captain.team.show')->with('status', $team->status->value === 'WAITLISTED' ? __('team.waitlisted') : __('team.submitted'));
    }

    private function ownTeam(Request $request, string $tournamentId): ?Team
    {
        return Team::where('tournament_id', $tournamentId)->where('captain_user_id', $request->user()->id)->first();
    }
}
