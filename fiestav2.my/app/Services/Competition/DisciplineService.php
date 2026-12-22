<?php

namespace App\Services\Competition;

use App\Enums\CardStatus;
use App\Enums\PlayerStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\DisciplinaryRecord;
use App\Models\GameMatch;
use App\Models\MatchEvent;
use App\Models\Player;
use App\Models\User;
use App\Services\Accreditation\CardService;
use App\Services\AuditLogger;
use App\Services\Notify;
use Illuminate\Support\Facades\DB;

/**
 * Disciplinary records and suspensions (spec §23). Suspension lengths come
 * from configurable policies; a suspension is served by the team's matches
 * that are completed after the offence.
 */
class DisciplineService
{
    public function __construct(private readonly AuditLogger $audit, private readonly Notify $notify) {}

    public function isSuspended(Player $player): bool
    {
        if (in_array($player->status, [PlayerStatus::SUSPENDED, PlayerStatus::DISQUALIFIED], true)) {
            return true;
        }

        return $this->remainingSuspension($player) > 0;
    }

    public function remainingSuspension(Player $player): int
    {
        $records = DisciplinaryRecord::where('player_id', $player->id)->where('is_active', true)->where('matches_suspended', '>', 0)->with('match')->get();
        $remaining = 0;
        foreach ($records as $r) {
            $from = $r->match?->scheduled_at ?? $r->created_at;
            $served = GameMatch::where('tournament_id', $player->tournament_id)
                ->where(fn ($q) => $q->where('home_team_id', $player->team_id)->orWhere('away_team_id', $player->team_id))
                ->whereIn('status', GameMatch::DONE)
                ->where('scheduled_at', '>', $from)
                ->when($r->match_id, fn ($q) => $q->where('id', '!=', $r->match_id))
                ->count();
            $remaining = max($remaining, $r->matches_suspended - $served);
        }

        return $remaining;
    }

    /** Automatic records from approved match cards (red → suspension; yellow accumulation). Idempotent per event. */
    public function applyMatchCards(GameMatch $match): void
    {
        $t = $match->tournament ?? \App\Models\Tournament::find($match->tournament_id);
        foreach (MatchEvent::where('match_id', $match->id)->where('is_void', false)->whereIn('type', ['YELLOW', 'RED'])->whereNotNull('player_id')->get() as $e) {
            if (DisciplinaryRecord::where('match_event_id', $e->id)->exists()) {
                continue;
            }
            $suspend = 0;
            if ($e->type === 'RED') {
                $suspend = (int) $t->setting('red_card_suspension_matches');
            } else {
                $threshold = (int) $t->setting('yellow_card_threshold');
                $yellows = DisciplinaryRecord::where('player_id', $e->player_id)->where('type', 'YELLOW')->where('is_active', true)->count() + 1;
                if ($threshold > 0 && $yellows % $threshold === 0) {
                    $suspend = (int) $t->setting('yellow_accumulation_suspension_matches');
                }
            }
            $r = new DisciplinaryRecord;
            $r->forceFill([
                'tournament_id' => $match->tournament_id, 'player_id' => $e->player_id, 'match_id' => $match->id,
                'type' => $e->type, 'matches_suspended' => $suspend, 'source' => 'AUTO', 'match_event_id' => $e->id,
                'notes' => $suspend ? __('discipline.auto_suspension', ['n' => $suspend]) : null, 'is_active' => true,
            ])->save();
            if ($suspend > 0) {
                $p = Player::find($e->player_id);
                $this->notify->captain($p->team, 'player_suspended', ['player' => $p->code, 'n' => $suspend]);
            }
        }
    }

    /** Remove AUTO records created from a match whose result is being corrected. */
    public function voidMatchRecords(GameMatch $match): void
    {
        DisciplinaryRecord::where('match_id', $match->id)->where('source', 'AUTO')->delete();
    }

    public function record(Player $player, User $admin, string $type, int $matches, ?string $notes, ?GameMatch $match = null): DisciplinaryRecord
    {
        if (! in_array($type, ['YELLOW', 'RED', 'SUSPENSION', 'DISQUALIFICATION', 'WARNING'], true)) {
            throw new BusinessRuleException('Invalid type');
        }

        return DB::transaction(function () use ($player, $admin, $type, $matches, $notes, $match) {
            $r = new DisciplinaryRecord;
            $r->forceFill(['tournament_id' => $player->tournament_id, 'player_id' => $player->id, 'match_id' => $match?->id,
                'type' => $type, 'matches_suspended' => max(0, $matches), 'notes' => $notes, 'is_active' => true,
                'source' => 'MANUAL', 'recorded_by' => $admin->id])->save();
            if ($type === 'DISQUALIFICATION') {
                $player = Player::lockForUpdate()->find($player->id);
                if ($player->status->canTransitionTo(PlayerStatus::DISQUALIFIED)) {
                    $player->forceFill(['status' => PlayerStatus::DISQUALIFIED, 'active_identity_key' => null])->save();
                }
                app(CardService::class)->revokeForPlayer($player, 'Disqualified');
            }
            $this->audit->log('discipline.recorded', 'player', $player->id, null, ['type' => $type, 'matches' => $matches], $notes);
            $this->notify->captain($player->team, 'player_discipline', ['player' => $player->code, 'type' => __('discipline.type_'.$type)]);

            return $r;
        });
    }

    public function deactivate(DisciplinaryRecord $r, User $admin, string $reason): void
    {
        $r->forceFill(['is_active' => false, 'notes' => trim(($r->notes ? $r->notes.' | ' : '').'Lifted: '.$reason)])->save();
        $this->audit->log('discipline.lifted', 'disciplinary_record', (string) $r->id, null, null, $reason);
    }

    /** Admin suspension of a player (status-level), which also suspends the card. */
    public function suspendPlayer(Player $player, User $admin, string $reason): void
    {
        DB::transaction(function () use ($player, $reason) {
            $player = Player::lockForUpdate()->find($player->id);
            $player->status->assertTransitionTo(PlayerStatus::SUSPENDED);
            $player->forceFill(['status' => PlayerStatus::SUSPENDED])->save();
            app(CardService::class)->revokeForPlayer($player, 'Player suspended: '.$reason, CardStatus::SUSPENDED);
            $this->audit->log('player.suspended', 'player', $player->id, ['status' => 'APPROVED'], ['status' => 'SUSPENDED'], $reason);
        });
    }

    public function reinstatePlayer(Player $player, User $admin, string $reason): void
    {
        DB::transaction(function () use ($player, $admin, $reason) {
            $player = Player::lockForUpdate()->find($player->id);
            $player->status->assertTransitionTo(PlayerStatus::APPROVED);
            $player->forceFill(['status' => PlayerStatus::APPROVED])->save();
            $card = $player->card;
            if ($card && $card->status === CardStatus::SUSPENDED) {
                app(CardService::class)->setStatus($card, CardStatus::ACTIVE, 'Player reinstated');
            }
            $this->audit->log('player.reinstated', 'player', $player->id, ['status' => 'SUSPENDED'], ['status' => 'APPROVED'], $reason);
        });
    }
}
