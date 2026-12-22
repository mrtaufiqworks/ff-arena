<?php

namespace App\Services\Crypto;

use RuntimeException;

/**
 * Loads 256-bit keys from configuration. Keys are never hardcoded and never
 * leave the server. Missing keys fail closed.
 */
final class KeyMaterial
{
    public static function decode(?string $encoded, string $name): string
    {
        if ($encoded === null || $encoded === '') {
            throw new RuntimeException("Cryptographic key [{$name}] is not configured. Run php artisan ffarena:generate-keys.");
        }
        $raw = str_starts_with($encoded, 'base64:') ? base64_decode(substr($encoded, 7), true) : false;
        if ($raw === false || strlen($raw) !== 32) {
            throw new RuntimeException("Cryptographic key [{$name}] must be 32 bytes, base64-encoded with a base64: prefix.");
        }

        return $raw;
    }

    public static function generate(): string
    {
        return 'base64:'.base64_encode(random_bytes(32));
    }
}
