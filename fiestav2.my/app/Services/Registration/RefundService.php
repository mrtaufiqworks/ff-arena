<?php

namespace App\Services\Registration;

use App\Enums\PaymentStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\Refund;
use App\Models\Team;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Integration\DocumentService;
use App\Services\Integration\IntegrationOutbox;
use App\Services\Notify;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/** Records refunds (no payment gateway: the transfer is made outside the system). */
class RefundService
{
    public function __construct(
        private readonly DocumentService $docs,
        private readonly IntegrationOutbox $outbox,
        private readonly AuditLogger $audit,
        private readonly Notify $notify,
    ) {}

    public function record(Team $team, User $admin, string $amount, string $reason, ?string $privateDetails, ?UploadedFile $proof): Refund
    {
        $cents = PaymentService::toCents($amount);
        if (! $cents || $cents <= 0) {
            throw new BusinessRuleException(__('validation.custom.amount.positive'), 'amount');
        }
        $already = (int) Refund::where('team_id', $team->id)->sum('amount_cents');
        if ($already + $cents > $team->verified_amount_cents) {
            throw new BusinessRuleException(__('refunds.exceeds_verified'));
        }
        $refund = DB::transaction(function () use ($team, $admin, $cents, $reason, $privateDetails, $proof, $already) {
            $r = new Refund;
            $r->id = $r->newUniqueId();
            if ($proof) {
                $doc = $this->docs->stage($proof, $team->tournament_id, 'TEAM', $team->id, 'REFUND', ['pdf', 'jpg', 'jpeg', 'png'], $admin->id);
                $r->document_id = $doc->id;
                $this->outbox->enqueue(IntegrationOutbox::DOCUMENT_UPLOAD, 'DOCUMENT', $doc->id, 'doc-upload:'.$doc->id,
                    ['document_id' => $doc->id, 'owner_code' => $team->code, 'original_filename' => $proof->getClientOriginalName()]);
            }
            $r->forceFill(['tournament_id' => $team->tournament_id, 'team_id' => $team->id, 'amount_cents' => $cents, 'reason' => $reason,
                'recorded_by' => $admin->id, 'refunded_at' => now()])->save();
            if ($privateDetails) {
                $this->outbox->enqueue(IntegrationOutbox::VAULT_UPSERT, 'REFUND', $r->id, 'refund-vault:'.$r->id,
                    ['record_id' => $r->id, 'fields' => ['team_code' => $team->code, 'details' => mb_substr($privateDetails, 0, 2000)]], 'PRIVATE_REFUNDS');
            }
            if ($already + $cents >= $team->verified_amount_cents) {
                $team->forceFill(['payment_status' => PaymentStatus::REFUNDED])->save();
            }
            $this->audit->log('payment.refund_recorded', 'team', $team->id, null, ['amount_cents' => $cents], $reason);

            return $r;
        });
        $this->outbox->processEntity('REFUND', $refund->id);
        if ($refund->document_id) {
            $this->outbox->processEntity('DOCUMENT', $refund->document_id);
        }
        $this->notify->captain($team, 'refund_recorded', ['amount' => PaymentService::format($cents)]);

        return $refund;
    }
}
