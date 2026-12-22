<?php

namespace App\Console\Commands;

use App\Services\Privacy\CaptainDeletionService;
use Illuminate\Console\Command;

class DeleteCaptain extends Command
{
    protected $signature = 'ffarena:delete-captain {email : Login email of the captain account} {--force : Actually delete (without it, only shows what would be deleted)}';

    protected $description = 'Permanently delete a captain account with its team, players, receipts, cards and private files (Google Sheets/Drive included).';

    public function handle(CaptainDeletionService $service): int
    {
        $user = $service->findByEmail((string) $this->argument('email'));
        if (! $user) {
            $this->error('No account found with that email.');

            return self::FAILURE;
        }
        $plan = $service->plan($user);

        $this->info("Account {$user->code} ({$user->email_hint}) · roles: ".(implode(', ', $plan['roles']) ?: '—'));
        $this->table(['Item', 'Count'], [
            ['Teams', $plan['teams']->count().($plan['teams']->isNotEmpty() ? ' ('.$plan['teams']->pluck('name')->implode(', ').')' : '')],
            ['Players', $plan['players']->count()],
            ['Payment receipts', $plan['receipts']->count()],
            ['Refunds', $plan['refunds']->count()],
            ['Private documents (photos, certificates, consent, receipts)', count($plan['document_ids'])],
            ['Consent records', $plan['consents']->count()],
        ]);

        if ($plan['blockers']) {
            foreach ($plan['blockers'] as $b) {
                $this->error($b);
            }

            return self::FAILURE;
        }
        if (! $this->option('force')) {
            $this->warn('Dry run only. Nothing was deleted. Add --force to delete permanently.');

            return self::SUCCESS;
        }
        if ($this->input->isInteractive() && ! $this->confirm('Permanently delete everything listed above? This cannot be undone.', false)) {
            $this->line('Cancelled.');

            return self::SUCCESS;
        }

        $counts = $service->delete($user);
        $this->info('Deleted: '.collect($counts)->map(fn ($v, $k) => "$v $k")->implode(', ').', and the captain account.');
        $this->line('Note: encrypted backups made before today still contain this data until they are deleted or age out.');

        return self::SUCCESS;
    }
}
