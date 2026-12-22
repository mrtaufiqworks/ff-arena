<?php

namespace Tests\Feature;

use App\Enums\SquadStatus;
use App\Exceptions\BusinessRuleException;
use App\Services\Registration\PlayerRegistrationService;
use App\Services\Registration\SquadService;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class SquadWorkflowTest extends TestCase
{
    #[Test] public function t009_prevents_final_submission_with_five_players(): void
    {
        $team = $this->makeApprovedTeam();
        for ($i = 1; $i <= 5; $i++) {
            $this->registerPlayer($team, $this->mykad('0501'.str_pad((string) $i, 2, '0', STR_PAD_LEFT), $i), ['home_jersey' => (string) $i]);
        }
        $this->assertSame(SquadStatus::INCOMPLETE, $team->squad->fresh()->status);
        $this->expectException(BusinessRuleException::class);
        app(SquadService::class)->submitFinal($team->fresh(), $team->captain, true);
    }

    #[Test] public function t010_accepts_final_submission_with_six_eligible_players_then_approve_and_lock(): void
    {
        $team = $this->makeApprovedTeam();
        $players = [];
        for ($i = 1; $i <= 6; $i++) {
            $players[] = $this->registerPlayer($team, $this->mykad('0501'.str_pad((string) $i, 2, '0', STR_PAD_LEFT), $i), ['home_jersey' => (string) $i]);
        }
        $squad = app(SquadService::class)->submitFinal($team->fresh(), $team->captain, true);
        $this->assertSame(SquadStatus::SUBMITTED, $squad->status);

        $admin = $this->makeAdmin();
        try {
            app(SquadService::class)->approve($team->fresh(), $admin);
            $this->fail('approved squad with unapproved players');
        } catch (BusinessRuleException) {
        }
        foreach ($players as $p) {
            app(PlayerRegistrationService::class)->approve($p->fresh(), $admin);
        }
        $this->actingAs($admin);
        app(SquadService::class)->approve($team->fresh(), $admin);
        app(SquadService::class)->lock($team->fresh(), $admin);
        $this->assertSame(SquadStatus::LOCKED, $team->squad->fresh()->status);
    }

    #[Test] public function final_submission_requires_regulations_and_open_window(): void
    {
        $team = $this->makeApprovedTeam();
        try {
            app(SquadService::class)->submitFinal($team, $team->captain, false);
            $this->fail();
        } catch (BusinessRuleException $e) {
            $this->assertSame('accept_regulations', $e->field);
        }
        $this->openWindows('PLAYER');
        $this->expectException(BusinessRuleException::class);
        app(SquadService::class)->submitFinal($team->fresh(), $team->captain, true);
    }
}
