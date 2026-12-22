<?php

namespace App\Console\Commands;

use App\Services\Integration\IntegrationOutbox;
use App\Services\Vault\DocumentVault;
use App\Services\Vault\SheetTransport;
use Illuminate\Console\Command;

class HealthCheck extends Command
{
    protected $signature = 'ffarena:health';

    protected $description = 'Check vault connectivity, keys and outbox state';

    public function handle(SheetTransport $sheets, DocumentVault $docs, IntegrationOutbox $outbox): int
    {
        $rows = [];
        foreach (['data', 'file'] as $p) {
            try {
                \App\Services\Crypto\AeadCipher::forPurpose($p)->decrypt(\App\Services\Crypto\AeadCipher::forPurpose($p)->encrypt('x'));
                $rows[] = ["key:{$p}", 'OK', ''];
            } catch (\Throwable $e) {
                $rows[] = ["key:{$p}", 'FAIL', $e->getMessage()];
            }
        }
        $s = $sheets->health();
        $rows[] = ['data vault ('.$sheets->driverName().')', $s['ok'] ? 'OK' : 'FAIL', $s['detail']];
        $d = $docs->health();
        $rows[] = ['document vault ('.$docs->driverName().')', $d['ok'] ? 'OK' : 'FAIL', $d['detail']];
        $o = $outbox->health();
        $rows[] = ['outbox', $o['failed'] ? 'ATTENTION' : 'OK', "pending={$o['pending']} failed={$o['failed']} done24h={$o['done_24h']}"];
        $this->table(['Component', 'Status', 'Detail'], $rows);

        return self::SUCCESS;
    }
}
