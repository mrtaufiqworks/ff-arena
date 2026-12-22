<?php

namespace App\Services\Privacy;

use App\Models\ConsentReference;
use App\Models\PaymentReceipt;
use App\Models\Player;
use App\Models\PrivateDocument;
use App\Models\Refund;
use App\Models\Team;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Crypto\Fingerprinter;
use App\Services\Integration\DocumentService;
use App\Services\Normalizers\EmailNormalizer;
use App\Services\Vault\PrivateDataStore;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Hard-deletes a CAPTAIN account and everything it registered (test or withdrawn registrations):
 * Google Sheets rows, Google Drive / local encrypted files, staged files, team logo and all MySQL rows.
 *
 * Refuses staff accounts and teams already used in the competition (groups, fixtures, standings,
 * match squads/events, discipline), so real results can never be destroyed by this tool.
 * Vault deletions run first and synchronously; MySQL rows are removed only after they all succeed,
 * so a failed run can simply be repeated.
 */
class CaptainDeletionService
{
    public function __construct(
        private readonly Fingerprinter $fp,
        private readonly PrivateDataStore $store,
        private readonly DocumentService $documents,
        private readonly AuditLogger $audit,
    ) {}

    public function findByEmail(string $email): ?User
    {
        return User::where('email_fp', $this->fp->email(EmailNormalizer::lookupKey(EmailNormalizer::normalize($email))))->first();
    }

    /** @return array<string, mixed> what would be deleted, plus 'blockers' (list of reasons it cannot be deleted) */
    public function plan(User $user): array
    {
        $roles = $user->roles()->pluck('name')->all();
        $teams = Team::where('captain_user_id', $user->id)->get();
        $teamIds = $teams->pluck('id')->all();
        $players = Player::whereIn('team_id', $teamIds)->get();
        $playerIds = $players->pluck('id')->all();
        $receipts = PaymentReceipt::whereIn('team_id', $teamIds)->get();
        $refunds = Refund::whereIn('team_id', $teamIds)->get();

        $docIds = collect()
            ->merge($players->pluck('photo_document_id'))->merge($players->pluck('certificate_document_id'))->merge($players->pluck('guardian_document_id'))
            ->merge($receipts->pluck('document_id'))->merge($refunds->pluck('document_id'))
            ->merge(PrivateDocument::whereIn('owner_id', array_merge($playerIds, $teamIds, $receipts->pluck('id')->all()))->pluck('id'))
            ->merge(PrivateDocument::where('uploaded_by', $user->id)->pluck('id'))
            ->filter()->unique()->values()->all();

        $blockers = [];
        if (array_diff($roles, ['CAPTAIN'])) {
            $blockers[] = 'This account has a staff role ('.implode(', ', $roles).'). Only captain accounts can be deleted with this tool.';
        }
        if ($teamIds) {
            $used = DB::table('group_teams')->whereIn('team_id', $teamIds)->exists()
                || DB::table('standings')->whereIn('team_id', $teamIds)->exists()
                || DB::table('matches')->where(fn ($q) => $q->whereIn('home_team_id', $teamIds)->orWhereIn('away_team_id', $teamIds))->exists();
            if ($used) {
                $blockers[] = 'The team is already in a group, fixture or standings. Remove it from the competition first (Admin → Competition).';
            }
        }
        if ($playerIds && (DB::table('match_squads')->whereIn('player_id', $playerIds)->exists()
            || DB::table('match_events')->whereIn('player_id', $playerIds)->exists()
            || DB::table('disciplinary_records')->whereIn('player_id', $playerIds)->exists())) {
            $blockers[] = 'Players of this team appear in match records or discipline. They cannot be deleted.';
        }

        return [
            'user' => $user, 'roles' => $roles, 'teams' => $teams, 'players' => $players,
            'receipts' => $receipts, 'refunds' => $refunds, 'document_ids' => $docIds,
            'consents' => ConsentReference::where(fn ($q) => $q->where('subject_type', 'USER')->where('subject_id', $user->id))
                ->orWhere(fn ($q) => $q->where('subject_type', 'PLAYER')->whereIn('subject_id', $playerIds))->get(),
            'blockers' => $blockers,
        ];
    }

    /** @return array<string,int> counts of deleted items */
    public function delete(User $user, ?User $actor = null): array
    {
        $plan = $this->plan($user);
        if ($plan['blockers']) {
            throw new RuntimeException(implode(' ', $plan['blockers']));
        }
        $teamIds = $plan['teams']->pluck('id')->all();
        $playerIds = $plan['players']->pluck('id')->all();
        $receiptIds = $plan['receipts']->pluck('id')->all();
        $refundIds = $plan['refunds']->pluck('id')->all();
        $consentIds = $plan['consents']->pluck('id')->all();
        $docIds = $plan['document_ids'];
        $allIds = array_merge([$user->id], $teamIds, $playerIds, $receiptIds, $refundIds, $consentIds, $docIds);

        // 1. Stop any queued uploads/upserts so nothing is re-created after deletion.
        DB::table('integration_jobs')->whereIn('entity_id', $allIds)->whereIn('status', ['PENDING', 'FAILED', 'PROCESSING'])->delete();

        // 2. Private stores first (Google Sheets / Drive or local encrypted). Idempotent: safe to re-run.
        foreach ($docIds as $id) {
            $this->documents->deleteFromVault($id);
        }
        foreach ($playerIds as $id) {
            $this->store->delete('PRIVATE_PLAYERS', $id);
        }
        foreach ($receiptIds as $id) {
            $this->store->delete('PRIVATE_PAYMENTS', $id);
        }
        foreach ($refundIds as $id) {
            $this->store->delete('PRIVATE_REFUNDS', $id);
        }
        foreach ($consentIds as $id) {
            $this->store->delete('CONSENT_RECORDS', $id);
        }
        $this->store->delete('PRIVATE_USERS', $user->id);

        // 3. MySQL rows, children first.
        $counts = ['teams' => count($teamIds), 'players' => count($playerIds), 'receipts' => count($receiptIds),
            'refunds' => count($refundIds), 'documents' => count($docIds)];
        DB::transaction(function () use ($user, $teamIds, $playerIds, $receiptIds, $refundIds, $consentIds, $docIds, $allIds) {
            $cardIds = DB::table('player_cards')->whereIn('player_id', $playerIds)->pluck('id')->all();
            DB::table('qr_credentials')->whereIn('player_card_id', $cardIds)->delete();
            DB::table('player_cards')->whereIn('id', $cardIds)->delete();
            DB::table('attendance')->whereIn('player_id', $playerIds)->delete();
            DB::table('data_requests')->where(fn ($q) => $q->where('requested_by', $user->id)->orWhereIn('player_id', $playerIds))->delete();
            DB::table('squad_amendments')->whereIn('team_id', $teamIds)->delete();
            DB::table('squad_submissions')->whereIn('team_id', $teamIds)->delete();
            DB::table('consent_references')->whereIn('id', $consentIds)->delete();
            DB::table('players')->whereIn('id', $playerIds)->delete();
            DB::table('payment_receipts')->whereIn('id', $receiptIds)->delete();
            DB::table('refunds')->whereIn('id', $refundIds)->delete();
            DB::table('private_documents')->whereIn('id', $docIds)->delete();
            DB::table('school_requests')->where('requested_by', $user->id)->delete();
            DB::table('integration_jobs')->whereIn('entity_id', $allIds)->delete();
            DB::table('teams')->whereIn('id', $teamIds)->delete();
            DB::table('auth_tokens')->where('user_id', $user->id)->delete();
            DB::table('sessions')->where('user_id', $user->id)->delete();
            DB::table('notifications')->where('notifiable_id', $user->id)->delete();
            DB::table('user_roles')->where('user_id', $user->id)->delete();
            DB::table('users')->where('id', $user->id)->delete();
        });

        // 4. Public team logos.
        foreach ($plan['teams'] as $team) {
            if ($team->logo_path && is_file($path = public_path('uploads/'.$team->logo_path))) {
                @unlink($path);
            }
        }

        $this->audit->log('privacy.captain_deleted', 'user', $user->id, null, $counts, 'Captain account and registrations deleted'.($actor ? '' : ' (console)'));

        return $counts;
    }
}
