<?php

namespace Tests\Feature;

use App\Enums\PlayerCategory;
use App\Enums\PlayerStatus;
use App\Enums\Role;
use App\Enums\SquadStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\Player;
use App\Services\Registration\EligibilityService;
use App\Services\Registration\PlayerRegistrationService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PlayerRegistrationTest extends TestCase
{
    private function expectField(callable $fn, string $field): void
    {
        try {
            $fn();
            $this->fail("Expected a validation error on [{$field}]");
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($field, $e->errors(), json_encode($e->errors()));
        }
    }

    #[Test] public function t001_registers_a_valid_2005_alumni_player(): void
    {
        $team = $this->makeApprovedTeam();
        $p = $this->registerPlayer($team, $this->mykad('050315', 1));
        $this->assertSame(PlayerCategory::ALUMNI, $p->category);
        $this->assertSame(2005, $p->birth_year);
        // Private data reached the vault, encrypted; player left PENDING_SYNC.
        $this->assertSame(PlayerStatus::SUBMITTED, $p->status);
        $this->assertSame('SYNCED', $p->sync_status);
        $row = $this->sheets()->rows['PRIVATE_PLAYERS'][$p->id];
        $this->assertStringNotContainsString('050315', implode('|', $row));
        $this->assertSame('050315141234'[0], '0');
        // No raw MyKad, name or contact in MySQL.
        $dump = json_encode(DB::table('players')->where('id', $p->id)->first());
        $this->assertStringNotContainsString('050315140001', $dump);
        $this->assertStringNotContainsString('TEST PLAYER', $dump);
    }

    #[Test] public function t002_rejects_a_2004_born_player(): void
    {
        $team = $this->makeApprovedTeam();
        $this->expectField(fn () => $this->registerPlayer($team, $this->mykad('041231', 2)), 'mykad');
    }

    #[Test] public function t003_rejects_2006_born_player_requesting_alumni(): void
    {
        $team = $this->makeApprovedTeam();
        $this->expectField(fn () => $this->registerPlayer($team, $this->mykad('060101', 3), ['category' => 'ALUMNI']), 'category');
    }

    #[Test] public function t004_accepts_2006_born_player_as_import_even_from_represented_school(): void
    {
        $team = $this->makeApprovedTeam();
        $p = $this->registerPlayer($team, $this->mykad('060101', 4), [], false);
        $this->assertSame(PlayerCategory::IMPORT, $p->category);
    }

    #[Test] public function classification_examples_from_the_brief(): void
    {
        $team = $this->makeApprovedTeam();
        $svc = app(EligibilityService::class);
        $t = $this->tournament->fresh(['settings']);
        $this->assertSame('ALUMNI', $svc->evaluate($t, $team, '050101140001', $this->schoolA->id)['category']);
        $this->assertSame('IMPORT', $svc->evaluate($t, $team, '050101140002', $this->schoolB->id)['category']);
        $this->assertSame('IMPORT', $svc->evaluate($t, $team, '060101140003', $this->schoolA->id)['category']);
        $this->assertSame('IMPORT', $svc->evaluate($t, $team, '070101140004', $this->schoolB->id)['category']);
        $this->assertSame(EligibilityService::NOT_ELIGIBLE, $svc->evaluate($t, $team, '040101140005', $this->schoolA->id)['status']);
    }

    #[Test] public function t005_t006_accepts_three_imports_and_rejects_the_fourth(): void
    {
        $team = $this->makeApprovedTeam();
        foreach ([11, 12, 13] as $i) {
            $this->registerPlayer($team, $this->mykad('060101', $i), ['original_school_id' => $this->schoolB->id], false);
        }
        $this->assertSame(3, $team->players()->where('category', 'IMPORT')->count());
        $this->expectField(fn () => $this->registerPlayer($team, $this->mykad('060101', 14), [], false), 'mykad');
    }

    #[Test] public function t007_t008_accepts_ten_and_rejects_the_eleventh(): void
    {
        $team = $this->makeApprovedTeam();
        for ($i = 1; $i <= 10; $i++) {
            $this->registerPlayer($team, $this->mykad('05'.str_pad((string) $i, 2, '0', STR_PAD_LEFT).'15', 20 + $i), ['home_jersey' => (string) $i]);
        }
        $this->assertSame(10, $team->activePlayers()->count());
        $this->expectField(fn () => $this->registerPlayer($team, $this->mykad('051115', 99), ['home_jersey' => '50']), 'mykad');
    }

    #[Test] public function t011_rejects_duplicate_mykad_in_same_team(): void
    {
        $team = $this->makeApprovedTeam();
        $this->registerPlayer($team, $this->mykad('050315', 31));
        $this->expectField(fn () => $this->registerPlayer($team, $this->mykad('050315', 31), ['home_jersey' => '40']), 'mykad');
    }

    #[Test] public function t012_rejects_duplicate_mykad_across_teams_without_revealing_the_team(): void
    {
        $a = $this->makeApprovedTeam(name: 'ALPHA FC');
        $b = $this->makeApprovedTeam(school: $this->schoolB, name: 'BRAVO FC');
        $this->registerPlayer($a, $this->mykad('050315', 32));
        try {
            $this->registerPlayer($b, $this->mykad('050315', 32), ['original_school_id' => $this->schoolB->id]);
            $this->fail('duplicate accepted');
        } catch (ValidationException $e) {
            $msg = implode(' ', $e->errors()['mykad']);
            $this->assertStringNotContainsString('ALPHA', $msg);
        }
    }

    #[Test] public function t013_database_rejects_simultaneous_duplicate_registration(): void
    {
        // Simulates the losing side of a race: application checks passed, the DB unique key is the final guard.
        $team = $this->makeApprovedTeam();
        $p = $this->registerPlayer($team, $this->mykad('050315', 33));
        $this->expectException(UniqueConstraintViolationException::class);
        $clone = $p->replicate(['code']);
        $clone->forceFill(['code' => 'FF27-P-9999', 'active_home_key' => null, 'active_away_key' => null, 'active_alumni_spm_key' => null])->save();
    }

    #[Test] public function t021_rejects_duplicate_alumni_spm_numbers(): void
    {
        $team = $this->makeApprovedTeam();
        $this->registerPlayer($team, $this->mykad('050315', 41), ['spm_candidate_no' => 'WA001A001']);
        $this->expectField(fn () => $this->registerPlayer($team, $this->mykad('050316', 42), ['spm_candidate_no' => 'wa001a-001', 'home_jersey' => '60']), 'spm_candidate_no');
    }

    #[Test] public function t022_accepts_candidate_number_reuse_across_exam_years(): void
    {
        $team = $this->makeApprovedTeam();
        $this->registerPlayer($team, $this->mykad('050315', 43), ['spm_candidate_no' => 'WA001A002', 'spm_exam_year' => '2022']);
        $p = $this->registerPlayer($team, $this->mykad('070315', 44), ['spm_candidate_no' => 'WA001A002', 'spm_exam_year' => '2024', 'home_jersey' => '61'], false);
        $this->assertSame(PlayerCategory::IMPORT, $p->category);
    }

    #[Test] public function t023_requires_spm_certificate_for_alumni(): void
    {
        $team = $this->makeApprovedTeam();
        $this->expectField(fn () => $this->registerPlayer($team, $this->mykad('050315', 45), [], false), 'certificate');
    }

    #[Test] public function t024_spm_documents_optional_for_imports(): void
    {
        $team = $this->makeApprovedTeam();
        $p = $this->registerPlayer($team, $this->mykad('060315', 46), ['spm_candidate_no' => '', 'spm_exam_year' => ''], false);
        $this->assertNull($p->certificate_document_id);
    }

    #[Test] public function t025_requires_passport_photo(): void
    {
        $team = $this->makeApprovedTeam();
        $svc = app(PlayerRegistrationService::class);
        $this->expectField(fn () => $svc->register($team, $team->captain, $this->playerInput($this->mykad('050315', 47)), null, $this->pdf()), 'photo');
    }

    #[Test] public function t026_t027_accepts_0_and_99(): void
    {
        $team = $this->makeApprovedTeam();
        $this->assertSame(0, $this->registerPlayer($team, $this->mykad('050315', 51), ['home_jersey' => '0'])->home_jersey);
        $this->assertSame(99, $this->registerPlayer($team, $this->mykad('050316', 52), ['home_jersey' => '99'])->home_jersey);
    }

    #[Test] public function t028_to_t030_rejects_invalid_jerseys(): void
    {
        $team = $this->makeApprovedTeam();
        foreach (['100', '-1', '7.5'] as $i => $bad) {
            $this->expectField(fn () => $this->registerPlayer($team, $this->mykad('050315', 53 + $i), ['home_jersey' => $bad]), 'home_jersey');
        }
    }

    #[Test] public function t031_rejects_duplicate_home_numbers_treating_01_as_1(): void
    {
        $team = $this->makeApprovedTeam();
        $this->registerPlayer($team, $this->mykad('050315', 61), ['home_jersey' => '1', 'away_jersey' => '30']);
        $this->expectField(fn () => $this->registerPlayer($team, $this->mykad('050316', 62), ['home_jersey' => '01', 'away_jersey' => '31']), 'home_jersey');
    }

    #[Test] public function t032_rejects_duplicate_effective_away_numbers(): void
    {
        $team = $this->makeApprovedTeam();
        $this->registerPlayer($team, $this->mykad('050315', 63), ['home_jersey' => '5', 'away_jersey' => '21']);
        $this->expectField(fn () => $this->registerPlayer($team, $this->mykad('050316', 64), ['home_jersey' => '6', 'away_jersey' => '21']), 'away_jersey');
    }

    #[Test] public function t033_accepts_swapped_home_and_away_numbers(): void
    {
        $team = $this->makeApprovedTeam();
        $this->registerPlayer($team, $this->mykad('050315', 65), ['home_jersey' => '7', 'away_jersey' => '21']);
        $b = $this->registerPlayer($team, $this->mykad('050316', 66), ['home_jersey' => '21', 'away_jersey' => '7']);
        $this->assertSame(7, $b->away_effective);
    }

    #[Test] public function t034_t035_away_falls_back_to_home_and_conflicts_are_detected(): void
    {
        $team = $this->makeApprovedTeam();
        $c = $this->registerPlayer($team, $this->mykad('050315', 67), ['home_jersey' => '10', 'away_jersey' => '']);
        $this->assertNull($c->away_jersey);
        $this->assertSame(10, $c->away_effective);
        $this->expectField(fn () => $this->registerPlayer($team, $this->mykad('050316', 68), ['home_jersey' => '11', 'away_jersey' => '10']), 'away_jersey');
        $this->registerPlayer($team, $this->mykad('050317', 69), ['home_jersey' => '12', 'away_jersey' => '20']);
        $this->expectField(fn () => $this->registerPlayer($team, $this->mykad('050318', 70), ['home_jersey' => '20', 'away_jersey' => '']), 'away_jersey');
    }

    #[Test] public function t040_blocks_player_registration_before_team_approval(): void
    {
        $team = $this->makeApprovedTeam();
        $team->forceFill(['status' => 'SUBMITTED'])->save();
        $this->expectException(BusinessRuleException::class);
        $this->registerPlayer($team->fresh(), $this->mykad('050315', 71));
    }

    #[Test] public function t041_blocks_registration_outside_window(): void
    {
        $team = $this->makeApprovedTeam();
        $this->openWindows('TEAM');
        $this->expectException(BusinessRuleException::class);
        $this->registerPlayer($team->fresh(), $this->mykad('050315', 72));
    }

    #[Test] public function t042_prevents_editing_after_squad_lock(): void
    {
        $team = $this->makeApprovedTeam();
        $p = $this->registerPlayer($team, $this->mykad('050315', 73));
        $team->squad->forceFill(['status' => SquadStatus::LOCKED])->save();
        $this->expectException(BusinessRuleException::class);
        app(PlayerRegistrationService::class)->update($p, $team->captain, $this->playerInput(''), null, null);
    }

    #[Test] public function released_player_frees_identity_and_jersey(): void
    {
        $team = $this->makeApprovedTeam();
        $p = $this->registerPlayer($team, $this->mykad('050315', 74), ['home_jersey' => '9']);
        app(PlayerRegistrationService::class)->release($p, $team->captain);
        $this->assertSame(PlayerStatus::RELEASED, $p->fresh()->status);
        $again = $this->registerPlayer($team, $this->mykad('050315', 74), ['home_jersey' => '9', 'spm_candidate_no' => 'ZZ000001']);
        $this->assertSame(PlayerStatus::SUBMITTED, $again->status);
        $this->assertSame(2, Player::where('team_id', $team->id)->count()); // history preserved
    }

    #[Test] public function eligibility_endpoint_requires_auth_and_returns_minimum_information(): void
    {
        $this->postJson(route('captain.players.eligibility'), ['mykad' => '050315140001'])->assertUnauthorized();
        $team = $this->makeApprovedTeam();
        $res = $this->actingAsUser($team->captain)->postJson(route('captain.players.eligibility'), ['mykad' => '050315-14-0001', 'original_school_id' => $this->schoolA->id]);
        $res->assertOk()->assertJson(['status' => 'BASIC_PASSED', 'category' => 'ALUMNI', 'birth_year' => 2005]);
        $this->assertArrayNotHasKey('mykad', $res->json());
    }

    #[Test] public function captain_can_register_a_player_through_http(): void
    {
        $team = $this->makeApprovedTeam();
        $this->actingAsUser($team->captain)->post(route('captain.players.store'), $this->playerInput('050315-14-0080') + [
            'photo' => $this->photo(), 'certificate' => $this->pdf(),
        ])->assertRedirect(route('captain.players.index'));
        $this->assertSame(1, $team->activePlayers()->count());
        $this->actingAsUser($team->captain)->get(route('captain.players.index'))->assertOk()->assertSee('******-**-0080')->assertDontSee('050315-14-0080');
    }
}
