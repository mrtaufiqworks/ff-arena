<?php

namespace App\Services\Auth;

use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Crypto\AeadCipher;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use PragmaRX\Google2FA\Google2FA;

/** TOTP multi-factor authentication with recovery codes (spec §7). */
class MfaService
{
    public function __construct(private readonly Google2FA $g2fa, private readonly AuditLogger $audit) {}

    public function newSecret(): string
    {
        return $this->g2fa->generateSecretKey(32);
    }

    public function qrSvg(User $user, string $secret): string
    {
        $uri = $this->g2fa->getQRCodeUrl('FF ARENA', $user->code, $secret);
        $writer = new Writer(new ImageRenderer(new RendererStyle(200, 1), new SvgImageBackEnd));

        return $writer->writeString($uri);
    }

    public function verifyCode(string $secret, string $code, ?int $lastStep = null): int|false
    {
        $code = preg_replace('/\s+/', '', $code);
        if (! preg_match('/^\d{6}$/', $code)) {
            return false;
        }
        $result = $this->g2fa->verifyKeyNewer($secret, $code, $lastStep, 1);

        return $result === false ? false : (int) ($result === true ? $this->g2fa->getTimestamp() : $result);
    }

    /** @return list<string> plaintext recovery codes, shown once */
    public function enable(User $user, string $secret): array
    {
        $codes = [];
        for ($i = 0; $i < 8; $i++) {
            $codes[] = strtoupper(bin2hex(random_bytes(4)).'-'.bin2hex(random_bytes(4)));
        }
        $cipher = AeadCipher::forPurpose('data');
        $user->forceFill([
            'mfa_secret_enc' => $cipher->encrypt($secret, 'mfa|'.$user->id),
            'mfa_recovery_codes_enc' => $cipher->encrypt(json_encode(array_map(fn ($c) => hash('sha256', $c), $codes)), 'mfa-rc|'.$user->id),
            'mfa_enabled_at' => now(),
        ])->save();
        $this->audit->log('user.mfa_enabled', 'user', $user->id);

        return $codes;
    }

    public function disable(User $user): void
    {
        $user->forceFill(['mfa_secret_enc' => null, 'mfa_recovery_codes_enc' => null, 'mfa_enabled_at' => null, 'mfa_last_used_step' => null])->save();
        $this->audit->log('user.mfa_disabled', 'user', $user->id);
    }

    public function verifyForUser(User $user, string $code): bool
    {
        if (! $user->mfaEnabled()) {
            return false;
        }
        $cipher = AeadCipher::forPurpose('data');
        $secret = $cipher->decrypt($user->mfa_secret_enc, 'mfa|'.$user->id);
        $step = $this->verifyCode($secret, $code, $user->mfa_last_used_step);
        if ($step !== false) {
            $user->forceFill(['mfa_last_used_step' => $step])->save(); // replay protection

            return true;
        }

        // Recovery code (single use).
        $hashes = json_decode($cipher->decrypt($user->mfa_recovery_codes_enc, 'mfa-rc|'.$user->id), true) ?: [];
        $h = hash('sha256', strtoupper(trim($code)));
        $idx = array_search($h, $hashes, true);
        if ($idx === false) {
            return false;
        }
        unset($hashes[$idx]);
        $user->forceFill(['mfa_recovery_codes_enc' => $cipher->encrypt(json_encode(array_values($hashes)), 'mfa-rc|'.$user->id)])->save();
        $this->audit->security('MFA_RECOVERY_CODE_USED', $user->id, ['remaining' => count($hashes)]);

        return true;
    }
}
