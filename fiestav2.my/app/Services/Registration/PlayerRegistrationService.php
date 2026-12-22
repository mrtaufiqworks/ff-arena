<?php

namespace App\Services\Registration;

use App\Enums\PlayerCategory;
use App\Enums\PlayerStatus;
use App\Enums\SquadStatus;
use App\Enums\WindowType;
use App\Exceptions\BusinessRuleException;
use App\Models\ConsentReference;
use App\Models\Player;
use App\Models\SquadAmendment;
use App\Models\SquadSubmission;
use App\Models\Team;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Crypto\Fingerprinter;
use App\Services\IdentifierService;
use App\Services\Integration\DocumentService;
use App\Services\Integration\IntegrationOutbox;
use App\Services\Normalizers\EmailNormalizer;
use App\Services\Normalizers\JerseyNumber;
use App\Services\Normalizers\MyKad;
use App\Services\Normalizers\NameNormalizer;
use App\Services\Normalizers\PhoneNormalizer;
use App\Services\Normalizers\SpmNormalizer;
use App\Services\Notify;
use App\Services\Vault\PrivateDataStore;
use App\Services\WindowService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Player registration (spec §11–§13). Every rule is re-checked server-side
 * inside a transaction; database unique keys are the final guard against
 * concurrent duplicates (identity, alumni SPM number, HOME and effective AWAY jerseys).
 */
class PlayerRegistrationService
{
    public const POLICY_VERSION = '2027.1';

    public function __construct(
        private readonly EligibilityService $eligibility,
        private readonly WindowService $windows,
        private readonly Fingerprinter $fp,
        private readonly IdentifierService $ids,
        private readonly DocumentService $documents,
        private readonly IntegrationOutbox $outbox,
        private readonly AuditLogger $audit,
        private readonly Notify $notify,
    ) {}

    /** Guard shared by add/update/remove. */
    public function assertCaptainCanModify(Team $team): void
    {
        $t = $team->tournament;
        if (! $team->isApprovedAndPaid()) {
            throw new BusinessRuleException(__('errors.player_registration_locked'));
        }
        $this->windows->assertOpen($t, WindowType::PLAYER, WindowType::AMENDMENT);
        $squad = $team->squad;
        if ($squad && ! $squad->status->allowsCaptainEdits()) {
            throw new BusinessRuleException(__('errors.squad_not_editable'));
        }
    }

    /**
     * @param  array{full_name:string, mykad:string, phone:string, email:string, spm_candidate_no?:?string,
     *               spm_exam_year?:?string, original_school_id:?string, home_jersey:mixed, away_jersey?:mixed,
     *               category?:?string, declaration?:bool}  $input
     */
    public function register(Team $team, User $captain, array $input, ?UploadedFile $photo, ?UploadedFile $certificate, ?UploadedFile $guardian = null): Player
    {
        $this->assertCaptainCanModify($team);
        $t = $team->tournament;
        $data = $this->validatePersonal($input, true);
        if (empty($input['declaration'])) {
            throw ValidationException::withMessages(['declaration' => __('validation.custom.declaration.required')]);
        }
        $mykad = $data['mykad'];
        $elig = $this->eligibility->evaluate($t, $team, $mykad->digits, $input['category'] ?? null, null, $data['original_school_id']);
        $this->assertEligible($elig, $input['category'] ?? null);
        $category = PlayerCategory::from($elig['category']);
        $data = $this->applySchoolRules($category, $team, $data);
        $this->assertSpmRules($category, $data, $t->id, null, $certificate !== null, false);
        if (! $photo) {
            throw ValidationException::withMessages(['photo' => __('validation.custom.photo.required')]);
        }
        if ($elig['requires_guardian_consent'] && ! $guardian) {
            throw ValidationException::withMessages(['guardian_consent' => __('validation.custom.guardian.required', ['age' => (int) $t->setting('guardian_consent_age')])]);
        }
        [$home, $away] = $this->jerseys($team, $input, null);

        try {
            $player = DB::transaction(function () use ($team, $captain, $t, $data, $mykad, $category, $elig, $home, $away, $photo, $certificate, $guardian) {
                Team::lockForUpdate()->find($team->id); // serialise capacity / quota checks per team
                $this->recheckCapacity($team, $category, null);

                $p = new Player;
                $p->id = $p->newUniqueId();
                $mykadFp = $this->fp->mykad($mykad->digits);
                $spmFp = $data['spm'] ? $this->fp->spm($data['spm']) : null;
                $p->forceFill([
                    'tournament_id' => $t->id,
                    'team_id' => $team->id,
                    'code' => $this->ids->next(IdentifierService::PLAYER, $t->code_prefix),
                    'mykad_fp' => $mykadFp,
                    'active_identity_key' => $t->id.':'.$mykadFp,
                    'mykad_last4' => $mykad->last4(),
                    'birth_year' => $mykad->birthYear(),
                    'category' => $category,
                    'original_school_id' => $data['original_school_id'],
                    'original_school_name' => $data['original_school_name'],
                    'spm_fp' => $spmFp,
                    'spm_exam_year' => $data['spm_exam_year'],
                    'active_alumni_spm_key' => $category === PlayerCategory::ALUMNI && $spmFp ? $t->id.':'.$spmFp : null,
                    'status' => PlayerStatus::PENDING_SYNC,
                    'sync_status' => 'PENDING',
                    'century_ambiguous' => $mykad->centuryAmbiguous,
                    'eligibility_snapshot' => $this->snapshot($elig),
                ]);
                $this->applyJerseys($p, $team, $home, $away);

                $photoDoc = $this->documents->stage($photo, $t->id, 'PLAYER', $p->id, 'PHOTO', ['jpg', 'jpeg', 'png'], $captain->id, true);
                $p->photo_document_id = $photoDoc->id;
                $docs = [[$photoDoc, $photo]];
                if ($certificate) {
                    $certDoc = $this->documents->stage($certificate, $t->id, 'PLAYER', $p->id, 'SPM_CERT', ['pdf', 'jpg', 'jpeg', 'png'], $captain->id);
                    $p->certificate_document_id = $certDoc->id;
                    $docs[] = [$certDoc, $certificate];
                }
                if ($guardian) {
                    $gDoc = $this->documents->stage($guardian, $t->id, 'PLAYER', $p->id, 'GUARDIAN_CONSENT', ['pdf', 'jpg', 'jpeg', 'png'], $captain->id);
                    $p->guardian_document_id = $gDoc->id;
                    $docs[] = [$gDoc, $guardian];
                }
                $p->save();

                $this->enqueuePrivate($p, $team, $data, 1);
                foreach ($docs as [$doc, $file]) {
                    $this->outbox->enqueue(IntegrationOutbox::DOCUMENT_UPLOAD, 'PLAYER', $p->id, 'doc-upload:'.$doc->id,
                        ['document_id' => $doc->id, 'owner_code' => $p->code, 'original_filename' => $file->getClientOriginalName()]);
                }
                $this->recordConsent($p, $captain);
                $this->refreshSquadProgress($team);
                SquadAmendment::create(['team_id' => $team->id, 'player_id' => $p->id, 'action' => 'ADD', 'after' => $this->publicState($p), 'user_id' => $captain->id]);
                $this->audit->log('player.registered', 'player', $p->id, null, $this->publicState($p));

                return $p;
            });
        } catch (UniqueConstraintViolationException $e) {
            throw $this->mapUniqueViolation($e);
        }

        $this->outbox->processEntity('PLAYER', $player->id);

        return $player->fresh();
    }

    /** Captain amendment. MyKad may be left blank to keep the registered number. */
    public function update(Player $player, User $captain, array $input, ?UploadedFile $photo, ?UploadedFile $certificate, ?UploadedFile $guardian = null): Player
    {
        $team = $player->team;
        $this->assertCaptainCanModify($team);
        $t = $team->tournament;
        if ($player->status === PlayerStatus::APPROVED && ! $this->windows->isOpen($t, WindowType::AMENDMENT)) {
            throw new BusinessRuleException(__('errors.approved_player_amendment_window'));
        }
        if (! $player->status->isEditableByCaptain() && $player->status !== PlayerStatus::APPROVED) {
            throw new BusinessRuleException(__('errors.player_not_editable'));
        }

        $changingIdentity = trim((string) ($input['mykad'] ?? '')) !== '';
        $data = $this->validatePersonal($input, $changingIdentity);
        $current = app(PrivateDataStore::class)->get('PRIVATE_PLAYERS', $player->id);
        if (! $changingIdentity) {
            if (! $current || ! $current['mykad']) {
                throw new BusinessRuleException(__('errors.private_data_unavailable'));
            }
            $data['mykad'] = MyKad::parse($current['mykad'], $t->dateInZone())['value'];
        }
        $mykad = $data['mykad'];
        $elig = $this->eligibility->evaluate($t, $team, $mykad->digits, $input['category'] ?? null, $player->id, $data['original_school_id']);
        $this->assertEligible($elig, $input['category'] ?? null);
        $category = PlayerCategory::from($elig['category']);
        $data = $this->applySchoolRules($category, $team, $data);
        $hasCert = $certificate !== null || $player->certificate_document_id !== null;
        $this->assertSpmRules($category, $data, $t->id, $player->id, $hasCert, $data['spm'] === null && ! empty($current['spm_candidate_no']));
        if ($elig['requires_guardian_consent'] && ! $guardian && ! $player->guardian_document_id) {
            throw ValidationException::withMessages(['guardian_consent' => __('validation.custom.guardian.required', ['age' => (int) $t->setting('guardian_consent_age')])]);
        }
        [$home, $away] = $this->jerseys($team, $input, $player->id);

        try {
            DB::transaction(function () use ($player, $team, $captain, $t, $data, $mykad, $category, $elig, $home, $away, $photo, $certificate, $guardian) {
                Team::lockForUpdate()->find($team->id);
                $player = Player::lockForUpdate()->find($player->id);
                $this->recheckCapacity($team, $category, $player->id);
                $before = $this->publicState($player);

                $player->status->assertTransitionTo(PlayerStatus::PENDING_SYNC);
                $mykadFp = $this->fp->mykad($mykad->digits);
                $spmFp = $data['spm'] ? $this->fp->spm($data['spm']) : null;
                $player->forceFill([
                    'mykad_fp' => $mykadFp,
                    'active_identity_key' => $t->id.':'.$mykadFp,
                    'mykad_last4' => $mykad->last4(),
                    'birth_year' => $mykad->birthYear(),
                    'category' => $category,
                    'original_school_id' => $data['original_school_id'],
                    'original_school_name' => $data['original_school_name'],
                    'spm_fp' => $spmFp,
                    'spm_exam_year' => $data['spm_exam_year'],
                    'active_alumni_spm_key' => $category === PlayerCategory::ALUMNI && $spmFp ? $t->id.':'.$spmFp : null,
                    'status' => PlayerStatus::PENDING_SYNC,
                    'sync_status' => 'PENDING',
                    'century_ambiguous' => $mykad->centuryAmbiguous,
                    'eligibility_snapshot' => $this->snapshot($elig),
                    'approved_at' => null,
                    'approved_by' => null,
                ]);
                $this->applyJerseys($player, $team, $home, $away);

                $newDocs = [];
                if ($photo) {
                    $doc = $this->documents->stage($photo, $t->id, 'PLAYER', $player->id, 'PHOTO', ['jpg', 'jpeg', 'png'], $captain->id, true);
                    $this->supersede($player->photo_document_id);
                    $player->photo_document_id = $doc->id;
                    $newDocs[] = [$doc, $photo];
                }
                if ($certificate) {
                    $doc = $this->documents->stage($certificate, $t->id, 'PLAYER', $player->id, 'SPM_CERT', ['pdf', 'jpg', 'jpeg', 'png'], $captain->id);
                    $this->supersede($player->certificate_document_id);
                    $player->certificate_document_id = $doc->id;
                    $newDocs[] = [$doc, $certificate];
                }
                if ($guardian) {
                    $doc = $this->documents->stage($guardian, $t->id, 'PLAYER', $player->id, 'GUARDIAN_CONSENT', ['pdf', 'jpg', 'jpeg', 'png'], $captain->id);
                    $this->supersede($player->guardian_document_id);
                    $player->guardian_document_id = $doc->id;
                    $newDocs[] = [$doc, $guardian];
                }
                $player->save();

                $version = SquadAmendment::where('player_id', $player->id)->count() + 1;
                $this->enqueuePrivate($player, $team, $data, $version);
                foreach ($newDocs as [$doc, $file]) {
                    $this->outbox->enqueue(IntegrationOutbox::DOCUMENT_UPLOAD, 'PLAYER', $player->id, 'doc-upload:'.$doc->id,
                        ['document_id' => $doc->id, 'owner_code' => $player->code, 'original_filename' => $file->getClientOriginalName()]);
                }
                $after = $this->publicState($player);
                SquadAmendment::create(['team_id' => $team->id, 'player_id' => $player->id, 'action' => 'UPDATE', 'before' => $before, 'after' => $after, 'user_id' => $captain->id]);
                $this->refreshSquadProgress($team);
                $this->audit->log('player.updated', 'player', $player->id, $before, $after);
            });
        } catch (UniqueConstraintViolationException $e) {
            throw $this->mapUniqueViolation($e);
        }

        $this->outbox->processEntity('PLAYER', $player->id);

        return $player->fresh();
    }

    /** Remove (release) a player from the squad; history is preserved. */
    public function release(Player $player, User $actor, ?string $reason = null): void
    {
        $team = $player->team;
        if (! $actor->hasRole('ADMIN', 'SUPER_ADMIN')) {
            $this->assertCaptainCanModify($team);
        }
        DB::transaction(function () use ($player, $team, $actor, $reason) {
            $player = Player::lockForUpdate()->find($player->id);
            $player->status->assertTransitionTo(PlayerStatus::RELEASED);
            $before = $this->publicState($player);
            $player->forceFill([
                'status' => PlayerStatus::RELEASED,
                'active_identity_key' => null,
                'active_alumni_spm_key' => null,
                'active_home_key' => null,
                'active_away_key' => null,
            ])->save();
            app(\App\Services\Accreditation\CardService::class)->revokeForPlayer($player, 'Player released');
            SquadAmendment::create(['team_id' => $team->id, 'player_id' => $player->id, 'action' => 'REMOVE', 'before' => $before, 'user_id' => $actor->id]);
            $this->refreshSquadProgress($team);
            $this->audit->log('player.released', 'player', $player->id, $before, ['status' => 'RELEASED'], $reason);
        });
    }

    public function approve(Player $player, User $admin): void
    {
        DB::transaction(function () use ($player, $admin) {
            $player = Player::lockForUpdate()->find($player->id);
            $team = $player->team;
            $player->status->assertTransitionTo(PlayerStatus::APPROVED);
            if (! $team->isApprovedAndPaid()) {
                throw new BusinessRuleException(__('errors.team_not_approved'));
            }
            if ($player->sync_status !== 'SYNCED') {
                throw new BusinessRuleException(__('errors.player_not_synced'));
            }
            if (! $player->photo || $player->photo->sync_status !== 'SYNCED') {
                throw new BusinessRuleException(__('errors.photo_missing'));
            }
            if (! $player->certificate || $player->certificate->sync_status !== 'SYNCED') {
                throw new BusinessRuleException(__('errors.certificate_missing'));
            }
            if (($player->eligibility_snapshot['requires_guardian_consent'] ?? false) && (! $player->guardianDocument || $player->guardianDocument->sync_status !== 'SYNCED')) {
                throw new BusinessRuleException(__('errors.guardian_missing'));
            }
            // Full eligibility re-check at approval time (spec §12).
            $private = app(PrivateDataStore::class)->get('PRIVATE_PLAYERS', $player->id)
                ?? throw new BusinessRuleException(__('errors.private_data_unavailable'));
            $elig = $this->eligibility->evaluate($team->tournament, $team, $private['mykad'], $player->category->value, $player->id);
            if ($elig['status'] !== EligibilityService::BASIC_PASSED || $elig['category'] !== $player->category->value) {
                throw new BusinessRuleException(__('errors.eligibility_changed'));
            }
            $before = ['status' => $player->status->value];
            $player->forceFill(['status' => PlayerStatus::APPROVED, 'approved_at' => now(), 'approved_by' => $admin->id, 'correction_note' => null])->save();
            $player->photo->forceFill(['verification_status' => 'VERIFIED'])->save();
            $player->certificate?->forceFill(['verification_status' => 'VERIFIED'])->save();
            $player->guardianDocument?->forceFill(['verification_status' => 'VERIFIED'])->save();
            $this->audit->log('player.approved', 'player', $player->id, $before, ['status' => 'APPROVED', 'category' => $player->category->value]);
        });
        $this->notify->captain($player->team, 'player_approved', ['player' => $player->code]);
    }

    public function reject(Player $player, User $admin, string $reason): void
    {
        DB::transaction(function () use ($player, $reason) {
            $player = Player::lockForUpdate()->find($player->id);
            $player->status->assertTransitionTo(PlayerStatus::REJECTED);
            $before = ['status' => $player->status->value];
            $player->forceFill(['status' => PlayerStatus::REJECTED, 'rejection_reason' => $reason,
                'active_identity_key' => null, 'active_alumni_spm_key' => null, 'active_home_key' => null, 'active_away_key' => null])->save();
            $this->refreshSquadProgress($player->team);
            $this->audit->log('player.rejected', 'player', $player->id, $before, ['status' => 'REJECTED'], $reason);
        });
        $this->notify->captain($player->team, 'player_rejected', ['player' => $player->code, 'reason' => $reason]);
    }

    public function requestCorrection(Player $player, User $admin, string $note): void
    {
        DB::transaction(function () use ($player, $note) {
            $player = Player::lockForUpdate()->find($player->id);
            $player->status->assertTransitionTo(PlayerStatus::CORRECTION_REQUIRED);
            $before = ['status' => $player->status->value];
            $player->forceFill(['status' => PlayerStatus::CORRECTION_REQUIRED, 'correction_note' => $note])->save();
            $this->audit->log('player.correction_requested', 'player', $player->id, $before, ['status' => 'CORRECTION_REQUIRED'], $note);
        });
        $this->notify->captain($player->team, 'player_correction', ['player' => $player->code, 'note' => $note]);
    }

    /** Represented school changed: recompute categories and send players back to Admin review. */
    public function flagTeamForRevalidation(Team $team, string $reason): void
    {
        foreach ($team->activePlayers()->lockForUpdate()->get() as $p) {
            $alumni = $p->category === PlayerCategory::ALUMNI && $p->original_school_id === $team->school_id;
            if ($p->category === PlayerCategory::ALUMNI && ! $alumni) {
                // Represented school changed: the player's real school is kept as a typed name.
                $p->original_school_name = $p->original_school_name ?: $p->originalSchool?->name;
            }
            $p->category = $alumni ? PlayerCategory::ALUMNI : PlayerCategory::IMPORT;
            $p->active_alumni_spm_key = $alumni && $p->spm_fp ? $team->tournament_id.':'.$p->spm_fp : null;
            if (in_array($p->status, [PlayerStatus::APPROVED, PlayerStatus::SUBMITTED], true)) {
                $p->status = PlayerStatus::UNDER_REVIEW;
            }
            $p->correction_note = $reason;
            $p->save();
        }
    }

    public function refreshSquadProgress(Team $team): void
    {
        $squad = SquadSubmission::where('team_id', $team->id)->lockForUpdate()->first();
        if (! $squad || ! in_array($squad->status, [SquadStatus::NOT_STARTED, SquadStatus::IN_PROGRESS, SquadStatus::INCOMPLETE], true)) {
            return;
        }
        $count = $team->activePlayers()->count();
        $squad->status = $count >= $team->tournament->min_players ? SquadStatus::IN_PROGRESS : ($count === 0 ? SquadStatus::NOT_STARTED : SquadStatus::INCOMPLETE);
        $squad->save();
    }

    /** @return array{full_name:string, mykad:?MyKad, phone:array, email:string, spm:?string, spm_exam_year:?int, original_school_id:?string} */
    public function validatePersonal(array $input, bool $requireMykad): array
    {
        $errors = [];
        $name = NameNormalizer::normalize($input['full_name'] ?? '');
        if (! NameNormalizer::isValid($name)) {
            $errors['full_name'] = __('validation.custom.full_name.format');
        }
        $mykad = null;
        if ($requireMykad) {
            $ref = app(\App\Services\CurrentTournament::class)->require()->dateInZone();
            $parsed = MyKad::parse($input['mykad'] ?? '', $ref);
            $parsed['ok'] ? $mykad = $parsed['value'] : $errors['mykad'] = __('validation.mykad.'.$parsed['error']);
        }
        $phone = PhoneNormalizer::parse($input['phone'] ?? '');
        if (! $phone['ok']) {
            $errors['phone'] = __('validation.phone.'.$phone['error']);
        }
        $email = EmailNormalizer::normalize($input['email'] ?? '');
        if (! EmailNormalizer::isValidSyntax($email)) {
            $errors['email'] = __('validation.custom.email.format');
        } elseif (EmailNormalizer::domainStatus($email) === 'no_records') {
            $errors['email'] = __('validation.custom.email.domain');
        }
        $spm = SpmNormalizer::normalize($input['spm_candidate_no'] ?? '');
        if ($spm !== '' && ! SpmNormalizer::isValid($spm)) {
            $errors['spm_candidate_no'] = __('validation.custom.spm.format');
        }
        $year = trim((string) ($input['spm_exam_year'] ?? ''));
        if ($year !== '' && (! ctype_digit($year) || (int) $year < 2000 || (int) $year > (int) date('Y'))) {
            $errors['spm_exam_year'] = __('validation.custom.spm_year.format');
        }
        $school = $input['original_school_id'] ?? null;
        if ($school !== null && $school !== '' && ! \App\Models\School::where('id', $school)->where('is_active', true)->exists()) {
            $errors['original_school_id'] = __('validation.custom.school.invalid');
        }
        $schoolName = mb_strtoupper(trim((string) preg_replace('/\s+/u', ' ', (string) ($input['original_school_name'] ?? ''))), 'UTF-8');
        if ($schoolName !== '' && (mb_strlen($schoolName) < 3 || mb_strlen($schoolName) > 150 || ! preg_match("/^[\p{L}\p{N} .,'()&\/@-]+$/u", $schoolName))) {
            $errors['original_school_name'] = __('validation.custom.school_name.format');
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return [
            'full_name' => $name,
            'mykad' => $mykad,
            'phone' => $phone,
            'email' => $email,
            'spm' => $spm === '' ? null : $spm,
            'spm_exam_year' => $year === '' ? null : (int) $year,
            'original_school_id' => $school ?: null,
            'original_school_name' => $schoolName === '' ? null : $schoolName,
        ];
    }

    private function assertEligible(array $elig, ?string $requestedCategory): void
    {
        if ($elig['status'] === EligibilityService::BASIC_PASSED && $elig['category'] === null) {
            throw ValidationException::withMessages(['category' => __('validation.custom.category.required')]);
        }
        if ($elig['status'] !== EligibilityService::BASIC_PASSED || $elig['category'] === null) {
            throw ValidationException::withMessages(['mykad' => $elig['messages'][0] ?? __('eligibility.not_eligible')]);
        }
        if ($requestedCategory !== null && $requestedCategory !== '' && $requestedCategory !== $elig['category']) {
            throw ValidationException::withMessages(['category' => __('eligibility.category_mismatch', ['category' => __('status.'.$elig['category'])])]);
        }
    }

    /**
     * ALUMNI come from the represented school by definition; IMPORT players type their original school.
     *
     * @param  array<string,mixed>  $data
     * @return array<string,mixed>
     */
    private function applySchoolRules(PlayerCategory $category, Team $team, array $data): array
    {
        if ($category === PlayerCategory::ALUMNI) {
            $data['original_school_id'] = $team->school_id;
            $data['original_school_name'] = null;

            return $data;
        }
        if ($data['original_school_name'] === null && $data['original_school_id'] !== null) {
            $data['original_school_name'] = \App\Models\School::whereKey($data['original_school_id'])->value('name');
        }
        if ($data['original_school_name'] === null) {
            throw ValidationException::withMessages(['original_school_name' => __('validation.custom.school_name.required')]);
        }
        $data['original_school_id'] = null;

        return $data;
    }

    private function assertSpmRules(PlayerCategory $category, array $data, string $tournamentId, ?string $excludeId, bool $hasCertificate, bool $keepsExistingSpm): void
    {
        // Organiser decision 2026-12-09: ALUMNI and IMPORT give the same information (SPM no., exam year, certificate).
        $errors = [];
        if ($data['spm'] === null && ! $keepsExistingSpm) {
            $errors['spm_candidate_no'] = __('validation.custom.spm.required');
        }
        if ($data['spm_exam_year'] === null) {
            $errors['spm_exam_year'] = __('validation.custom.spm_year.required');
        }
        if (! $hasCertificate) {
            $errors['certificate'] = __('validation.custom.certificate.required');
        }
        if ($category === PlayerCategory::ALUMNI && $data['original_school_id'] === null) {
            $errors['original_school_id'] = __('validation.custom.school.required');
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
        if ($data['spm'] !== null) {
            $fp = $this->fp->spm($data['spm']);
            $q = Player::where('tournament_id', $tournamentId)->where('spm_fp', $fp)->whereIn('status', PlayerStatus::activeValues())
                ->when($excludeId, fn ($q) => $q->where('id', '!=', $excludeId));
            $alumniClash = $category === PlayerCategory::ALUMNI && (clone $q)->where('category', PlayerCategory::ALUMNI->value)->exists();
            // Same number + same school + same exam year is the same candidate, whatever the category.
            $sameCohortClash = $data['spm_exam_year'] !== null
                && (clone $q)->where('spm_exam_year', $data['spm_exam_year'])->exists();
            if ($alumniClash || $sameCohortClash) {
                throw ValidationException::withMessages(['spm_candidate_no' => __('validation.custom.spm.duplicate')]);
            }
        }
    }

    /** @return array{0:int,1:?int} */
    private function jerseys(Team $team, array $input, ?string $excludeId): array
    {
        $home = JerseyNumber::parse($input['home_jersey'] ?? null);
        $away = JerseyNumber::parse($input['away_jersey'] ?? null);
        $errors = [];
        if ($home === null || $home === false) {
            $errors['home_jersey'] = __('validation.custom.jersey.format');
        }
        if ($away === false) {
            $errors['away_jersey'] = __('validation.custom.jersey.format');
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
        $active = Player::where('team_id', $team->id)->whereIn('status', PlayerStatus::activeValues())
            ->when($excludeId, fn ($q) => $q->where('id', '!=', $excludeId));
        if ((clone $active)->where('home_jersey', $home)->exists()) {
            $errors['home_jersey'] = __('validation.custom.jersey.home_taken', ['number' => $home]);
        }
        $effectiveAway = $away ?? $home;
        if ((clone $active)->where('away_effective', $effectiveAway)->exists()) {
            $errors['away_jersey'] = $away === null
                ? __('validation.custom.jersey.away_fallback_taken', ['number' => $effectiveAway])
                : __('validation.custom.jersey.away_taken', ['number' => $effectiveAway]);
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return [$home, $away];
    }

    private function applyJerseys(Player $p, Team $team, int $home, ?int $away): void
    {
        $effective = $away ?? $home;
        $p->forceFill([
            'home_jersey' => $home,
            'away_jersey' => $away,
            'away_effective' => $effective,
            'active_home_key' => $team->id.':H:'.$home,
            'active_away_key' => $team->id.':A:'.$effective,
        ]);
    }

    private function recheckCapacity(Team $team, PlayerCategory $category, ?string $excludeId): void
    {
        $t = $team->tournament;
        $q = Player::where('team_id', $team->id)->whereIn('status', PlayerStatus::activeValues())
            ->when($excludeId, fn ($q) => $q->where('id', '!=', $excludeId));
        if ((clone $q)->count() >= $t->max_players) {
            throw new BusinessRuleException(__('eligibility.squad_full', ['max' => $t->max_players]));
        }
        if ($category === PlayerCategory::IMPORT && (clone $q)->where('category', PlayerCategory::IMPORT->value)->count() >= $t->max_imports) {
            throw new BusinessRuleException(__('eligibility.import_full', ['max' => $t->max_imports]));
        }
    }

    private function enqueuePrivate(Player $p, Team $team, array $data, int $version): void
    {
        $this->outbox->enqueue(IntegrationOutbox::VAULT_UPSERT, 'PLAYER', $p->id, "player-vault:{$p->id}:v{$version}", [
            'record_id' => $p->id,
            'fields' => [
                'player_code' => $p->code,
                'team_code' => $team->code,
                'full_name' => $data['full_name'],
                'mykad' => $data['mykad']->digits,
                'date_of_birth' => $data['mykad']->birthDate->format('Y-m-d'),
                'phone' => $data['phone']['canonical'],
                'email' => $data['email'],
                'spm_candidate_no' => $data['spm'] ?? app(PrivateDataStore::class)->get('PRIVATE_PLAYERS', $p->id)['spm_candidate_no'] ?? null,
                'spm_exam_year' => $data['spm_exam_year'],
                'original_school' => $p->originalSchool?->name,
            ],
        ], 'PRIVATE_PLAYERS');
    }

    private function recordConsent(Player $p, User $captain): void
    {
        $c = new ConsentReference;
        $c->forceFill(['tournament_id' => $p->tournament_id, 'subject_type' => 'PLAYER', 'subject_id' => $p->id,
            'consent_type' => 'PDPA_REGISTRATION', 'policy_version' => self::POLICY_VERSION, 'recorded_by' => $captain->id])->save();
        $this->outbox->enqueue(IntegrationOutbox::VAULT_UPSERT, 'PLAYER', $p->id, 'consent-vault:'.$c->id, [
            'record_id' => $c->id,
            'fields' => ['subject_code' => $p->code, 'consent_type' => 'PDPA_REGISTRATION', 'policy_version' => self::POLICY_VERSION,
                'consented_by' => $captain->code.' (captain declaration)', 'ip_address' => request()?->ip(), 'consented_at' => now()->toIso8601String()],
        ], 'CONSENT_RECORDS');
    }

    private function supersede(?string $docId): void
    {
        if ($docId) {
            \App\Models\PrivateDocument::where('id', $docId)->update(['verification_status' => 'SUPERSEDED']);
        }
    }

    private function snapshot(array $elig): array
    {
        return array_intersect_key($elig, array_flip(['status', 'birth_year', 'age', 'category', 'century_ambiguous', 'requires_guardian_consent']))
            + ['checked_at' => now()->toIso8601String()];
    }

    /** Non-sensitive state for audit and amendment history. */
    public function publicState(Player $p): array
    {
        return [
            'code' => $p->code, 'status' => $p->status?->value, 'category' => $p->category?->value,
            'birth_year' => $p->birth_year, 'home' => $p->home_jersey, 'away' => $p->away_jersey,
        ];
    }

    private function mapUniqueViolation(UniqueConstraintViolationException $e): ValidationException
    {
        $m = $e->getMessage();

        return ValidationException::withMessages(match (true) {
            str_contains($m, 'active_identity_key') => ['mykad' => __('eligibility.duplicate')],
            str_contains($m, 'active_alumni_spm_key') => ['spm_candidate_no' => __('validation.custom.spm.duplicate')],
            str_contains($m, 'active_home_key') => ['home_jersey' => __('validation.custom.jersey.home_taken_generic')],
            str_contains($m, 'active_away_key') => ['away_jersey' => __('validation.custom.jersey.away_taken_generic')],
            default => ['general' => __('errors.concurrent_update')],
        });
    }
}
