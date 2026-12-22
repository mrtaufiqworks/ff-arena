<?php

namespace App\Services\Privacy;

use App\Enums\PlayerStatus;
use App\Models\ConsentReference;
use App\Models\PaymentReceipt;
use App\Models\Player;
use App\Models\PrivateDocument;
use App\Models\Refund;
use App\Models\Role;
use App\Models\Team;
use App\Models\Tournament;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Integration\IntegrationOutbox;
use Illuminate\Support\Facades\DB;

/**
 * Personal-data deletion (spec §28). Deletion covers every store:
 *  - Google Sheets rows (PRIVATE_PLAYERS/USERS/PAYMENTS/DOCUMENTS/REFUNDS/CONSENT) via outbox VAULT_DELETE
 *  - Google Drive / local encrypted files via outbox DOCUMENT_DELETE
 *  - MySQL keyed fingerprints and masked fragments are overwritten
 *  - Temporary staged files are removed with their documents
 * Backups taken before deletion still contain encrypted copies until they age out
 * of backup retention (see PRIVACY_AND_DATA_RETENTION.md).
 */
class RetentionService
{
    public function __construct(private readonly IntegrationOutbox $outbox, private readonly AuditLogger $audit) {}

    public function dueAt(Tournament $t): \DateTimeInterface
    {
        return $t->endsAt()->addDays((int) $t->setting('retention_days_after_event'));
    }

    public function isDue(Tournament $t): bool
    {
        return now() >= $this->dueAt($t);
    }

    /** @return array{players:int, captains:int, receipts:int, documents:int} */
    public function preview(Tournament $t): array
    {
        return [
            'players' => Player::where('tournament_id', $t->id)->whereNull('personal_data_purged_at')->count(),
            'captains' => $this->captains($t)->count(),
            'receipts' => PaymentReceipt::where('tournament_id', $t->id)->count(),
            'documents' => PrivateDocument::where('tournament_id', $t->id)->whereNotNull('vault_ref')->count()
                + PrivateDocument::where('tournament_id', $t->id)->whereNotNull('staging_name')->count(),
        ];
    }

    public function purgeTournament(Tournament $t, ?User $by): array
    {
        $stats = ['players' => 0, 'captains' => 0, 'receipts' => 0, 'documents' => 0];
        foreach (Player::where('tournament_id', $t->id)->whereNull('personal_data_purged_at')->get() as $p) {
            $this->purgePlayer($p, $by, 'retention');
            $stats['players']++;
        }
        foreach (PaymentReceipt::where('tournament_id', $t->id)->get() as $r) {
            $this->outbox->enqueue(IntegrationOutbox::VAULT_DELETE, 'PURGE', $r->id, 'purge-payment:'.$r->id, ['record_id' => $r->id], 'PRIVATE_PAYMENTS');
            $stats['receipts']++;
        }
        foreach (Refund::where('tournament_id', $t->id)->get() as $r) {
            $this->outbox->enqueue(IntegrationOutbox::VAULT_DELETE, 'PURGE', $r->id, 'purge-refund:'.$r->id, ['record_id' => $r->id], 'PRIVATE_REFUNDS');
        }
        foreach (PrivateDocument::where('tournament_id', $t->id)->where(fn ($q) => $q->whereNotNull('vault_ref')->orWhereNotNull('staging_name'))->get() as $d) {
            $this->purgeDocument($d);
            $stats['documents']++;
        }
        foreach ($this->captains($t)->get() as $u) {
            $this->purgeUser($u, $by, 'retention');
            $stats['captains']++;
        }
        $this->audit->log('privacy.retention_purge', 'tournament', $t->id, null, $stats);
        $this->outbox->processDue(40);

        return $stats;
    }

    public function purgePlayer(Player $p, ?User $by, string $reason): void
    {
        DB::transaction(function () use ($p, $reason) {
            $this->outbox->enqueue(IntegrationOutbox::VAULT_DELETE, 'PURGE', $p->id, 'purge-player:'.$p->id, ['record_id' => $p->id], 'PRIVATE_PLAYERS');
            foreach (ConsentReference::where('subject_type', 'PLAYER')->where('subject_id', $p->id)->get() as $c) {
                $this->outbox->enqueue(IntegrationOutbox::VAULT_DELETE, 'PURGE', $c->id, 'purge-consent:'.$c->id, ['record_id' => $c->id], 'CONSENT_RECORDS');
            }
            foreach (PrivateDocument::where('owner_type', 'PLAYER')->where('owner_id', $p->id)->get() as $d) {
                $this->purgeDocument($d);
            }
            $p->forceFill([
                'mykad_fp' => hash('sha256', 'purged|'.$p->id), 'mykad_last4' => 'XXXX', 'spm_fp' => null,
                'active_identity_key' => null, 'active_alumni_spm_key' => null, 'active_home_key' => null, 'active_away_key' => null,
                'eligibility_snapshot' => null, 'correction_note' => null, 'rejection_reason' => null,
                'status' => $p->status->isActive() ? PlayerStatus::RELEASED : $p->status,
                'personal_data_purged_at' => now(),
            ])->save();
            $this->audit->log('privacy.player_purged', 'player', $p->id, null, null, $reason);
        });
    }

    public function purgeUser(User $u, ?User $by, string $reason): void
    {
        DB::transaction(function () use ($u, $reason) {
            $this->outbox->enqueue(IntegrationOutbox::VAULT_DELETE, 'PURGE', $u->id, 'purge-user:'.$u->id, ['record_id' => $u->id], 'PRIVATE_USERS');
            $u->forceFill([
                'email_fp' => hash('sha256', 'purged|'.$u->id), 'email_hint' => 'deleted', 'status' => 'SUSPENDED',
                'mfa_secret_enc' => null, 'mfa_recovery_codes_enc' => null, 'mfa_enabled_at' => null,
                'remember_token' => null, 'session_version' => $u->session_version + 1, 'personal_data_purged_at' => now(),
            ])->save();
            DB::table('sessions')->where('user_id', $u->id)->delete();
            DB::table('notifications')->where('notifiable_id', $u->id)->delete();
            $this->audit->log('privacy.user_purged', 'user', $u->id, null, null, $reason);
        });
    }

    private function purgeDocument(PrivateDocument $d): void
    {
        $this->outbox->enqueue(IntegrationOutbox::DOCUMENT_DELETE, 'PURGE', $d->id, 'purge-doc:'.$d->id, ['document_id' => $d->id]);
        $d->forceFill(['verification_status' => 'SUPERSEDED'])->save();
    }

    private function captains(Tournament $t)
    {
        $captainRole = Role::where('name', 'CAPTAIN')->value('id');

        return User::whereNull('personal_data_purged_at')
            ->whereIn('id', Team::where('tournament_id', $t->id)->select('captain_user_id'))
            ->whereHas('roles', fn ($q) => $q->where('roles.id', $captainRole));
    }
}
