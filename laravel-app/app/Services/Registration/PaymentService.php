<?php

namespace App\Services\Registration;

use App\Enums\PaymentStatus;
use App\Enums\ReceiptStatus;
use App\Enums\TeamStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\PaymentReceipt;
use App\Models\Team;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Crypto\Fingerprinter;
use App\Services\IdentifierService;
use App\Services\Integration\DocumentService;
use App\Services\Integration\IntegrationOutbox;
use App\Services\Notify;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Receipt upload and verification (spec §10). All money is integer cents.
 * Only VERIFIED receipts count towards the official total.
 */
class PaymentService
{
    public function __construct(
        private readonly DocumentService $documents,
        private readonly IntegrationOutbox $outbox,
        private readonly Fingerprinter $fp,
        private readonly IdentifierService $ids,
        private readonly AuditLogger $audit,
        private readonly Notify $notify,
    ) {}

    public static function toCents(string|int|float|null $amount): ?int
    {
        if ($amount === null || $amount === '') {
            return null;
        }
        $s = trim((string) $amount);
        if (! preg_match('/^\d{1,6}(\.\d{1,2})?$/', $s)) {
            throw new BusinessRuleException(__('validation.custom.amount.format'), 'amount');
        }
        [$whole, $frac] = array_pad(explode('.', $s, 2), 2, '0');

        return (int) $whole * 100 + (int) str_pad($frac, 2, '0');
    }

    public static function format(int $cents, string $currency = 'MYR'): string
    {
        return $currency.' '.number_format(intdiv($cents, 100)).'.'.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    public function upload(Team $team, User $captain, UploadedFile $file, ?string $declaredAmount, ?string $transactionRef, ?string $payerName): PaymentReceipt
    {
        if (in_array($team->status, [TeamStatus::REJECTED, TeamStatus::WITHDRAWN, TeamStatus::DISQUALIFIED], true)) {
            throw new BusinessRuleException(__('errors.team_not_editable'));
        }
        $declared = self::toCents($declaredAmount);
        $ref = $transactionRef !== null ? mb_strtoupper(preg_replace('/\s+/', '', trim($transactionRef))) : null;
        $ref = $ref === '' ? null : $ref;
        if ($ref !== null && ! preg_match('/^[A-Z0-9\-\/_.#]{3,60}$/', $ref)) {
            throw new BusinessRuleException(__('validation.custom.transaction_ref.format'), 'transaction_ref');
        }

        try {
            $receipt = DB::transaction(function () use ($team, $captain, $file, $declared, $ref, $payerName) {
                $doc = $this->documents->stage($file, $team->tournament_id, 'TEAM', $team->id, 'RECEIPT', ['pdf', 'jpg', 'jpeg', 'png'], $captain->id);
                $refFp = $ref ? $this->fp->transactionRef($ref) : null;

                $r = new PaymentReceipt;
                $r->forceFill([
                    'tournament_id' => $team->tournament_id,
                    'team_id' => $team->id,
                    'code' => $this->ids->next(IdentifierService::RECEIPT),
                    'document_id' => $doc->id,
                    'file_fp' => $doc->content_fp,
                    'active_file_key' => $team->tournament_id.':'.$doc->content_fp,
                    'transaction_ref_fp' => $refFp,
                    'declared_amount_cents' => $declared,
                    'status' => $team->status === TeamStatus::DRAFT ? ReceiptStatus::DRAFT : ReceiptStatus::PENDING_VERIFICATION,
                    'uploaded_at' => now(),
                    'duplicate_ref_flag' => $refFp !== null && PaymentReceipt::where('tournament_id', $team->tournament_id)
                        ->where('transaction_ref_fp', $refFp)->where('status', '!=', ReceiptStatus::REJECTED->value)->exists(),
                ])->save();

                $this->outbox->enqueue(IntegrationOutbox::DOCUMENT_UPLOAD, 'DOCUMENT', $doc->id, 'doc-upload:'.$doc->id,
                    ['document_id' => $doc->id, 'owner_code' => $team->code, 'original_filename' => $file->getClientOriginalName()]);
                $this->outbox->enqueue(IntegrationOutbox::VAULT_UPSERT, 'DOCUMENT', $doc->id, 'payment-vault:'.$r->id, [
                    'record_id' => $r->id,
                    'fields' => ['receipt_code' => $r->code, 'team_code' => $team->code, 'transaction_ref' => $ref, 'payer_name' => $payerName ? mb_substr(trim($payerName), 0, 120) : null,
                        'declared_amount' => $declared !== null ? self::format($declared) : null],
                ], 'PRIVATE_PAYMENTS');

                $this->recalculate($team);
                $this->audit->log('payment.receipt_uploaded', 'payment_receipt', $r->id, null, ['team' => $team->code, 'declared_cents' => $declared, 'duplicate_ref' => $r->duplicate_ref_flag]);

                return $r;
            });
        } catch (UniqueConstraintViolationException) {
            throw new BusinessRuleException(__('errors.receipt_duplicate_file'), 'receipt');
        }

        $this->outbox->processEntity('DOCUMENT', $receipt->document_id);

        return $receipt;
    }

    /** Captain may remove a receipt only while it is unsubmitted (DRAFT). */
    public function removeDraft(PaymentReceipt $receipt): void
    {
        if ($receipt->status !== ReceiptStatus::DRAFT) {
            throw new BusinessRuleException(__('errors.receipt_not_removable'));
        }
        DB::transaction(function () use ($receipt) {
            $docId = $receipt->document_id;
            $this->outbox->enqueue(IntegrationOutbox::DOCUMENT_DELETE, 'DOCUMENT_DELETE', $docId, 'doc-delete:'.$docId, ['document_id' => $docId]);
            $this->outbox->enqueue(IntegrationOutbox::VAULT_DELETE, 'DOCUMENT_DELETE', $docId, 'payment-vault-delete:'.$receipt->id, ['record_id' => $receipt->id], 'PRIVATE_PAYMENTS');
            $team = $receipt->team;
            $this->audit->log('payment.receipt_removed', 'payment_receipt', $receipt->id);
            $receipt->delete();
            $this->recalculate($team);
        });
    }

    public function verify(PaymentReceipt $receipt, User $admin, string $verifiedAmount): void
    {
        $cents = self::toCents($verifiedAmount);
        if ($cents === null || $cents <= 0) {
            throw new BusinessRuleException(__('validation.custom.amount.positive'), 'verified_amount');
        }
        DB::transaction(function () use ($receipt, $admin, $cents) {
            $receipt = PaymentReceipt::lockForUpdate()->findOrFail($receipt->id);
            $receipt->status->assertTransitionTo(ReceiptStatus::VERIFIED);
            if ($receipt->document?->sync_status !== 'SYNCED') {
                throw new BusinessRuleException(__('errors.document_not_synced'));
            }
            if ($receipt->transaction_ref_fp && PaymentReceipt::where('tournament_id', $receipt->tournament_id)
                ->where('transaction_ref_fp', $receipt->transaction_ref_fp)->where('id', '!=', $receipt->id)
                ->where('status', ReceiptStatus::VERIFIED->value)->exists()) {
                throw new BusinessRuleException(__('errors.receipt_duplicate_reference'));
            }
            $receipt->forceFill(['status' => ReceiptStatus::VERIFIED, 'verified_amount_cents' => $cents, 'verified_at' => now(), 'verified_by' => $admin->id, 'rejection_reason' => null])->save();
            $receipt->document->forceFill(['verification_status' => 'VERIFIED'])->save();
            $this->recalculate($receipt->team);
            $this->audit->log('payment.receipt_verified', 'payment_receipt', $receipt->id, null, ['verified_cents' => $cents]);
        });
        $this->notify->captain($receipt->team, 'payment_verified', ['code' => $receipt->code]);
    }

    public function reject(PaymentReceipt $receipt, User $admin, string $reason): void
    {
        DB::transaction(function () use ($receipt, $admin, $reason) {
            $receipt = PaymentReceipt::lockForUpdate()->findOrFail($receipt->id);
            $receipt->status->assertTransitionTo(ReceiptStatus::REJECTED);
            $before = ['status' => $receipt->status->value, 'verified_cents' => $receipt->verified_amount_cents];
            $receipt->forceFill(['status' => ReceiptStatus::REJECTED, 'verified_amount_cents' => null, 'verified_at' => now(), 'verified_by' => $admin->id,
                'rejection_reason' => $reason, 'active_file_key' => null])->save();
            $receipt->document->forceFill(['verification_status' => 'REJECTED'])->save();
            $this->recalculate($receipt->team);
            $this->audit->log('payment.receipt_rejected', 'payment_receipt', $receipt->id, $before, ['status' => 'REJECTED'], $reason);
        });
        $this->notify->captain($receipt->team, 'payment_rejected', ['code' => $receipt->code, 'reason' => $reason]);
    }

    /** Derive team payment status from receipts. Called inside transactions. */
    public function recalculate(Team $team): void
    {
        $team = Team::lockForUpdate()->find($team->id);
        if ($team->payment_status === PaymentStatus::REFUNDED) {
            return;
        }
        $fee = $team->tournament->fee_cents;
        $receipts = PaymentReceipt::where('team_id', $team->id)->get();
        $verified = (int) $receipts->where('status', ReceiptStatus::VERIFIED)->sum('verified_amount_cents');
        $pending = $receipts->whereIn('status', [ReceiptStatus::PENDING_VERIFICATION, ReceiptStatus::DRAFT])->count();
        $rejected = $receipts->where('status', ReceiptStatus::REJECTED)->count();

        $status = match (true) {
            $verified > $fee => PaymentStatus::OVERPAID,
            $verified === $fee && $fee > 0 => PaymentStatus::VERIFIED,
            $verified > 0 => PaymentStatus::PARTIALLY_PAID,
            $pending > 0 => PaymentStatus::PENDING_VERIFICATION,
            $rejected > 0 => PaymentStatus::REJECTED,
            default => PaymentStatus::UNPAID,
        };
        $team->forceFill(['verified_amount_cents' => $verified, 'payment_status' => $status])->save();
    }
}
