<?php

namespace App\Console\Commands;

use App\Services\Privacy\BackupService;
use Illuminate\Console\Command;

class RestoreCommand extends Command
{
    protected $signature = 'ffarena:restore {file : Backup filename in storage/app/backups} {--verify-only} {--skip-vault} {--skip-documents} {--force}';

    protected $description = 'Verify or restore an encrypted backup (DESTRUCTIVE: replaces database contents)';

    public function handle(BackupService $svc): int
    {
        $b = $svc->open($this->argument('file'));
        $this->info('Integrity verified. Created '.$b['manifest']['created_at'].'; tables: '.count($b['database']).'; documents: '.count($b['documents']));
        if ($this->option('verify-only')) {
            return self::SUCCESS;
        }
        if (! $this->option('force') && ! $this->confirm('This REPLACES all current data. Put the site in maintenance mode first. Continue?')) {
            return self::FAILURE;
        }
        $stats = $svc->restore($this->argument('file'), ! $this->option('skip-vault'), ! $this->option('skip-documents'));
        $this->info(json_encode($stats));
        $this->line('Next: php artisan ffarena:health, then reconcile the sync dashboard.');

        return self::SUCCESS;
    }
}
