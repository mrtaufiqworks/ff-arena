<?php

namespace App\Http\Controllers\Admin;

use App\Enums\TeamStatus;
use App\Http\Controllers\Controller;
use App\Models\School;
use App\Models\Team;
use App\Services\CurrentTournament;
use App\Services\Registration\SquadService;
use App\Services\Registration\TeamRegistrationService;
use Illuminate\Http\Request;

class TeamReviewController extends Controller
{
    public function index(Request $request, CurrentTournament $current)
    {
        $t = $current->require();
        $q = Team::with(['school', 'squad'])->withCount('activePlayers')->where('tournament_id', $t->id);
        if ($s = trim((string) $request->query('q'))) {
            $q->where(fn ($w) => $w->where('name', 'like', '%'.addcslashes(mb_strtoupper($s), '%_').'%')->orWhere('code', 'like', '%'.addcslashes(strtoupper($s), '%_').'%'));
        }
        if ($status = $request->query('status')) {
            $q->where('status', TeamStatus::tryFrom($status)?->value ?? '');
        }
        if ($pay = $request->query('payment')) {
            $q->where('payment_status', $pay);
        }
        $sort = in_array($request->query('sort'), ['name', 'code', 'submitted_at', 'status'], true) ? $request->query('sort') : 'submitted_at';

        return view('admin.teams.index', ['teams' => $q->orderBy($sort, $sort === 'submitted_at' ? 'desc' : 'asc')->paginate(25)->withQueryString(), 'tournament' => $t]);
    }

    public function show(Team $team, SquadService $squads)
    {
        $this->authorize('review', $team);
        $team->load(['school', 'squad', 'receipts.document', 'receipts.verifier', 'players' => fn ($q) => $q->orderBy('home_jersey')]);

        return view('admin.teams.show', ['team' => $team, 'summary' => $team->isApprovedAndPaid() ? $squads->summary($team) : null,
            'schools' => School::where('is_active', true)->orderBy('name')->get(['id', 'name'])]);
    }

    public function approve(Request $request, Team $team, TeamRegistrationService $s)
    {
        $this->authorize('review', $team);
        $s->approve($team, $request->user());

        return back()->with('status', __('admin.team_approved'));
    }

    public function correction(Request $request, Team $team, TeamRegistrationService $s)
    {
        $this->authorize('review', $team);
        $s->requestCorrection($team, $request->user(), $request->validate(['note' => 'required|string|min:5|max:1000'])['note']);

        return back()->with('status', __('admin.correction_sent'));
    }

    public function reject(Request $request, Team $team, TeamRegistrationService $s)
    {
        $this->authorize('review', $team);
        $s->reject($team, $request->user(), $request->validate(['reason' => 'required|string|min:5|max:1000'])['reason']);

        return back()->with('status', __('admin.team_rejected'));
    }

    public function withdraw(Request $request, Team $team, \App\Services\AuditLogger $audit)
    {
        $this->authorize('review', $team);
        $reason = $request->validate(['reason' => 'required|string|min:5|max:500'])['reason'];
        $team->status->assertTransitionTo(\App\Enums\TeamStatus::WITHDRAWN);
        $from = $team->status->value;
        $team->forceFill(['status' => \App\Enums\TeamStatus::WITHDRAWN])->save();
        foreach ($team->activePlayers()->get() as $p) {
            app(\App\Services\Registration\PlayerRegistrationService::class)->release($p, $request->user(), 'Team withdrawn');
        }
        $audit->log('team.withdrawn', 'team', $team->id, ['status' => $from], ['status' => 'WITHDRAWN'], $reason);

        return back()->with('status', __('admin.team_withdrawn'));
    }

    public function changeSchool(Request $request, Team $team, TeamRegistrationService $s)
    {
        $this->authorize('review', $team);
        $data = $request->validate(['school_id' => 'required|uuid', 'reason' => 'required|string|min:5|max:500']);
        $s->changeSchoolByAdmin($team, $data['school_id'], $data['reason']);

        return back()->with('status', __('admin.school_changed'));
    }
}
