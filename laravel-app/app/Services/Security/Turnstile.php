<?php

namespace App\Services\Security;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Cloudflare Turnstile server-side verification.
 * Enabled only when both keys are configured; verification fails closed.
 */
class Turnstile
{
    public const HOST = 'https://challenges.cloudflare.com';

    public const SCRIPT = 'https://challenges.cloudflare.com/turnstile/v0/api.js';

    private const VERIFY_URL = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    public static function enabled(): bool
    {
        return config('ffarena.turnstile.site_key', '') !== '' && config('ffarena.turnstile.secret_key', '') !== '';
    }

    public static function siteKey(): string
    {
        return (string) config('ffarena.turnstile.site_key', '');
    }

    public function verify(?string $token, ?string $ip): bool
    {
        if (! self::enabled()) {
            return true;
        }
        $token = (string) $token;
        if ($token === '' || strlen($token) > 2048) {
            return false;
        }

        try {
            $res = Http::asForm()
                ->timeout((int) config('ffarena.turnstile.timeout', 8))
                ->post(self::VERIFY_URL, array_filter([
                    'secret' => config('ffarena.turnstile.secret_key'),
                    'response' => $token,
                    'remoteip' => $ip,
                    'idempotency_key' => (string) \Illuminate\Support\Str::uuid(),
                ]));
            $data = $res->json() ?? [];
        } catch (\Throwable $e) {
            Log::warning('Turnstile verification unavailable', ['error' => class_basename($e)]);

            return false;
        }

        $ok = ($data['success'] ?? false) === true;
        $host = (string) config('ffarena.turnstile.hostname', '');
        if ($ok && $host !== '' && isset($data['hostname']) && strcasecmp((string) $data['hostname'], $host) !== 0) {
            $ok = false;
            $data['error-codes'] = ['hostname-mismatch'];
        }
        if (! $ok) {
            Log::warning('Turnstile rejected', ['codes' => array_slice((array) ($data['error-codes'] ?? []), 0, 5)]);
        }

        return $ok;
    }
}
