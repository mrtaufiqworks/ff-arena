<?php

namespace App\Services\Registration;

use App\Enums\PlayerCategory;
use App\Enums\PlayerStatus;
use App\Enums\SquadStatus;
use App\Enums\WindowType;
use App\Exceptions\BusinessRuleException;
use App\Models\ConsentReference;
use App\Models\SquadSubmission;
use App\Models\Team;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Notify;
use App\Services\WindowService;
use Illuminate\Support\Facades\DB;

/** Squad composition, final confirmation, approval and locking (spec §8.1, §14 Window 4). */
class SquadService
{
    public function __construct(
        private readonly WindowService $windows,
        private readonly AuditLogger $audit,
        private readonly Notify $notify,
    ) {}

    /** @return array<string,int|bool|list<string>> */
    public function summary(Team $team): array
    {
        $t = $team->tournament;
        $players = $team->activePlayers()->with(['photo', 'certificate', 'guardianDocument'])->get();
        $alumni = $players->where('category', PlayerCategory::ALUMNI)->count();
        $imports = $players->where('category', PlayerCategory::IMPORT)->count();
        $byStatus = fn (PlayerStatus ...$s) => $players->filter(fn ($p) => in_array($p->status, $s, true))->count();

        $blockers = [];
        $total = $players->count();
        if ($total < $t->min_players) {
            $blockers[] = __('squad.blocker_min', ['min' => $t->min_players]);
        }
        if ($total > $t->max_players) {
            $blockers[] = __('squad.blocker_max', ['max' => $t->max_players]);
        }
        if ($imports > $t->max_imports) {
            $blockers[] = __('squad.blocker_imports', ['max' => $t->max_imports]);
        }
        if ($byStatus(PlayerStatus::PENDING_SYNC, PlayerStatus::DRAFT) > 0 || $players->where('sync_status', '!=', 'SYNCED')->count() > 0) {
            $blockers[] = __('squad.blocker_sync');
        }
        if ($byStatus(PlayerStatus::CORRECTION_REQUIRED) > 0) {
            $blockers[] = __('squad.blocker_corrections');
        }
        $missingDocs = $players->filter(fn ($p) => ! $p->photo || ! $p->certificate
            || (($p->eligibility_snapshot['requires_guardian_consent'] ?? false) && ! $p->guardianDocument))->count();
        if ($missingDocs > 0) {
            $blockers[] = __('squad.blocker_documents');
        }

        return [
            'total' => $total,
            'max' => $t->max_players,
            'min' => $t->min_players,
            'alumni' => $alumni,
            'imports' => $imports,
            'max_imports' => $t->max_imports,
            'pending' => $byStatus(PlayerStatus::PENDING_SYNC, PlayerStatus::SUBMITTED, PlayerStatus::UNDER_REVIEW),
            'approved' => $byStatus(PlayerStatus::APPROVED),
            'correction' => $byStatus(PlayerStatus::CORRECTION_REQUIRED),
            'rejected' => $team->players()->where('status', PlayerStatus::REJECTED->value)->count(),
            'remaining' => max(0, $t->max_players - $total),
            'import_slots_left' => max(0, $t->max_imports - $imports),
            'blockers' => $blockers,
            'can_submit' => $blockers === [],
        ];
    }

    public function submitFinal(Team $team, User $captain, bool $acceptRegulations): SquadSubmission
    {
        $this->windows->assertOpen($team->tournament, WindowType::FINAL);
        if (! $acceptRegulations) {
            throw new BusinessRuleException(__('squad.regulations_required'), 'accept_regulations');
        }

        return DB::transaction(function () use ($team, $captain) {
            Team::lockForUpdate()->find($team->id);
            $squad = SquadSubmission::where('team_id', $team->id)->lockForUpdate()->firstOrFail();
            $summary = $this->summary($team);
            if (! $summary['can_submit']) {
                throw new BusinessRuleException($summary['blockers'][0]);
            }
            $squad->status->assertTransitionTo(SquadStatus::SUBMITTED);
            $from = $squad->status->value;
            $squad->forceFill(['status' => SquadStatus::SUBMITTED, 'submitted_at' => now(), 'regulations_accepted_at' => now(), 'correction_note' => null])->save();
            $c = new ConsentReference;
            $c->forceFill(['tournament_id' => $team->tournament_id, 'subject_type' => 'USER', 'subject_id' => $captain->id,
                'consent_type' => 'REGULATIONS', 'policy_version' => PlayerRegistrationService::POLICY_VERSION, 'recorded_by' => $captain->id])->save();
            $this->audit->log('squad.submitted', 'squad', $squad->id, ['status' => $from], ['status' => 'SUBMITTED', 'total' => $summary['total'], 'imports' => $summary['imports']]);

            return $squad;
        });
    }

    public function approve(Team $team, User $admin): void
    {
        DB::transaction(function () use ($team) {
            $squad = SquadSubmission::where('team_id', $team->id)->lockForUpdate()->firstOrFail();
            $squad->status->assertTransitionTo(SquadStatus::APPROVED);
            $summary = $this->summary($team);
            if (! $summary['can_submit'] || $summary['approved'] !== $summary['total']) {
                throw new BusinessRuleException(__('squad.all_players_must_be_approved'));
            }
            $squad->forceFill(['status' => SquadStatus::APPROVED, 'approved_at' => now(), 'approved_by' => auth()->id()])->save();
            $this->audit->log('squad.approved', 'squad', $squad->id, null, ['status' => 'APPROVED']);
        });
        $this->notify->captain($team, 'squad_approved', ['team' => $team->name]);
    }

    public function lock(Team $team, User $admin): void
    {
        DB::transaction(function () use ($team, $admin) {
            $squad = SquadSubmission::where('team_id', $team->id)->lockForUpdate()->firstOrFail();
            $squad->status->assertTransitionTo(SquadStatus::LOCKED);
            $squad->forceFill(['status' => SquadStatus::LOCKED, 'locked_at' => now(), 'locked_by' => $admin->id])->save();
            $this->audit->log('squad.locked', 'squad', $squad->id, ['status' => 'APPROVED'], ['status' => 'LOCKED']);
        });
        // Official QR credentials activate only once the squad is locked (spec §16).
        app(\App\Services\Accreditation\CardService::class)->activateTeam($team->fresh(), $admin);
        $this->notify->captain($team, 'squad_locked', ['team' => $team->name]);
    }

    public function requestCorrection(Team $team, User $admin, string $note): void
    {
        DB::transaction(function () use ($team, $note) {
            $squad = SquadSubmission::where('team_id', $team->id)->lockForUpdate()->firstOrFail();
            $squad->status->assertTransitionTo(SquadStatus::CORRECTION_REQUIRED);
            $from = $squad->status->value;
            $squad->forceFill(['status' => SquadStatus::CORRECTION_REQUIRED, 'correction_note' => $note])->save();
            $this->audit->log('squad.correction_requested', 'squad', $squad->id, ['status' => $from], ['status' => 'CORRECTION_REQUIRED'], $note);
        });
        $this->notify->captain($team, 'squad_correction', ['team' => $team->name, 'note' => $note]);
    }
}
