<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SquadSubmission;
use App\Models\Team;
use App\Services\CurrentTournament;
use App\Services\Registration\SquadService;
use Illuminate\Http\Request;

class SquadReviewController extends Controller
{
    public function index(Request $request, CurrentTournament $current)
    {
        $t = $current->require();
        $status = $request->query('status', 'SUBMITTED');
        $squads = SquadSubmission::with('team.school')->whereIn('team_id', Team::where('tournament_id', $t->id)->select('id'))
            ->when($status !== 'ALL', fn ($q) => $q->where('status', $status))->orderBy('submitted_at')->paginate(30)->withQueryString();

        return view('admin.squads.index', ['squads' => $squads, 'status' => $status]);
    }

    public function approve(Request $request, Team $team, SquadService $s)
    {
        $this->authorize('review', $team);
        $s->approve($team, $request->user());

        return back()->with('status', __('admin.squad_approved'));
    }

    public function lock(Request $request, Team $team, SquadService $s)
    {
        $this->authorize('review', $team);
        $s->lock($team, $request->user());

        return back()->with('status', __('admin.squad_locked'));
    }

    public function correction(Request $request, Team $team, SquadService $s)
    {
        $this->authorize('review', $team);
        $s->requestCorrection($team, $request->user(), $request->validate(['note' => 'required|string|min:5|max:1000'])['note']);

        return back()->with('status', __('admin.correction_sent'));
    }
}
