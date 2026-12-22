<?php

namespace App\Services\Vault;

use App\Services\Crypto\AeadCipher;
use Illuminate\Support\Facades\File;

/**
 * Alternative private data storage outside the public web root (spec §4).
 * Used only when the administrator explicitly sets FF_DATA_VAULT_DRIVER=local_encrypted.
 * Each record is a separately encrypted file; cells are additionally encrypted per column.
 */
class LocalEncryptedSheetTransport implements SheetTransport
{
    public function __construct(private readonly string $basePath) {}

    public function upsertRow(string $sheet, string $recordId, array $cells): void
    {
        $dir = $this->dir($sheet);
        $tmp = $dir.'/.'.bin2hex(random_bytes(8)).'.tmp';
        $data = AeadCipher::forPurpose('file')->encryptBinary(json_encode($cells, JSON_THROW_ON_ERROR), "{$sheet}|{$recordId}");
        File::put($tmp, $data, true);
        rename($tmp, $this->path($sheet, $recordId)); // atomic replace => idempotent upsert
    }

    public function readRows(string $sheet, array $recordIds): array
    {
        $out = [];
        foreach ($recordIds as $id) {
            $p = $this->path($sheet, $id);
            if (is_file($p)) {
                $out[$id] = json_decode(AeadCipher::forPurpose('file')->decryptBinary(file_get_contents($p), "{$sheet}|{$id}"), true, 512, JSON_THROW_ON_ERROR);
            }
        }

        return $out;
    }

    public function readAll(string $sheet): array
    {
        $ids = array_map(fn ($f) => basename($f, '.ffenc'), glob($this->dir($sheet).'/*.ffenc') ?: []);

        return $this->readRows($sheet, $ids);
    }

    public function deleteRow(string $sheet, string $recordId): void
    {
        $p = $this->path($sheet, $recordId);
        if (is_file($p)) {
            unlink($p);
        }
    }

    public function initialise(array $schema): void
    {
        foreach (array_keys($schema) as $sheet) {
            $this->dir($sheet);
        }
    }

    public function health(): array
    {
        $ok = is_dir($this->basePath) ? is_writable($this->basePath) : @mkdir($this->basePath, 0700, true);

        return ['ok' => (bool) $ok, 'detail' => $ok ? 'Local encrypted vault writable' : 'Local vault path not writable'];
    }

    public function driverName(): string
    {
        return 'local_encrypted';
    }

    private function dir(string $sheet): string
    {
        $dir = $this->basePath.'/'.preg_replace('/[^A-Z_]/', '', $sheet);
        if (! is_dir($dir)) {
            mkdir($dir, 0700, true);
        }

        return $dir;
    }

    private function path(string $sheet, string $recordId): string
    {
        if (! preg_match('/^[A-Za-z0-9\-]{1,64}$/', $recordId)) {
            throw new \InvalidArgumentException('Invalid record id');
        }

        return $this->dir($sheet).'/'.$recordId.'.ffenc';
    }
}
