<?php

namespace App\Services\Accreditation;

use App\Enums\CardStatus;
use App\Enums\PlayerStatus;
use App\Enums\SquadStatus;
use App\Enums\TeamStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\Attendance;
use App\Models\CheckinSession;
use App\Models\Player;
use App\Models\Tournament;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Competition\DisciplineService;
use App\Services\Vault\PrivateDataStore;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Matchday check-in (spec §18):
 * Player presents card → staff scans QR → system validates → staff visually
 * confirms identity against the registered photo → attendance recorded.
 * Detecting a QR never records attendance by itself.
 */
class CheckinService
{
    private const CONFIRM_TTL = 180;

    public function __construct(
        private readonly QrCredentialService $qr,
        private readonly CardService $cards,
        private readonly PrivateDataStore $vault,
        private readonly AuditLogger $audit,
    ) {}

    public function activeSession(Tournament $t): ?CheckinSession
    {
        return CheckinSession::where('tournament_id', $t->id)->where('is_active', true)
            ->where('opens_at', '<=', now())->where('closes_at', '>', now())->orderBy('opens_at')->first();
    }

    /**
     * Validate a scanned credential. Returns a result array with a short-lived
     * confirmation token when the player may be checked in.
     *
     * @return array{ok:bool, code:string, message:string, player?:array, token?:string}
     */
    public function scan(User $scanner, Tournament $t, string $raw): array
    {
        if (! $scanner->hasPermission('checkin.scan')) {
            return $this->fail('unauthorised');
        }
        $session = $this->activeSession($t);
        if (! $session) {
            return $this->fail('no_session');
        }
        $cred = $this->qr->resolve($raw);
        if (! $cred) {
            $this->audit->security('QR_INVALID', $scanner->id);

            return $this->fail('invalid');
        }
        $card = $cred->card;
        $player = $card->player;
        if ($player->tournament_id !== $t->id) {
            return $this->fail('invalid');
        }
        if ($cred->status === 'REVOKED' || $cred->version !== $card->current_version) {
            $this->audit->security('QR_REVOKED_USED', $scanner->id, ['card' => $card->id]);

            return $this->fail('revoked');
        }
        if ($cred->status === 'EXPIRED' || ($cred->expires_at && $cred->expires_at->isPast())) {
            return $this->fail('expired');
        }
        if ($card->status === CardStatus::SUSPENDED) {
            return $this->fail('card_suspended');
        }
        if ($card->status !== CardStatus::ACTIVE) {
            return $this->fail('revoked');
        }
        if ($player->status === PlayerStatus::SUSPENDED || app(DisciplineService::class)->isSuspended($player)) {
            return $this->fail('player_suspended', $player);
        }
        if ($player->status === PlayerStatus::DISQUALIFIED) {
            return $this->fail('player_disqualified', $player);
        }
        if ($player->status !== PlayerStatus::APPROVED) {
            return $this->fail('player_not_approved', $player);
        }
        if ($player->team->status !== TeamStatus::APPROVED) {
            return $this->fail('team_not_approved', $player);
        }
        if ($player->team->squad?->status !== SquadStatus::LOCKED) {
            return $this->fail('squad_not_locked', $player);
        }

        $summary = $this->summary($player);
        $existing = Attendance::where('player_id', $player->id)->where('status', 'CHECKED_IN')->first();
        if ($existing) {
            return ['ok' => false, 'code' => 'already', 'message' => __('checkin.already', ['time' => $existing->checked_in_at->timezone($t->timezone)->format('H:i')]), 'player' => $summary];
        }

        $token = Str::random(40);
        Cache::put('ff:checkin:'.hash('sha256', $token), [
            'player_id' => $player->id, 'credential_id' => $cred->id, 'scanner_id' => $scanner->id, 'session_id' => $session->id,
        ], self::CONFIRM_TTL);
        $this->audit->log('checkin.scanned', 'player', $player->id);

        return ['ok' => true, 'code' => 'valid', 'message' => __('checkin.valid'), 'player' => $summary, 'token' => $token];
    }

    /** Staff confirms physical identity matches the registered photo. */
    public function confirm(User $scanner, string $token): Attendance
    {
        $key = 'ff:checkin:'.hash('sha256', $token);
        $data = Cache::pull($key);
        if (! $data || $data['scanner_id'] !== $scanner->id) {
            throw new BusinessRuleException(__('checkin.token_expired'));
        }
        $player = Player::findOrFail($data['player_id']);

        return $this->record($player, $scanner, 'QR', $data['session_id'], null);
    }

    /** Manual / emergency check-in by an Admin with documented justification. */
    public function manual(Player $player, User $admin, string $method, string $justification): Attendance
    {
        if (! in_array($method, ['MANUAL', 'EMERGENCY'], true)) {
            throw new BusinessRuleException('Invalid method');
        }
        if ($player->status !== PlayerStatus::APPROVED || $player->team->squad?->status !== SquadStatus::LOCKED) {
            throw new BusinessRuleException(__('checkin.manual_not_eligible'));
        }
        if (app(DisciplineService::class)->isSuspended($player)) {
            throw new BusinessRuleException(__('checkin.player_suspended'));
        }
        $session = $this->activeSession($player->tournament);

        return $this->record($player, $admin, $method, $session?->id, $justification);
    }

    public function reverse(Attendance $a, User $admin, string $reason): void
    {
        DB::transaction(function () use ($a, $admin, $reason) {
            $a = Attendance::lockForUpdate()->find($a->id);
            if ($a->status !== 'CHECKED_IN') {
                throw new BusinessRuleException(__('checkin.not_checked_in'));
            }
            $a->forceFill(['status' => 'REVERSED', 'active_key' => null, 'reversed_by' => $admin->id, 'reversed_at' => now(), 'reversal_reason' => $reason])->save();
            $this->audit->log('checkin.reversed', 'attendance', $a->id, ['status' => 'CHECKED_IN'], ['status' => 'REVERSED'], $reason);
        });
    }

    public function isCheckedIn(Player $player): bool
    {
        return Attendance::where('player_id', $player->id)->where('status', 'CHECKED_IN')->exists();
    }

    /** Minimum information needed for physical verification (spec §18.2). */
    public function summary(Player $player): array
    {
        $player->loadMissing(['team.school']);
        try {
            $name = $this->vault->get('PRIVATE_PLAYERS', $player->id)['full_name'] ?? null;
        } catch (\Throwable) {
            $name = null;
        }

        return [
            'id' => $player->id,
            'code' => $player->code,
            'name' => $name ?? __('player.name_unavailable'),
            'team' => $player->team->name,
            'school' => $player->team->school?->name,
            'category' => __('status.'.$player->category->value),
            'birth_year' => $player->birth_year,
            'home' => $player->home_jersey,
            'away' => $player->away_effective,
            'status' => __('status.'.$player->status->value),
            'photo_url' => $player->photo_document_id ? route('documents.show', $player->photo_document_id) : null,
        ];
    }

    private function record(Player $player, User $by, string $method, ?string $sessionId, ?string $justification): Attendance
    {
        try {
            return DB::transaction(function () use ($player, $by, $method, $sessionId, $justification) {
                $a = new Attendance;
                $a->forceFill([
                    'tournament_id' => $player->tournament_id,
                    'player_id' => $player->id,
                    'checkin_session_id' => $sessionId,
                    'status' => 'CHECKED_IN',
                    'active_key' => $player->tournament_id.':'.$player->id, // DB-level duplicate guard
                    'method' => $method,
                    'verified_by' => $by->id,
                    'checked_in_at' => now(),
                    'justification' => $justification,
                ])->save();
                $this->audit->log('checkin.recorded', 'attendance', $a->id, null, ['player' => $player->code, 'method' => $method], $justification);

                return $a;
            });
        } catch (UniqueConstraintViolationException) {
            throw new BusinessRuleException(__('checkin.already_generic'));
        }
    }

    private function fail(string $code, ?Player $player = null): array
    {
        return ['ok' => false, 'code' => $code, 'message' => __('checkin.'.$code)] + ($player ? ['player' => $this->summary($player)] : []);
    }
}
