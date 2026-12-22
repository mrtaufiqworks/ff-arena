<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PlayerStatus;
use App\Http\Controllers\Controller;
use App\Models\Player;
use App\Services\AuditLogger;
use App\Services\CurrentTournament;
use App\Services\Normalizers\MyKad;
use App\Services\Normalizers\PhoneNormalizer;
use App\Services\Registration\PlayerRegistrationService;
use App\Services\Vault\PrivateDataStore;
use Illuminate\Http\Request;

class PlayerReviewController extends Controller
{
    public function index(Request $request, CurrentTournament $current)
    {
        $t = $current->require();
        $q = Player::with(['team', 'originalSchool'])->where('tournament_id', $t->id);
        $status = $request->query('status');
        if ($status && PlayerStatus::tryFrom($status)) {
            $q->where('status', $status);
        } elseif (! $status) {
            $q->whereIn('status', [PlayerStatus::SUBMITTED->value, PlayerStatus::UNDER_REVIEW->value]);
        }
        if ($cat = $request->query('category')) {
            $q->where('category', $cat === 'IMPORT' ? 'IMPORT' : 'ALUMNI');
        }
        if ($s = trim((string) $request->query('q'))) {
            $q->where(fn ($w) => $w->where('code', 'like', '%'.addcslashes(strtoupper($s), '%_').'%')
                ->orWhereHas('team', fn ($tq) => $tq->where('name', 'like', '%'.addcslashes(mb_strtoupper($s), '%_').'%')));
        }

        return view('admin.players.index', ['players' => $q->orderBy('created_at')->paginate(30)->withQueryString(), 'status' => $status]);
    }

    /** Private data is only revealed after step-up auth, and every reveal is audited (spec §6.2, §29). */
    public function show(Player $player, PrivateDataStore $vault, AuditLogger $audit)
    {
        $this->authorize('review', $player);
        $player->load(['team.school', 'originalSchool', 'photo', 'certificate']);
        $private = null;
        $vaultError = false;
        if (auth()->user()->can('viewPrivate', $player)) {
            try {
                $private = $vault->get('PRIVATE_PLAYERS', $player->id);
                $audit->log('player.private_viewed', 'player', $player->id);
            } catch (\Throwable) {
                $vaultError = true;
            }
        }
        if ($private) {
            $private['mykad_display'] = MyKad::parse($private['mykad'], $player->tournament->dateInZone())['value']?->formatted();
            $private['phone_display'] = PhoneNormalizer::displayFromCanonical((string) $private['phone']);
        }

        return view('admin.players.show', ['player' => $player, 'private' => $private, 'vaultError' => $vaultError,
            'amendments' => \App\Models\SquadAmendment::where('player_id', $player->id)->latest()->limit(20)->get()]);
    }

    public function approve(Request $request, Player $player, PlayerRegistrationService $s)
    {
        $this->authorize('review', $player);
        $s->approve($player, $request->user());

        return back()->with('status', __('admin.player_approved'));
    }

    public function reject(Request $request, Player $player, PlayerRegistrationService $s)
    {
        $this->authorize('review', $player);
        $s->reject($player, $request->user(), $request->validate(['reason' => 'required|string|min:5|max:1000'])['reason']);

        return back()->with('status', __('admin.player_rejected'));
    }

    public function correction(Request $request, Player $player, PlayerRegistrationService $s)
    {
        $this->authorize('review', $player);
        $s->requestCorrection($player, $request->user(), $request->validate(['note' => 'required|string|min:5|max:1000'])['note']);

        return back()->with('status', __('admin.correction_sent'));
    }

    public function markUnderReview(Request $request, Player $player, AuditLogger $audit)
    {
        $this->authorize('review', $player);
        $player->status->assertTransitionTo(PlayerStatus::UNDER_REVIEW);
        $player->forceFill(['status' => PlayerStatus::UNDER_REVIEW])->save();
        $audit->log('player.under_review', 'player', $player->id);

        return back();
    }
}
