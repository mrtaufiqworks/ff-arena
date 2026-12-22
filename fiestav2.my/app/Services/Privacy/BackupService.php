<?php

namespace App\Services\Privacy;

use App\Models\Backup;
use App\Models\PrivateDocument;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Crypto\AeadCipher;
use App\Services\Vault\DocumentVault;
use App\Services\Vault\SheetTransport;
use App\Services\Vault\VaultSchema;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use ZipArchive;

/**
 * Encrypted backups (spec §37). A backup is a ZIP containing:
 *  - database.json : every application table (portable between MySQL/MariaDB)
 *  - vault.json    : Private Data Vault rows exactly as stored (already encrypted per cell)
 *  - documents/*   : private files exactly as stored (already encrypted) — optional
 *  - manifest.json : SHA-256 of each component
 * The whole ZIP is then encrypted with the file key (AES-256-GCM) and written
 * outside the web root. Without FF_DATA_KEY / FF_FILE_KEY a backup cannot be read.
 */
class BackupService
{
    /** Tables excluded: framework transient data. */
    private const SKIP = ['cache', 'cache_locks', 'sessions', 'jobs', 'migrations'];

    public function __construct(private readonly SheetTransport $sheets, private readonly DocumentVault $docs, private readonly AuditLogger $audit) {}

    public function dir(): string
    {
        $d = storage_path('app/backups');
        if (! is_dir($d)) {
            mkdir($d, 0700, true);
        }

        return $d;
    }

    public function create(?User $by, bool $withVault = true, bool $withDocuments = true): Backup
    {
        $tmp = tempnam(sys_get_temp_dir(), 'ffbk');
        $zip = new ZipArchive;
        $zip->open($tmp, ZipArchive::OVERWRITE);
        $manifest = ['created_at' => now()->toIso8601String(), 'app' => 'ffarena', 'format' => 1, 'components' => []];

        $db = $this->dumpDatabase();
        $zip->addFromString('database.json', $db);
        $manifest['components']['database.json'] = hash('sha256', $db);

        if ($withVault) {
            $vault = [];
            foreach (array_keys(VaultSchema::SHEETS) as $sheet) {
                $vault[$sheet] = $this->sheets->readAll($sheet);
            }
            $v = json_encode($vault, JSON_THROW_ON_ERROR);
            $zip->addFromString('vault.json', $v);
            $manifest['components']['vault.json'] = hash('sha256', $v);
        }

        $docCount = 0;
        if ($withDocuments) {
            foreach (PrivateDocument::whereNotNull('vault_ref')->cursor() as $d) {
                try {
                    $ref = AeadCipher::forPurpose('data')->decrypt($d->vault_ref, 'docref|'.$d->id);
                    $bytes = $this->docs->get($ref);
                    $zip->addFromString('documents/'.$d->id.'.ffenc', $bytes);
                    $manifest['components']['documents/'.$d->id.'.ffenc'] = hash('sha256', $bytes);
                    $docCount++;
                } catch (\Throwable $e) {
                    $manifest['missing_documents'][] = $d->id;
                }
            }
        }
        $zip->addFromString('manifest.json', json_encode($manifest, JSON_PRETTY_PRINT));
        $zip->close();

        $plain = (string) file_get_contents($tmp);
        @unlink($tmp);
        $name = 'ffarena-'.now()->format('Ymd-His').'-'.bin2hex(random_bytes(3)).'.ffbak';
        $enc = AeadCipher::forPurpose('file')->encryptBinary($plain, 'backup|'.$name);
        file_put_contents($this->dir().'/'.$name, $enc, LOCK_EX);
        @chmod($this->dir().'/'.$name, 0600);

        $b = new Backup;
        $b->forceFill(['filename' => $name, 'size_bytes' => strlen($enc), 'sha256' => hash('sha256', $enc),
            'contents' => ['database' => true, 'vault' => $withVault, 'documents' => $docCount], 'created_by' => $by?->id])->save();
        $this->audit->log('backup.created', 'backup', (string) $b->id, null, $b->contents);
        $this->prune();

        return $b;
    }

    /** @return array{manifest:array, database:array, vault:?array, documents:array<string,string>} */
    public function open(string $filename): array
    {
        $path = $this->dir().'/'.basename($filename);
        if (! is_file($path)) {
            throw new RuntimeException('Backup not found.');
        }
        $plain = AeadCipher::forPurpose('file')->decryptBinary((string) file_get_contents($path), 'backup|'.basename($filename));
        $tmp = tempnam(sys_get_temp_dir(), 'ffrs');
        file_put_contents($tmp, $plain);
        $zip = new ZipArchive;
        if ($zip->open($tmp) !== true) {
            throw new RuntimeException('Backup archive is corrupt.');
        }
        $manifest = json_decode((string) $zip->getFromName('manifest.json'), true);
        $out = ['manifest' => $manifest, 'database' => [], 'vault' => null, 'documents' => []];
        foreach ($manifest['components'] as $name => $sha) {
            $data = $zip->getFromName($name);
            if ($data === false || hash('sha256', $data) !== $sha) {
                throw new RuntimeException("Integrity check failed for {$name}.");
            }
            match (true) {
                $name === 'database.json' => $out['database'] = json_decode($data, true),
                $name === 'vault.json' => $out['vault'] = json_decode($data, true),
                default => $out['documents'][basename($name, '.ffenc')] = $data,
            };
        }
        $zip->close();
        @unlink($tmp);

        return $out;
    }

    /** Full restore: replaces database contents, re-uploads vault rows and documents. Destructive. */
    public function restore(string $filename, bool $restoreVault = true, bool $restoreDocuments = true): array
    {
        $b = $this->open($filename);
        $tables = $b['database'];
        $driver = DB::getDriverName();
        $stats = ['tables' => 0, 'rows' => 0, 'vault_rows' => 0, 'documents' => 0];

        $this->foreignKeys(false, $driver); // must run outside a transaction for SQLite
        $order = $this->dependencyOrder(array_keys($tables));
        DB::transaction(function () use ($tables, $order, &$stats) {
            // Delete children first, insert parents first, so it works even where FK checks cannot be disabled.
            foreach (array_reverse($order) as $table) {
                DB::table($table)->delete();
            }
            foreach ($order as $table) {
                $rows = $tables[$table];
                $stats['tables']++;
                foreach (array_chunk($rows, 200) as $chunk) {
                    DB::table($table)->insert($chunk);
                    $stats['rows'] += count($chunk);
                }
            }
        });
        $this->foreignKeys(true, $driver);

        if ($restoreVault && $b['vault']) {
            foreach ($b['vault'] as $sheet => $rows) {
                foreach ($rows as $id => $cells) {
                    $this->sheets->upsertRow($sheet, (string) $id, $cells);
                    $stats['vault_rows']++;
                }
            }
        }
        if ($restoreDocuments) {
            foreach ($b['documents'] as $docId => $bytes) {
                $d = PrivateDocument::find($docId);
                if (! $d) {
                    continue;
                }
                $ref = $this->docs->put($docId, $bytes);
                $d->forceFill(['vault_ref' => AeadCipher::forPurpose('data')->encrypt($ref, 'docref|'.$d->id), 'vault_driver' => $this->docs->driverName(), 'sync_status' => 'SYNCED'])->save();
                $stats['documents']++;
            }
        }
        $this->audit->log('backup.restored', 'backup', basename($filename), null, $stats);

        return $stats;
    }

    public function prune(?int $keep = null): void
    {
        $keep ??= (int) config('ffarena.backup_keep', 14);
        foreach (Backup::orderByDesc('id')->skip($keep)->take(1000)->get() as $old) {
            @unlink($this->dir().'/'.$old->filename);
            $old->delete();
        }
    }

    private function dumpDatabase(): string
    {
        $tables = [];
        foreach ($this->tableNames() as $table) {
            if (in_array($table, self::SKIP, true)) {
                continue;
            }
            $tables[$table] = DB::table($table)->get()->map(fn ($r) => (array) $r)->all();
        }

        return json_encode($tables, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    /** Topological order: referenced tables before referencing tables. */
    private function dependencyOrder(array $tables): array
    {
        $tables = array_values(array_filter($tables, fn ($t) => Schema::hasTable($t)));
        $deps = [];
        foreach ($tables as $t) {
            $deps[$t] = array_values(array_filter(array_unique(array_map(fn ($fk) => $fk['foreign_table'], Schema::getForeignKeys($t))),
                fn ($ref) => $ref !== $t && in_array($ref, $tables, true)));
        }
        $ordered = [];
        $visit = function ($t, array $stack = []) use (&$visit, &$ordered, $deps) {
            if (in_array($t, $ordered, true) || in_array($t, $stack, true)) {
                return;
            }
            foreach ($deps[$t] as $d) {
                $visit($d, [...$stack, $t]);
            }
            $ordered[] = $t;
        };
        foreach ($tables as $t) {
            $visit($t);
        }

        return $ordered;
    }

    private function tableNames(): array
    {
        return array_map(fn ($t) => is_array($t) ? $t['name'] : $t->name, Schema::getTables());
    }

    private function foreignKeys(bool $on, string $driver): void
    {
        match ($driver) {
            'sqlite' => DB::statement('PRAGMA foreign_keys = '.($on ? 'ON' : 'OFF')),
            'mysql', 'mariadb' => DB::statement('SET FOREIGN_KEY_CHECKS='.($on ? '1' : '0')),
            default => null,
        };
    }
}
