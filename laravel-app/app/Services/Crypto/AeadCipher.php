<?php

namespace App\Services\Crypto;

use RuntimeException;

/**
 * AES-256-GCM authenticated encryption with key identifiers for rotation (spec §26.3).
 *
 * Token format: "ff1.<kid>.<base64url(nonce[12] || ciphertext || tag[16])>"
 * A fresh random 96-bit nonce is used for every encryption. Associated data
 * (AAD) binds a ciphertext to its record so it cannot be swapped between rows.
 */
final class AeadCipher
{
    private const PREFIX = 'ff1';

    /** @param array<string,string> $ring kid => encoded key */
    public function __construct(private readonly string $currentKid, private readonly array $ring) {}

    public static function forPurpose(string $purpose): self
    {
        $cfg = config("ffarena.keys.{$purpose}");

        return new self($cfg['current'], $cfg['ring']);
    }

    public function encrypt(string $plaintext, string $aad = ''): string
    {
        return self::PREFIX.'.'.$this->currentKid.'.'.self::b64($this->encryptRaw($plaintext, $aad));
    }

    public function decrypt(string $token, string $aad = ''): string
    {
        $parts = explode('.', $token, 3);
        if (count($parts) !== 3 || $parts[0] !== self::PREFIX) {
            throw new RuntimeException('Malformed ciphertext.');
        }
        $blob = self::unb64($parts[2]);

        return $this->decryptRaw($blob, $aad, $parts[1]);
    }

    /** Binary form for files: "FF1" || kidLen || kid || nonce || ct || tag */
    public function encryptBinary(string $plaintext, string $aad = ''): string
    {
        return 'FF1'.chr(strlen($this->currentKid)).$this->currentKid.$this->encryptRaw($plaintext, $aad);
    }

    public function decryptBinary(string $data, string $aad = ''): string
    {
        if (substr($data, 0, 3) !== 'FF1') {
            throw new RuntimeException('Malformed encrypted file.');
        }
        $kidLen = ord($data[3]);
        $kid = substr($data, 4, $kidLen);

        return $this->decryptRaw(substr($data, 4 + $kidLen), $aad, $kid);
    }

    public function needsRotation(string $token): bool
    {
        return (explode('.', $token, 3)[1] ?? null) !== $this->currentKid;
    }

    private function encryptRaw(string $plaintext, string $aad): string
    {
        $key = KeyMaterial::decode($this->ring[$this->currentKid] ?? null, 'kid '.$this->currentKid);
        $nonce = random_bytes(12);
        $tag = '';
        $ct = openssl_encrypt($plaintext, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag, $aad, 16);
        if ($ct === false) {
            throw new RuntimeException('Encryption failed.');
        }

        return $nonce.$ct.$tag;
    }

    private function decryptRaw(string $blob, string $aad, string $kid): string
    {
        if (strlen($blob) < 28) {
            throw new RuntimeException('Malformed ciphertext.');
        }
        $key = KeyMaterial::decode($this->ring[$kid] ?? null, 'kid '.$kid);
        $nonce = substr($blob, 0, 12);
        $tag = substr($blob, -16);
        $ct = substr($blob, 12, -16);
        $pt = openssl_decrypt($ct, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag, $aad);
        if ($pt === false) {
            throw new RuntimeException('Decryption failed (wrong key or tampered data).');
        }

        return $pt;
    }

    private static function b64(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    private static function unb64(string $s): string
    {
        $raw = base64_decode(strtr($s, '-_', '+/'), true);
        if ($raw === false) {
            throw new RuntimeException('Malformed ciphertext.');
        }

        return $raw;
    }
}
