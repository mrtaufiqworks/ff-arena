<?php

namespace App\Services\Crypto;

/**
 * Keyed HMAC-SHA256 fingerprints for lookup and duplicate detection (spec §13).
 * A separate secret key is used per purpose; plain SHA-256 is never used for
 * low-entropy identifiers such as MyKad numbers.
 */
final class Fingerprinter
{
    public const MYKAD = 'fp_mykad';
    public const EMAIL = 'fp_email';
    public const SPM = 'fp_spm';
    public const RECEIPT = 'fp_receipt';

    public function make(string $purpose, string $normalizedValue): string
    {
        $key = KeyMaterial::decode(config("ffarena.keys.{$purpose}"), $purpose);

        return hash_hmac('sha256', $purpose.'|'.$normalizedValue, $key);
    }

    public function mykad(string $normalized12Digits): string
    {
        return $this->make(self::MYKAD, $normalized12Digits);
    }

    public function email(string $normalizedEmail): string
    {
        return $this->make(self::EMAIL, $normalizedEmail);
    }

    /** SPM fingerprint is scoped to the candidate number only; school/year scoping happens in keys. */
    public function spm(string $normalizedCandidateNo): string
    {
        return $this->make(self::SPM, $normalizedCandidateNo);
    }

    public function fileContent(string $bytes): string
    {
        return $this->make(self::RECEIPT, hash('sha256', $bytes));
    }

    public function transactionRef(string $normalizedRef): string
    {
        return $this->make(self::RECEIPT, 'ref:'.$normalizedRef);
    }
}
