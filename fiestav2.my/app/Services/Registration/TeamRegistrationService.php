<?php

namespace App\Services\Registration;

use App\Enums\PaymentStatus;
use App\Enums\ReceiptStatus;
use App\Enums\SquadStatus;
use App\Enums\TeamStatus;
use App\Enums\WindowType;
use App\Exceptions\BusinessRuleException;
use App\Models\PaymentReceipt;
use App\Models\School;
use App\Models\SquadSubmission;
use App\Models\Team;
use App\Models\Tournament;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\IdentifierService;
use App\Services\Normalizers\TeamNameNormalizer;
use App\Services\Notify;
use App\Services\Uploads\FileInspector;
use App\Services\WindowService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Team registration workflow (spec §9, §14 Window 1). */
class TeamRegistrationService
{
    public function __construct(
        private readonly WindowService $windows,
        private readonly IdentifierService $ids,
        private readonly FileInspector $inspector,
        private readonly AuditLogger $audit,
        private readonly Notify $notify,
    ) {}

    public function validateName(Tournament $t, string $input, ?string $exceptTeamId = null): string
    {
        $display = TeamNameNormalizer::display($input);
        if (! TeamNameNormalizer::isValid($display, $t->team_name_max_length)) {
            throw new BusinessRuleException(__('validation.custom.team_name.format', ['max' => $t->team_name_max_length]), 'name');
        }
        $exists = Team::where('tournament_id', $t->id)->where('name_normalized', TeamNameNormalizer::key($display))
            ->when($exceptTeamId, fn ($q) => $q->where('id', '!=', $exceptTeamId))->exists();
        if ($exists) {
            throw new BusinessRuleException(__('validation.custom.team_name.taken'), 'name');
        }

        return $display;
    }

    public function assertSchoolAllowed(Tournament $t, string $schoolId, ?string $exceptTeamId = null): School
    {
        $school = School::where('id', $schoolId)->where('is_active', true)->first()
            ?? throw new BusinessRuleException(__('validation.custom.school.invalid'), 'school_id');
        if (! $t->allow_multiple_teams_per_school) {
            $taken = Team::where('tournament_id', $t->id)->where('school_id', $schoolId)
                ->whereNotIn('status', [TeamStatus::REJECTED->value, TeamStatus::WITHDRAWN->value])
                ->when($exceptTeamId, fn ($q) => $q->where('id', '!=', $exceptTeamId))->exists();
            if ($taken) {
                throw new BusinessRuleException(__('validation.custom.school.taken'), 'school_id');
            }
        }

        return $school;
    }

    public function create(Tournament $t, User $captain, string $name, string $schoolId, UploadedFile $logo): Team
    {
        $this->windows->assertOpen($t, WindowType::TEAM);
        if (Team::where('tournament_id', $t->id)->where('captain_user_id', $captain->id)->exists()) {
            throw new BusinessRuleException(__('errors.one_team_per_captain'));
        }
        $display = $this->validateName($t, $name);
        $this->assertSchoolAllowed($t, $schoolId);
        $logoPath = $this->storeLogo($logo);

        try {
            return DB::transaction(function () use ($t, $captain, $display, $schoolId, $logoPath) {
                $team = new Team;
                $team->forceFill([
                    'tournament_id' => $t->id,
                    'code' => $this->ids->next(IdentifierService::TEAM, $t->code_prefix),
                    'captain_user_id' => $captain->id,
                    'name' => $display,
                    'name_normalized' => TeamNameNormalizer::key($display),
                    'school_id' => $schoolId,
                    'logo_path' => $logoPath,
                    'status' => TeamStatus::DRAFT,
                    'payment_status' => PaymentStatus::UNPAID,
                ])->save();
                $squad = new SquadSubmission;
                $squad->forceFill(['team_id' => $team->id, 'status' => SquadStatus::NOT_STARTED])->save();
                $this->audit->log('team.created', 'team', $team->id, null, ['code' => $team->code, 'name' => $team->name]);

                return $team;
            });
        } catch (UniqueConstraintViolationException) {
            Storage::disk('public')->delete($logoPath);
            throw new BusinessRuleException(__('validation.custom.team_name.taken'), 'name');
        }
    }

    public function update(Team $team, ?string $name, ?string $schoolId, ?UploadedFile $logo): Team
    {
        $t = $team->tournament;
        if (! $team->status->isEditableByCaptain()) {
            throw new BusinessRuleException(__('errors.team_not_editable'));
        }
        $this->windows->assertOpen($t, WindowType::TEAM);
        $before = ['name' => $team->name, 'school_id' => $team->school_id];

        if ($name !== null) {
            $display = $this->validateName($t, $name, $team->id);
            $team->name = $display;
            $team->name_normalized = TeamNameNormalizer::key($display);
        }
        if ($schoolId !== null && $schoolId !== $team->school_id) {
            $this->assertSchoolAllowed($t, $schoolId, $team->id);
            $team->school_id = $schoolId;
        }
        if ($logo) {
            $old = $team->logo_path;
            $team->logo_path = $this->storeLogo($logo);
            if ($old) {
                Storage::disk('public')->delete($old);
            }
        }
        try {
            $team->save();
        } catch (UniqueConstraintViolationException) {
            throw new BusinessRuleException(__('validation.custom.team_name.taken'), 'name');
        }
        $this->audit->log('team.updated', 'team', $team->id, $before, ['name' => $team->name, 'school_id' => $team->school_id]);

        return $team;
    }

    public function submit(Team $team): Team
    {
        $t = $team->tournament;
        $this->windows->assertOpen($t, WindowType::TEAM);

        return DB::transaction(function () use ($team, $t) {
            $team = Team::lockForUpdate()->find($team->id);
            if (! $team->logo_path) {
                throw new BusinessRuleException(__('errors.logo_required'));
            }
            if (! $team->school_id) {
                throw new BusinessRuleException(__('validation.custom.school.invalid'));
            }
            $receipts = PaymentReceipt::where('team_id', $team->id)->where('status', '!=', ReceiptStatus::REJECTED->value)->count();
            if ($receipts < 1) {
                throw new BusinessRuleException(__('errors.receipt_required'));
            }

            // Capacity: serialise submissions on the tournament row.
            Tournament::lockForUpdate()->find($t->id);
            $target = TeamStatus::SUBMITTED;
            if ($team->status !== TeamStatus::CORRECTION_REQUIRED && $t->max_teams !== null) {
                $occupied = Team::where('tournament_id', $t->id)->whereIn('status', TeamStatus::occupyingSlot())->count();
                if ($occupied >= $t->max_teams) {
                    if (! $t->waitlist_enabled) {
                        throw new BusinessRuleException(__('errors.capacity_reached'));
                    }
                    $target = TeamStatus::WAITLISTED;
                }
            }
            if ($team->status === TeamStatus::WAITLISTED && $target === TeamStatus::WAITLISTED) {
                throw new BusinessRuleException(__('errors.still_waitlisted'));
            }
            $team->status->assertTransitionTo($target);
            $from = $team->status;
            $team->status = $target;
            $team->submitted_at = now();
            if ($target === TeamStatus::WAITLISTED) {
                $team->waitlist_position = (int) Team::where('tournament_id', $t->id)->max('waitlist_position') + 1;
            } else {
                $team->waitlist_position = null;
            }
            $team->save();

            PaymentReceipt::where('team_id', $team->id)->where('status', ReceiptStatus::DRAFT->value)
                ->update(['status' => ReceiptStatus::PENDING_VERIFICATION->value]);
            app(PaymentService::class)->recalculate($team);
            $this->audit->log('team.submitted', 'team', $team->id, ['status' => $from->value], ['status' => $target->value]);
            $this->notify->captain($team, $target === TeamStatus::WAITLISTED ? 'team_waitlisted' : 'team_submitted', ['team' => $team->name]);

            return $team;
        });
    }

    public function approve(Team $team, User $admin): void
    {
        DB::transaction(function () use ($team, $admin) {
            $team = Team::lockForUpdate()->find($team->id);
            $team->status->assertTransitionTo(TeamStatus::APPROVED);
            app(PaymentService::class)->recalculate($team);
            $team->refresh();
            if (! in_array($team->payment_status, [PaymentStatus::VERIFIED, PaymentStatus::OVERPAID], true)) {
                throw new BusinessRuleException(__('errors.payment_insufficient', [
                    'verified' => PaymentService::format($team->verified_amount_cents), 'fee' => $team->tournament->feeFormatted()]));
            }
            $from = $team->status->value;
            $team->forceFill(['status' => TeamStatus::APPROVED, 'approved_at' => now(), 'approved_by' => $admin->id, 'correction_note' => null])->save();
            $this->audit->log('team.approved', 'team', $team->id, ['status' => $from], ['status' => 'APPROVED', 'overpaid' => $team->payment_status === PaymentStatus::OVERPAID]);
        });
        $this->notify->captain($team, 'team_approved', ['team' => $team->name]);
    }

    public function requestCorrection(Team $team, User $admin, string $note): void
    {
        DB::transaction(function () use ($team, $note) {
            $team = Team::lockForUpdate()->find($team->id);
            $team->status->assertTransitionTo(TeamStatus::CORRECTION_REQUIRED);
            $from = $team->status->value;
            $team->forceFill(['status' => TeamStatus::CORRECTION_REQUIRED, 'correction_note' => $note])->save();
            $this->audit->log('team.correction_requested', 'team', $team->id, ['status' => $from], ['status' => 'CORRECTION_REQUIRED'], $note);
        });
        $this->notify->captain($team, 'team_correction', ['team' => $team->name, 'note' => $note]);
    }

    public function reject(Team $team, User $admin, string $reason): void
    {
        DB::transaction(function () use ($team, $reason) {
            $team = Team::lockForUpdate()->find($team->id);
            $team->status->assertTransitionTo(TeamStatus::REJECTED);
            $from = $team->status->value;
            $team->forceFill(['status' => TeamStatus::REJECTED, 'rejection_reason' => $reason])->save();
            $this->audit->log('team.rejected', 'team', $team->id, ['status' => $from], ['status' => 'REJECTED'], $reason);
        });
        $this->notify->captain($team, 'team_rejected', ['team' => $team->name, 'reason' => $reason]);
    }

    /** Admin-authorised change of represented school after approval (spec §9.2). */
    public function changeSchoolByAdmin(Team $team, string $schoolId, string $reason): void
    {
        DB::transaction(function () use ($team, $schoolId, $reason) {
            $team = Team::lockForUpdate()->find($team->id);
            $this->assertSchoolAllowed($team->tournament, $schoolId, $team->id);
            $before = $team->school_id;
            $team->forceFill(['school_id' => $schoolId])->save();
            // Every active player must be re-validated by an Admin.
            app(PlayerRegistrationService::class)->flagTeamForRevalidation($team, $reason);
            $this->audit->log('team.school_changed', 'team', $team->id, ['school_id' => $before], ['school_id' => $schoolId], $reason);
        });
    }

    private function storeLogo(UploadedFile $logo): string
    {
        $png = $this->inspector->sanitiseLogo($logo);
        $path = 'logos/'.Str::random(40).'.png';
        Storage::disk('public')->put($path, $png);

        return $path;
    }
}
