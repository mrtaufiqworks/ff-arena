<?php

namespace App\Services\Accreditation;

use App\Enums\CardStatus;
use App\Models\PlayerCard;
use App\Models\QrCredential;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Crypto\KeyMaterial;
use BaconQrCode\Renderer\GDLibRenderer;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Facades\DB;

/**
 * QR credential lifecycle (spec §17).
 *
 * credential = "FFQ1-" || base64url( HMAC-SHA256(QR key, cardId | version | nonce) )
 *  - 256 bits, unpredictable without the server key; contains no personal data or IDs.
 *  - Only SHA-256(credential) is stored, plus the random nonce and version needed to
 *    re-derive the same credential for authorised card downloads.
 *  - Regeneration increments the version and revokes all earlier versions.
 */
class QrCredentialService
{
    public const PREFIX = 'FFQ1-';

    public function __construct(private readonly AuditLogger $audit) {}

    public function credentialFor(QrCredential $c): string
    {
        $key = KeyMaterial::decode(config('ffarena.keys.qr'), 'qr');
        $mac = hash_hmac('sha256', $c->player_card_id.'|'.$c->version.'|'.$c->nonce, $key, true);

        return self::PREFIX.rtrim(strtr(base64_encode($mac), '+/', '-_'), '=');
    }

    public static function hash(string $credential): string
    {
        return hash('sha256', $credential);
    }

    public function issue(PlayerCard $card, ?User $by, string $reason = 'issued'): QrCredential
    {
        return DB::transaction(function () use ($card, $by, $reason) {
            $card = PlayerCard::lockForUpdate()->find($card->id);
            QrCredential::where('player_card_id', $card->id)->where('status', 'ACTIVE')
                ->update(['status' => 'REVOKED', 'revoked_at' => now(), 'revoked_reason' => 'superseded']);
            $version = $card->current_version + 1;
            $c = new QrCredential;
            $c->forceFill([
                'player_card_id' => $card->id,
                'version' => $version,
                'nonce' => bin2hex(random_bytes(16)),
                'status' => 'ACTIVE',
                'activated_at' => now(),
                'expires_at' => $this->expiry($card),
                'issued_by' => $by?->id,
            ]);
            $c->credential_hash = self::hash($this->credentialFor($c));
            $c->save();
            $card->forceFill(['current_version' => $version, 'status' => CardStatus::ACTIVE])->save();
            $this->audit->log('qr.'.$reason, 'player_card', $card->id, null, ['version' => $version]);

            return $c;
        });
    }

    public function revokeAll(PlayerCard $card, string $reason): void
    {
        QrCredential::where('player_card_id', $card->id)->where('status', 'ACTIVE')
            ->update(['status' => 'REVOKED', 'revoked_at' => now(), 'revoked_reason' => mb_substr($reason, 0, 300)]);
        $this->audit->log('qr.revoked', 'player_card', $card->id, null, null, $reason);
    }

    public function current(PlayerCard $card): ?QrCredential
    {
        return QrCredential::where('player_card_id', $card->id)->where('version', $card->current_version)->where('status', 'ACTIVE')->first();
    }

    public function resolve(string $raw): ?QrCredential
    {
        $raw = trim($raw);
        if (! str_starts_with($raw, self::PREFIX) || strlen($raw) > 80) {
            return null;
        }

        return QrCredential::with('card.player.team.squad')->where('credential_hash', self::hash($raw))->first();
    }

    public function pngFor(string $credential, int $size = 360): string
    {
        return (new Writer(new GDLibRenderer($size, 2)))->writeString($credential);
    }

    public function svgFor(string $credential, int $size = 220): string
    {
        return (new Writer(new ImageRenderer(new RendererStyle($size, 1), new SvgImageBackEnd)))->writeString($credential);
    }

    private function expiry(PlayerCard $card): \DateTimeInterface
    {
        $t = $card->player->tournament;

        return $t->endsAt()->addHours((int) $t->setting('card_expiry_hours_after_event'));
    }
}
