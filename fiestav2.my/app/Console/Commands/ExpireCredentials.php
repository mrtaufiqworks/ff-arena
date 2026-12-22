<?php

namespace App\Console\Commands;

use App\Enums\CardStatus;
use App\Models\PlayerCard;
use App\Models\QrCredential;
use Illuminate\Console\Command;

class ExpireCredentials extends Command
{
    protected $signature = 'ffarena:expire-credentials';

    protected $description = 'Mark QR credentials past their expiry as EXPIRED';

    public function handle(): int
    {
        $ids = QrCredential::where('status', 'ACTIVE')->where('expires_at', '<', now())->pluck('player_card_id');
        QrCredential::where('status', 'ACTIVE')->where('expires_at', '<', now())->update(['status' => 'EXPIRED']);
        PlayerCard::whereIn('id', $ids)->where('status', CardStatus::ACTIVE->value)->update(['status' => CardStatus::EXPIRED->value]);
        $this->info('Expired '.$ids->count().' credential(s).');

        return self::SUCCESS;
    }
}
