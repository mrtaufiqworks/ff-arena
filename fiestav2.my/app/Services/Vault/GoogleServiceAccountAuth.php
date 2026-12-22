<?php

namespace App\Services\Vault;

use App\Exceptions\IntegrationException;
use App\Services\Crypto\AeadCipher;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * OAuth 2.0 service-account flow (JWT bearer grant, RS256) implemented with
 * PHP's OpenSSL extension, so no large Google SDK is needed on shared hosting.
 * Access tokens are cached encrypted for slightly less than their lifetime.
 */
class GoogleServiceAccountAuth
{
    private const TOKEN_URI = 'https://oauth2.googleapis.com/token';

    public function __construct(private readonly ?string $jsonPath) {}

    public function accessToken(string $scope): string
    {
        $cacheKey = 'ff:gsa:'.sha1($scope);
        $cipher = AeadCipher::forPurpose('data');
        if ($enc = Cache::get($cacheKey)) {
            try {
                return $cipher->decrypt($enc, $cacheKey);
            } catch (\Throwable) {
                Cache::forget($cacheKey);
            }
        }

        $sa = $this->credentials();
        $now = time();
        $header = ['alg' => 'RS256', 'typ' => 'JWT'];
        $claims = ['iss' => $sa['client_email'], 'scope' => $scope, 'aud' => self::TOKEN_URI, 'iat' => $now, 'exp' => $now + 3600];
        $unsigned = $this->b64(json_encode($header)).'.'.$this->b64(json_encode($claims));
        $key = openssl_pkey_get_private($sa['private_key']);
        if ($key === false || ! openssl_sign($unsigned, $sig, $key, OPENSSL_ALGO_SHA256)) {
            throw new IntegrationException('Service account private key could not be used.', false);
        }

        try {
            $res = Http::asForm()->timeout(config('ffarena.google.http_timeout'))->post(self::TOKEN_URI, [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $unsigned.'.'.$this->b64($sig),
            ]);
        } catch (\Throwable $e) {
            throw new IntegrationException('Google token endpoint unreachable.', true, $e);
        }
        if (! $res->successful() || ! $res->json('access_token')) {
            throw new IntegrationException('Google token request failed (HTTP '.$res->status().').', $res->serverError());
        }
        $ttl = max(60, (int) $res->json('expires_in', 3600) - 300);
        Cache::put($cacheKey, $cipher->encrypt($res->json('access_token'), $cacheKey), $ttl);

        return $res->json('access_token');
    }

    private function credentials(): array
    {
        if (! $this->jsonPath || ! is_readable($this->jsonPath)) {
            throw new IntegrationException('Google service account file is not configured or not readable.', false);
        }
        $sa = json_decode((string) file_get_contents($this->jsonPath), true);
        if (! is_array($sa) || empty($sa['client_email']) || empty($sa['private_key'])) {
            throw new IntegrationException('Google service account file is invalid.', false);
        }

        return $sa;
    }

    private function b64(string $s): string
    {
        return rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
    }
}
