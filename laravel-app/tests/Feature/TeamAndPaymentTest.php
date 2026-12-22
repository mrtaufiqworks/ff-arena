<?php

namespace Tests\Feature;

use App\Enums\PaymentStatus;
use App\Enums\Role;
use App\Enums\TeamStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\PaymentReceipt;
use App\Models\Team;
use App\Services\Registration\PaymentService;
use App\Services\Registration\TeamRegistrationService;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class TeamAndPaymentTest extends TestCase
{
    private function draftTeam(string $name = 'Harimau Muda FC'): Team
    {
        $captain = $this->makeUser(Role::CAPTAIN);

        return app(TeamRegistrationService::class)->create($this->tournament, $captain, $name, $this->schoolA->id, $this->logo());
    }

    #[Test] public function team_name_is_uppercased_and_unique_after_normalisation(): void
    {
        $team = $this->draftTeam('  harimau   muda f.c. ');
        $this->assertSame('HARIMAU MUDA F.C.', $team->name);
        $this->expectException(BusinessRuleException::class);
        app(TeamRegistrationService::class)->create($this->tournament, $this->makeUser(Role::CAPTAIN), 'Harimau Muda FC', $this->schoolB->id, $this->logo());
    }

    #[Test] public function a_captain_manages_only_one_team(): void
    {
        $team = $this->draftTeam();
        $this->expectException(BusinessRuleException::class);
        app(TeamRegistrationService::class)->create($this->tournament, $team->captain, 'Second Team', $this->schoolB->id, $this->logo());
    }

    #[Test] public function team_registration_closed_outside_window(): void
    {
        $this->openWindows('PLAYER');
        $this->expectException(BusinessRuleException::class);
        $this->draftTeam();
    }

    #[Test] public function submission_requires_a_receipt(): void
    {
        $team = $this->draftTeam();
        $this->expectException(BusinessRuleException::class);
        app(TeamRegistrationService::class)->submit($team);
    }

    #[Test] public function t036_t037_t038_multiple_receipts_and_exact_totals(): void
    {
        $team = $this->draftTeam();
        $pay = app(PaymentService::class);
        $r1 = $pay->upload($team, $team->captain, $this->pdf('r1.pdf'), '100', 'TXN-1', 'ALI');
        $r2 = $pay->upload($team, $team->captain, $this->pdf('r2.pdf'), '150', 'TXN-2', 'ALI');
        $r3 = $pay->upload($team, $team->captain, $this->photo('r3.jpg'), '50', 'TXN-3', 'ALI');
        $team = app(TeamRegistrationService::class)->submit($team);
        $this->assertSame(TeamStatus::SUBMITTED, $team->status);
        $this->assertSame(PaymentStatus::PENDING_VERIFICATION, $team->fresh()->payment_status);

        $admin = $this->makeAdmin();
        $pay->verify($r1->fresh(), $admin, '100');
        $pay->verify($r2->fresh(), $admin, '150');
        $this->assertSame(PaymentStatus::PARTIALLY_PAID, $team->fresh()->payment_status);
        $this->assertSame(25000, $team->fresh()->verified_amount_cents);

        try {
            app(TeamRegistrationService::class)->approve($team->fresh(), $admin);
            $this->fail('approved with insufficient payment');
        } catch (BusinessRuleException) {
        }

        $pay->verify($r3->fresh(), $admin, '50.00');
        $this->assertSame(PaymentStatus::VERIFIED, $team->fresh()->payment_status);
        $this->assertSame(30000, $team->fresh()->verified_amount_cents);
        app(TeamRegistrationService::class)->approve($team->fresh(), $admin);
        $this->assertSame(TeamStatus::APPROVED, $team->fresh()->status);
    }

    #[Test] public function overpayment_is_flagged(): void
    {
        $team = $this->draftTeam();
        $pay = app(PaymentService::class);
        $r = $pay->upload($team, $team->captain, $this->pdf(), '350', null, null);
        app(TeamRegistrationService::class)->submit($team);
        $pay->verify($r->fresh(), $this->makeAdmin(), '350');
        $this->assertSame(PaymentStatus::OVERPAID, $team->fresh()->payment_status);
    }

    #[Test] public function t039_duplicate_receipt_files_and_references_are_blocked(): void
    {
        $a = $this->draftTeam('Team A');
        $b = app(TeamRegistrationService::class)->create($this->tournament, $this->makeUser(Role::CAPTAIN), 'Team B', $this->schoolB->id, $this->logo());
        $pay = app(PaymentService::class);
        $file = $this->pdf('same.pdf');
        $copy = tempnam(sys_get_temp_dir(), 'ff').'.pdf';
        copy($file->getRealPath(), $copy);
        $pay->upload($a, $a->captain, $file, '300', 'REF-777', null);
        try {
            $pay->upload($b, $b->captain, new \Illuminate\Http\UploadedFile($copy, 'same.pdf', 'application/pdf', null, true), '300', null, null);
            $this->fail('duplicate file accepted');
        } catch (BusinessRuleException $e) {
            $this->assertSame(__('errors.receipt_duplicate_file'), $e->getMessage());
        }

        // Same transaction reference: flagged, and cannot be verified twice.
        $rA = PaymentReceipt::where('team_id', $a->id)->first();
        $rB = $pay->upload($b, $b->captain, $this->pdf('other.pdf'), '300', 'ref-777', null);
        $this->assertTrue($rB->duplicate_ref_flag);
        app(TeamRegistrationService::class)->submit($a);
        app(TeamRegistrationService::class)->submit($b);
        $admin = $this->makeAdmin();
        $pay->verify($rA->fresh(), $admin, '300');
        $this->expectException(BusinessRuleException::class);
        $pay->verify($rB->fresh(), $admin, '300');
    }

    #[Test] public function verified_receipts_cannot_be_removed_by_captain(): void
    {
        $team = $this->draftTeam();
        $pay = app(PaymentService::class);
        $r = $pay->upload($team, $team->captain, $this->pdf(), '300', null, null);
        app(TeamRegistrationService::class)->submit($team);
        $pay->verify($r->fresh(), $this->makeAdmin(), '300');
        $this->expectException(BusinessRuleException::class);
        $pay->removeDraft($r->fresh());
    }

    #[Test] public function capacity_moves_new_teams_to_waitlist(): void
    {
        $this->tournament->forceFill(['max_teams' => 2])->save();
        $this->makeApprovedTeam(name: 'ONE');
        $this->makeApprovedTeam(school: $this->schoolB, name: 'TWO');
        $s3 = \App\Models\School::create(['name' => 'S3', 'name_normalized' => 'S3', 'category' => 'SMK', 'is_active' => true]);
        $team = app(TeamRegistrationService::class)->create($this->tournament->fresh(), $this->makeUser(Role::CAPTAIN), 'THREE', $s3->id, $this->logo());
        app(PaymentService::class)->upload($team, $team->captain, $this->pdf(), '300', null, null);
        $team = app(TeamRegistrationService::class)->submit($team->fresh());
        $this->assertSame(TeamStatus::WAITLISTED, $team->status);
        $this->assertSame(1, $team->waitlist_position);
    }

    #[Test] public function full_http_team_registration_flow(): void
    {
        $captain = $this->makeUser(Role::CAPTAIN);
        $this->actingAsUser($captain)->post(route('captain.team.store'), ['name' => 'web fc', 'school_id' => $this->schoolA->id, 'logo' => $this->logo()])
            ->assertRedirect(route('captain.team.show'));
        $this->actingAsUser($captain)->post(route('captain.receipts.store'), ['receipts' => [$this->pdf()], 'declared_amount' => '300'])->assertSessionHasNoErrors();
        $this->actingAsUser($captain)->post(route('captain.team.submit'))->assertSessionHasNoErrors();
        $team = Team::where('captain_user_id', $captain->id)->first();
        $this->assertSame(TeamStatus::SUBMITTED, $team->status);
        $this->assertFileExists(public_path('uploads/'.$team->logo_path));
        @unlink(public_path('uploads/'.$team->logo_path));
    }
}
