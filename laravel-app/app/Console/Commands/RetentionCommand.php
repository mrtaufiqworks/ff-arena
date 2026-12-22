<?php

namespace App\Console\Commands;

use App\Models\Tournament;
use App\Services\Privacy\RetentionService;
use Illuminate\Console\Command;

class RetentionCommand extends Command
{
    protected $signature = 'ffarena:retention {--execute : Actually delete personal data (default is a dry run)}';

    protected $description = 'Delete personal data of editions past their retention period';

    public function handle(RetentionService $svc): int
    {
        foreach (Tournament::all() as $t) {
            $due = $svc->isDue($t);
            $this->line(sprintf('%s: due %s (%s) — %s', $t->name, $svc->dueAt($t)->format('Y-m-d'), $due ? 'DUE' : 'not yet', json_encode($svc->preview($t))));
            if ($due && $this->option('execute')) {
                $this->info('Purged: '.json_encode($svc->purgeTournament($t, null)));
            }
        }

        return self::SUCCESS;
    }
}
