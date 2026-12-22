<?php

namespace App\Http\Controllers\Admin;

use App\Enums\CardStatus;
use App\Enums\PlayerStatus;
use App\Http\Controllers\Controller;
use App\Models\Player;
use App\Models\PlayerCard;
use App\Models\Team;
use App\Services\Accreditation\CardService;
use App\Services\AuditLogger;
use App\Services\CurrentTournament;
use Illuminate\Http\Request;

class CardAdminController extends Controller
{
    public function index(Request $request, CurrentTournament $current)
    {
        $t = $current->require();
        $q = Player::with(['team.squad', 'card'])->where('tournament_id', $t->id)->whereIn('status', [PlayerStatus::APPROVED->value, PlayerStatus::SUSPENDED->value, PlayerStatus::DISQUALIFIED->value]);
        if ($team = $request->query('team')) {
            $q->where('team_id', $team);
        }
        if ($status = $request->query('status')) {
            $status === 'NONE' ? $q->doesntHave('card') : $q->whereHas('card', fn ($c) => $c->where('status', $status));
        }

        return view('admin.cards', [
            'players' => $q->orderBy('team_id')->orderBy('home_jersey')->paginate(50)->withQueryString(),
            'teams' => Team::where('tournament_id', $t->id)->where('status', 'APPROVED')->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function activateTeam(Request $request, Team $team, CardService $cards)
    {
        $n = $cards->activateTeam($team, $request->user());

        return back()->with('status', __('cards.activated_n', ['n' => $n]));
    }

    public function regenerate(Request $request, PlayerCard $card, CardService $cards)
    {
        $request->validate(['reason' => 'required|string|min:3|max:300']);
        $cards->regenerate($card, $request->user());

        return back()->with('status', __('cards.regenerated'));
    }

    public function status(Request $request, PlayerCard $card, CardService $cards)
    {
        $d = $request->validate(['status' => 'required|in:ACTIVE,SUSPENDED,REVOKED,EXPIRED', 'reason' => 'required|string|min:3|max:300']);
        $cards->setStatus($card, CardStatus::from($d['status']), $d['reason']);

        return back()->with('status', __('cards.status_updated'));
    }

    public function image(Player $player, CardService $cards, AuditLogger $audit)
    {
        $audit->log('card.viewed_admin', 'player', $player->id);

        return response($cards->png($player), 200, ['Content-Type' => 'image/png', 'Cache-Control' => 'no-store, private']);
    }

    public function teamPdf(Team $team, CardService $cards, AuditLogger $audit)
    {
        $players = $team->players()->where('status', PlayerStatus::APPROVED->value)->orderBy('home_jersey')->get();
        abort_if($players->isEmpty(), 404);
        $audit->log('card.bulk_downloaded_admin', 'team', $team->id, null, ['count' => $players->count()]);

        return response($cards->pdf($players), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="'.$team->code.'-cards.pdf"', 'Cache-Control' => 'no-store, private']);
    }
}
