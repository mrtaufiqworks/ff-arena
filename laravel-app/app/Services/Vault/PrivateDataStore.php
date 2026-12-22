<?php

namespace App\Services\Vault;

use App\Services\Crypto\AeadCipher;
use App\Services\Normalizers\FormulaGuard;

/**
 * Application-facing API of the Private Data Vault. Encrypts confidential
 * columns before they leave the server and decrypts them on authorised reads.
 */
class PrivateDataStore
{
    /** @var array<string, array<string, array>> per-request memo of decrypted rows */
    private array $memo = [];

    public function __construct(private readonly SheetTransport $transport) {}

    public function transport(): SheetTransport
    {
        return $this->transport;
    }

    public function upsert(string $sheet, string $recordId, array $fields): void
    {
        $this->transport->upsertRow($sheet, $recordId, $this->encode($sheet, $recordId, $fields));
        unset($this->memo[$sheet][$recordId]);
    }

    public function get(string $sheet, string $recordId): ?array
    {
        return $this->getMany($sheet, [$recordId])[$recordId] ?? null;
    }

    /** @return array<string, array<string, ?string>> */
    public function getMany(string $sheet, array $recordIds): array
    {
        $recordIds = array_values(array_unique(array_filter($recordIds)));
        $missing = array_values(array_diff($recordIds, array_keys($this->memo[$sheet] ?? [])));
        if ($missing !== []) {
            foreach ($this->transport->readRows($sheet, $missing) as $id => $cells) {
                $this->memo[$sheet][$id] = $this->decode($sheet, $id, $cells);
            }
        }

        return array_intersect_key($this->memo[$sheet] ?? [], array_flip($recordIds));
    }

    public function delete(string $sheet, string $recordId): void
    {
        $this->transport->deleteRow($sheet, $recordId);
        unset($this->memo[$sheet][$recordId]);
    }

    /** @return list<string> */
    public function encode(string $sheet, string $recordId, array $fields): array
    {
        $cipher = AeadCipher::forPurpose('data');
        $cells = [];
        foreach (VaultSchema::columns($sheet) as $col) {
            $value = match ($col) {
                'record_id' => $recordId,
                'updated_at' => now()->utc()->toIso8601String(),
                default => $fields[$col] ?? '',
            };
            $value = $value === null ? '' : (string) $value;
            if ($value !== '' && VaultSchema::isEncrypted($sheet, $col)) {
                $value = $cipher->encrypt($value, "{$sheet}|{$recordId}|{$col}");
            } else {
                $value = FormulaGuard::cell($value);
            }
            $cells[] = $value;
        }

        return $cells;
    }

    public function decode(string $sheet, string $recordId, array $cells): array
    {
        $cipher = AeadCipher::forPurpose('data');
        $out = [];
        foreach (VaultSchema::columns($sheet) as $i => $col) {
            $v = (string) ($cells[$i] ?? '');
            if ($v !== '' && VaultSchema::isEncrypted($sheet, $col)) {
                $v = $cipher->decrypt($v, "{$sheet}|{$recordId}|{$col}");
            } elseif (str_starts_with($v, "'")) {
                $v = substr($v, 1);
            }
            $out[$col] = $v === '' ? null : $v;
        }

        return $out;
    }
}
