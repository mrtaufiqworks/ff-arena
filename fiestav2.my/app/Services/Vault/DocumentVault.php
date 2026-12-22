<?php

namespace App\Services\Vault;

/**
 * Private Document Vault (spec §5.3). Files arrive already encrypted with the
 * application file key, so the storage provider never sees plaintext documents.
 */
interface DocumentVault
{
    /** @return string provider reference (e.g. Drive file ID); stored encrypted in MySQL */
    public function put(string $documentId, string $encryptedBytes): string;

    public function get(string $providerRef): string;

    public function delete(string $providerRef): void;

    /** @return array{ok:bool, detail:string} */
    public function health(): array;

    public function driverName(): string;
}
