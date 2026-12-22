<?php

namespace App\Console\Commands;

use App\Services\Vault\SheetTransport;
use App\Services\Vault\VaultSchema;
use Illuminate\Console\Command;

class InitVault extends Command
{
    protected $signature = 'ffarena:vault-init';

    protected $description = 'Create Private Data Vault worksheets and header rows';

    public function handle(SheetTransport $transport): int
    {
        $transport->initialise(VaultSchema::SHEETS);
        $this->info('Vault initialised using driver: '.$transport->driverName());

        return self::SUCCESS;
    }
}
