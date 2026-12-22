<?php

namespace App\Services\Vault;

/**
 * Raw row transport for the Private Data Vault. Implementations store string
 * cells only; encryption is applied by PrivateDataStore before rows arrive here.
 */
interface SheetTransport
{
    /** Insert or replace the row whose first cell equals $recordId. Must be idempotent. */
    public function upsertRow(string $sheet, string $recordId, array $cells): void;

    /** @return array<string, list<string>> recordId => cells, for the requested IDs that exist */
    public function readRows(string $sheet, array $recordIds): array;

    public function deleteRow(string $sheet, string $recordId): void;

    /** @return array<string, list<string>> every stored row (ciphertext as stored), for backups */
    public function readAll(string $sheet): array;

    /** Create worksheets and header rows if missing. */
    public function initialise(array $schema): void;

    /** @return array{ok:bool, detail:string} */
    public function health(): array;

    public function driverName(): string;
}
