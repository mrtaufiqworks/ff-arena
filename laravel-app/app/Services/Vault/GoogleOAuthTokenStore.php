<?php

namespace App\Services\Vault;

use App\Exceptions\IntegrationException;
use App\Services\Crypto\AeadCipher;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Stores the organiser's Google OAuth refresh token encrypted in a file outside
 * the web root and exchanges it for short-lived access tokens.
 * Lifecycle: obtained via Super Admin "Connect Google Drive"; revoked by the
 * organiser in their Google Account or via "Disconnect"; if the OAuth consent
 * screen is left in "Testing" mode Google expires refresh tokens after 7 days.
 */
class GoogleOAuthTokenStore
{
    public const SCOPE = 'https://www.googleapis.com/auth/drive.file';
    private const TOKEN_URI = 'https://oauth2.googleapis.com/token';

    public function __construct(private readonly string $path) {}

    public function isConnected(): bool
    {
        return is_file($this->path);
    }

    public function saveRefreshToken(string $refreshToken, string $account): void
    {
        $dir = dirname($this->path);
        if (! is_dir($dir)) {
            mkdir($dir, 0700, true);
        }
        $payload = json_encode(['refresh_token' => $refreshToken, 'account' => $account, 'connected_at' => now()->toIso8601String()]);
        file_put_contents($this->path, AeadCipher::forPurpose('data')->encrypt($payload, 'google-oauth'), LOCK_EX);
        @chmod($this->path, 0600);
        Cache::forget('ff:gdrive:at');
    }

    public function forget(): void
    {
        if (is_file($this->path)) {
            unlink($this->path);
        }
        Cache::forget('ff:gdrive:at');
    }

    public function connectedAccount(): ?string
    {
        return $this->read()['account'] ?? null;
    }

    public function accessToken(): string
    {
        $cipher = AeadCipher::forPurpose('data');
        if ($enc = Cache::get('ff:gdrive:at')) {
            try {
                return $cipher->decrypt($enc, 'gdrive-at');
            } catch (\Throwable) {
            }
        }
        $data = $this->read() ?? throw new IntegrationException('Google Drive is not connected.', false);
        try {
            $res = Http::asForm()->timeout(config('ffarena.google.http_timeout'))->post(self::TOKEN_URI, [
                'client_id' => config('ffarena.google.oauth_client_id'),
                'client_secret' => config('ffarena.google.oauth_client_secret'),
                'refresh_token' => $data['refresh_token'],
                'grant_type' => 'refresh_token',
            ]);
        } catch (\Throwable $e) {
            throw new IntegrationException('Google token endpoint unreachable.', true, $e);
        }
        if ($res->json('error') === 'invalid_grant') {
            throw new IntegrationException('Google Drive authorisation expired or was revoked. A Super Admin must reconnect.', false);
        }
        if (! $res->successful()) {
            throw new IntegrationException('Google Drive token refresh failed (HTTP '.$res->status().').', true);
        }
        Cache::put('ff:gdrive:at', $cipher->encrypt($res->json('access_token'), 'gdrive-at'), max(60, (int) $res->json('expires_in', 3600) - 300));

        return $res->json('access_token');
    }

    private function read(): ?array
    {
        if (! is_file($this->path)) {
            return null;
        }

        return json_decode(AeadCipher::forPurpose('data')->decrypt((string) file_get_contents($this->path), 'google-oauth'), true);
    }
}
