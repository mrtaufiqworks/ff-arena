<?php

namespace App\Console\Commands;

use App\Services\Privacy\BackupService;
use Illuminate\Console\Command;

class BackupCommand extends Command
{
    protected $signature = 'ffarena:backup {--no-documents : Skip private documents} {--no-vault : Skip Private Data Vault rows}';

    protected $description = 'Create an encrypted backup (database, vault rows, private documents)';

    public function handle(BackupService $svc): int
    {
        $b = $svc->create(null, ! $this->option('no-vault'), ! $this->option('no-documents'));
        $this->info("Backup written: {$svc->dir()}/{$b->filename} (".number_format($b->size_bytes).' bytes, sha256 '.$b->sha256.')');

        return self::SUCCESS;
    }
}
