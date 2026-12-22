<?php

namespace App\Console\Commands;

use App\Services\Integration\IntegrationOutbox;
use Illuminate\Console\Command;

/** Short-lived cron worker for the integration outbox (no persistent daemon). */
class SyncVault extends Command
{
    protected $signature = 'ffarena:sync {--budget= : Seconds to run}';

    protected $description = 'Process pending Google Sheets / Drive synchronisation jobs';

    public function handle(IntegrationOutbox $outbox): int
    {
        $stats = $outbox->processDue((int) ($this->option('budget') ?: config('ffarena.integration.worker_time_budget_seconds')));
        $this->info(sprintf('processed=%d done=%d failed=%d', $stats['processed'], $stats['done'], $stats['failed']));

        return self::SUCCESS;
    }
}
