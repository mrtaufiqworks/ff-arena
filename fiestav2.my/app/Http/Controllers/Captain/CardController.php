<?php

namespace App\Http\Controllers\Captain;

use App\Enums\PlayerStatus;
use App\Http\Controllers\Controller;
use App\Models\Player;
use App\Models\Team;
use App\Services\Accreditation\CardService;
use App\Services\AuditLogger;
use App\Services\CurrentTournament;
use App\Services\Vault\PrivateDataStore;
use Illuminate\Http\Request;

/** Captains view and download their own players' cards (spec §16). Authenticated, non-public, no-store. */
class CardController extends Controller
{
    public function index(Request $request, CurrentTournament $current, CardService $cards, PrivateDataStore $vault)
    {
        $team = $this->team($request, $current);
        $players = $team->players()->whereIn('status', PlayerStatus::activeValues())->with(['card', 'photo', 'team.squad'])->orderBy('home_jersey')->get();
        try {
            $names = collect($vault->getMany('PRIVATE_PLAYERS', $players->pluck('id')->all()))->map(fn ($r) => $r['full_name'])->all();
        } catch (\Throwable) {
            $names = [];
        }

        return view('captain.cards', [
            'team' => $team, 'players' => $players, 'names' => $names,
            'blockers' => $players->mapWithKeys(fn ($p) => [$p->id => $cards->activationBlockers($p)]),
        ]);
    }

    public function image(Request $request, Player $player, CardService $cards, AuditLogger $audit)
    {
        $this->authorize('update', $player);
        $audit->log('card.downloaded', 'player', $player->id, null, ['format' => 'png']);

        return response($cards->png($player), 200, [
            'Content-Type' => 'image/png',
            'Content-Disposition' => ($request->boolean('download') ? 'attachment' : 'inline').'; filename="'.$player->code.'.png"',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public function pdf(Player $player, CardService $cards, AuditLogger $audit)
    {
        $this->authorize('update', $player);
        $audit->log('card.downloaded', 'player', $player->id, null, ['format' => 'pdf']);

        return response($cards->pdf(collect([$player])), 200, [
            'Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="'.$player->code.'.pdf"', 'Cache-Control' => 'no-store, private',
        ]);
    }

    /** All approved players' cards as one printable PDF. */
    public function all(Request $request, CurrentTournament $current, CardService $cards, AuditLogger $audit)
    {
        $team = $this->team($request, $current);
        $players = $team->players()->where('status', PlayerStatus::APPROVED->value)->orderBy('home_jersey')->get();
        abort_if($players->isEmpty(), 404);
        $audit->log('card.bulk_downloaded', 'team', $team->id, null, ['count' => $players->count()]);

        return response($cards->pdf($players), 200, [
            'Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="'.$team->code.'-cards.pdf"', 'Cache-Control' => 'no-store, private',
        ]);
    }

    private function team(Request $request, CurrentTournament $current): Team
    {
        $team = Team::with('squad')->where('tournament_id', $current->require()->id)->where('captain_user_id', $request->user()->id)->first();
        abort_unless($team && $team->isApprovedAndPaid(), 403, __('errors.player_registration_locked'));

        return $team;
    }
}
