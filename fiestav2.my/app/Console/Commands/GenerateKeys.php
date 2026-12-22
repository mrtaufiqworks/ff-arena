<?php

namespace App\Console\Commands;

use App\Services\Crypto\KeyMaterial;
use Illuminate\Console\Command;

/** Prints fresh, independent 256-bit keys for every purpose (spec §13, §26.3). */
class GenerateKeys extends Command
{
    protected $signature = 'ffarena:generate-keys';

    protected $description = 'Generate FF ARENA cryptographic keys (paste into .env; back them up offline)';

    public function handle(): int
    {
        $this->warn('Store these in .env only. Losing FF_DATA_KEY / FF_FILE_KEY makes encrypted data UNRECOVERABLE.');
        foreach (['FF_DATA_KEY', 'FF_FILE_KEY', 'FF_FP_MYKAD_KEY', 'FF_FP_EMAIL_KEY', 'FF_FP_SPM_KEY', 'FF_FP_RECEIPT_KEY', 'FF_QR_KEY'] as $k) {
            $this->line($k.'='.KeyMaterial::generate());
        }

        return self::SUCCESS;
    }
}
