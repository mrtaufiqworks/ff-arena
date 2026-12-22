<?php

namespace App\Services\Vault;

use App\Exceptions\IntegrationException;

/**
 * Test double used ONLY by the isolated automated test suite (spec §38).
 * Never bound in production: AppServiceProvider refuses it outside APP_ENV=testing.
 */
class InMemorySheetTransport implements SheetTransport
{
    public array $rows = [];
    public int $upserts = 0;
    public int $failNext = 0;

    public function upsertRow(string $sheet, string $recordId, array $cells): void
    {
        if ($this->failNext > 0) {
            $this->failNext--;
            throw new IntegrationException('Simulated Google Sheets outage');
        }
        $this->upserts++;
        $this->rows[$sheet][$recordId] = $cells;
    }

    public function readRows(string $sheet, array $recordIds): array
    {
        return array_intersect_key($this->rows[$sheet] ?? [], array_flip($recordIds));
    }

    public function readAll(string $sheet): array
    {
        return $this->rows[$sheet] ?? [];
    }

    public function deleteRow(string $sheet, string $recordId): void
    {
        unset($this->rows[$sheet][$recordId]);
    }

    public function initialise(array $schema): void {}

    public function health(): array
    {
        return ['ok' => true, 'detail' => 'in-memory'];
    }

    public function driverName(): string
    {
        return 'memory';
    }
}
