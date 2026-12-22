<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PlayerStatus;
use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\CheckinSession;
use App\Models\Player;
use App\Models\Team;
use App\Services\Accreditation\CheckinService;
use App\Services\AuditLogger;
use App\Services\CurrentTournament;
use App\Services\Reports\PdfRenderer;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

class CheckinAdminController extends Controller
{
    public function index(Request $request, CurrentTournament $current)
    {
        $t = $current->require();
        $q = Attendance::with(['player.team', 'verifier'])->where('tournament_id', $t->id);
        if ($s = $request->query('status')) {
            $q->where('status', $s === 'REVERSED' ? 'REVERSED' : 'CHECKED_IN');
        }
        if ($team = $request->query('team')) {
            $q->whereHas('player', fn ($p) => $p->where('team_id', $team));
        }

        return view('admin.checkin', [
            'tournament' => $t,
            'sessions' => CheckinSession::where('tournament_id', $t->id)->orderBy('opens_at')->get(),
            'rows' => $q->latest('checked_in_at')->paginate(50)->withQueryString(),
            'teams' => Team::where('tournament_id', $t->id)->where('status', 'APPROVED')->orderBy('name')->get(['id', 'name']),
            'eligible' => Player::with('team')->where('tournament_id', $t->id)->where('status', PlayerStatus::APPROVED->value)
                ->whereDoesntHave('attendance', fn ($a) => $a->where('status', 'CHECKED_IN'))->orderBy('code')->get(),
        ]);
    }

    public function storeSession(Request $request, CurrentTournament $current, AuditLogger $audit)
    {
        $t = $current->require();
        $d = $request->validate(['name' => 'required|string|max:80', 'opens_at' => 'required|date_format:Y-m-d\TH:i', 'closes_at' => 'required|date_format:Y-m-d\TH:i']);
        $open = CarbonImmutable::createFromFormat('Y-m-d\TH:i', $d['opens_at'], $t->timezone)->utc();
        $close = CarbonImmutable::createFromFormat('Y-m-d\TH:i', $d['closes_at'], $t->timezone)->utc();
        abort_if($close <= $open, 422, __('checkin.session_order'));
        $s = new CheckinSession(['name' => $d['name'], 'opens_at' => $open, 'closes_at' => $close]);
        $s->forceFill(['tournament_id' => $t->id, 'is_active' => true, 'created_by' => $request->user()->id])->save();
        $audit->log('checkin.session_created', 'checkin_session', $s->id);

        return back()->with('status', __('checkin.session_saved'));
    }

    public function toggleSession(CheckinSession $session, AuditLogger $audit)
    {
        $session->forceFill(['is_active' => ! $session->is_active])->save();
        $audit->log('checkin.session_toggled', 'checkin_session', $session->id, null, ['active' => $session->is_active]);

        return back();
    }

    public function reverse(Request $request, Attendance $attendance, CheckinService $checkin)
    {
        $checkin->reverse($attendance, $request->user(), $request->validate(['reason' => 'required|string|min:5|max:500'])['reason']);

        return back()->with('status', __('checkin.reversed'));
    }

    public function manual(Request $request, CheckinService $checkin)
    {
        $d = $request->validate(['player_id' => 'required|uuid', 'method' => 'required|in:MANUAL,EMERGENCY', 'justification' => 'required|string|min:10|max:500']);
        $checkin->manual(Player::findOrFail($d['player_id']), $request->user(), $d['method'], $d['justification']);

        return back()->with('status', __('checkin.manual_recorded'));
    }

    /** Minimum-data verification list for offline/emergency check-in (spec §34). Audited, no-store. */
    public function emergencyList(Request $request, CurrentTournament $current, PdfRenderer $pdf, AuditLogger $audit)
    {
        $t = $current->require();
        $players = Player::with(['team', 'photo'])->where('tournament_id', $t->id)->where('status', PlayerStatus::APPROVED->value)
            ->whereHas('team.squad', fn ($q) => $q->where('status', 'LOCKED'))->orderBy('team_id')->orderBy('home_jersey')->get();
        $audit->log('checkin.emergency_list_exported', 'tournament', $t->id, null, ['players' => $players->count()]);
        $docs = app(\App\Services\Integration\DocumentService::class);
        $rows = $players->map(function ($p) use ($docs) {
            $photo = null;
            try {
                $photo = $p->photo ? 'data:'.$p->photo->mime.';base64,'.base64_encode($docs->read($p->photo)) : null;
            } catch (\Throwable) {
            }

            return ['code' => $p->code, 'team' => $p->team->name, 'category' => __('status.'.$p->category->value), 'birth_year' => $p->birth_year,
                'home' => $p->home_jersey, 'away' => $p->away_effective, 'last4' => $p->mykad_last4, 'photo' => $photo];
        });

        return $pdf->download(view('pdf.emergency-list', ['t' => $t, 'rows' => $rows])->render(), 'emergency-verification-list.pdf');
    }
}
