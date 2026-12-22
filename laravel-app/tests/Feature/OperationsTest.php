<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\Backup;
use App\Models\IntegrationJob;
use App\Models\Player;
use App\Models\PrivateDocument;
use App\Models\Refund;
use App\Models\School;
use App\Models\Team;
use App\Services\Privacy\BackupService;
use App\Services\Privacy\RetentionService;
use App\Services\Registration\EligibilityService;
use App\Services\Registration\PaymentService;
use App\Services\Reports\ReportService;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class OperationsTest extends TestCase
{
    #[Test] public function organiser_decisions_are_the_defaults(): void
    {
        $t = $this->tournament->fresh();
        $this->assertSame(32, $t->max_teams);
        $this->assertSame(2005, $t->earliest_import_birth_year);
        $this->assertNull($t->setting('min_import_age'));
        $this->assertTrue($t->setting('guardian_consent_required'));
        $this->assertSame(17, $t->setting('guardian_consent_age'));
    }

    #[Test] public function players_under_17_need_guardian_consent_and_16_year_olds_are_allowed(): void
    {
        $team = $this->makeApprovedTeam();
        // Born 2011-01-01 → 16 on 5 June 2027 → eligible IMPORT, guardian consent required.
        $r = app(EligibilityService::class)->evaluate($this->tournament->fresh(['settings']), $team, '110101140001', $this->schoolB->id);
        $this->assertSame('BASIC_PASSED', $r['status']);
        $this->assertTrue($r['requires_guardian_consent']);
        // Born 2010-06-04 → 17 → no guardian needed.
        $this->assertFalse(app(EligibilityService::class)->evaluate($this->tournament->fresh(['settings']), $team, '100604140002', $this->schoolB->id)['requires_guardian_consent']);
        try {
            $this->registerPlayer($team, '110101-14-0001', ['original_school_id' => $this->schoolB->id], false);
            $this->fail('accepted without guardian form');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->assertArrayHasKey('guardian_consent', $e->errors());
        }
        $p = app(\App\Services\Registration\PlayerRegistrationService::class)->register($team, $team->captain,
            $this->playerInput('110101-14-0001', ['original_school_id' => $this->schoolB->id]), $this->photo(), null, $this->pdf('guardian.pdf'));
        $this->assertNotNull($p->guardian_document_id);
        $this->assertSame('GUARDIAN_CONSENT', PrivateDocument::find($p->guardian_document_id)->kind);
    }

    #[Test] public function admin_saves_contact_details_windows_and_policies(): void
    {
        $sa = $this->makeSuperAdmin();
        $this->actingAsUser($sa)->get(route('admin.settings.edit'))->assertOk();
        $payload = [
            'name' => 'Futsal Fiesta 2027', 'venue' => 'Arena@BBST, Sepang', 'tournament_date' => '2027-06-05', 'start_time' => '07:00', 'end_time' => '18:00',
            'fee' => '300', 'min_players' => 6, 'max_players' => 10, 'max_imports' => 3, 'min_matchday_attendance' => 5, 'alumni_birth_year' => 2005,
            'earliest_import_birth_year' => 2005, 'max_teams' => 32, 'team_name_max_length' => 40, 'waitlist_enabled' => 1,
            'guardian_consent_age' => 17, 'guardian_consent_required' => 1, 'contact_email' => 'urusetia@example.test', 'contact_phone' => '012-3456789',
            'contact_whatsapp' => '0123456789', 'contact_address' => 'Sepang, Selangor', 'organiser_name' => 'Urusetia FF', 'bank_details' => 'Maybank 0000 (sample)',
            'points_win' => 3, 'points_draw' => 1, 'points_loss' => 0, 'tie_breakers' => ['points', 'goal_difference', 'goals_for', 'head_to_head', 'fair_play', 'drawing_of_lots'],
            'match_duration_minutes' => 20, 'match_interval_minutes' => 5, 'min_rest_minutes' => 15, 'matchday_first_kickoff' => '08:00', 'walkover_goals' => 3,
            'match_squad_max' => 10, 'red_card_suspension_matches' => 1, 'yellow_card_threshold' => 2, 'yellow_accumulation_suspension_matches' => 1,
            'card_expiry_hours_after_event' => 24, 'retention_days_after_event' => 180,
            'windows' => ['TEAM' => ['opens_at' => '2027-01-10T09:00', 'closes_at' => '2027-03-31T23:59'], 'PLAYER' => ['opens_at' => '2027-02-01T00:00', 'closes_at' => '2027-04-30T23:59'],
                'AMENDMENT' => ['opens_at' => '2027-05-01T00:00', 'closes_at' => '2027-05-15T23:59'], 'FINAL' => ['opens_at' => '2027-05-16T00:00', 'closes_at' => '2027-05-25T23:59']],
        ];
        $this->actingAsUser($sa)->put(route('admin.settings.update'), $payload)->assertSessionHasNoErrors();
        $t = $this->tournament->fresh();
        $this->assertSame('urusetia@example.test', $t->setting('contact_email'));
        $this->assertSame('2027-01-10 01:00:00', $t->windows()->where('window', 'TEAM')->first()->opens_at->utc()->format('Y-m-d H:i:s')); // MYT → UTC
        $this->get(route('public.page', 'contact'))->assertSee('urusetia@example.test');
        // Admin (not Super Admin) cannot change settings.
        $this->actingAsUser($this->makeAdmin())->get(route('admin.settings.edit'))->assertForbidden();
    }

    #[Test] public function bulk_school_entry(): void
    {
        $admin = $this->makeAdmin();
        $this->actingAsUser($admin)->post(route('admin.schools.bulk'), ['lines' => "Sekolah Sains Contoh | SBP | Selangor\nMRSM Contoh|MRSM\n=cmd|' /C calc'!A0\n\nTEST SCHOOL ALPHA"])->assertSessionHasNoErrors();
        $this->assertTrue(School::where('name', 'SEKOLAH SAINS CONTOH')->where('category', 'SBP')->where('state', 'SELANGOR')->exists());
        $this->assertTrue(School::where('name', 'MRSM CONTOH')->exists());
        $this->assertFalse(School::where('name', 'like', '=%')->exists());
    }

    #[Test] public function t074_csv_exports_are_safe_and_redacted_by_default(): void
    {
        $team = $this->makeApprovedTeam(name: '=HYPERLINK("http://evil")');
        $this->registerPlayer($team, '050315-14-0042', ['full_name' => 'secret name']);
        $admin = $this->makeAdmin();
        $res = $this->actingAsUser($admin)->get(route('admin.reports.export', ['player_summary', 'format' => 'csv']));
        $res->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $csv = $res->getContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringNotContainsString('SECRET NAME', $csv);
        $this->assertStringNotContainsString('050315-14-0042', $csv);
        $this->assertStringContainsString('******-**-0042', $csv);
        $this->assertTrue(AuditLog::where('action', 'report.exported')->exists());
    }

    #[Test] public function private_exports_need_permission_and_step_up_auth(): void
    {
        $team = $this->makeApprovedTeam();
        $this->registerPlayer($team, '050315-14-0043', ['full_name' => 'private person']);
        $admin = $this->makeAdmin();
        $this->actingAs($admin)->withSession(['ff_session_version' => 1, 'ff_last_activity' => time(), 'ff_mfa_passed' => true, 'ff_reauth_at' => time() - 3600])
            ->get(route('admin.reports.export', ['player_summary', 'format' => 'csv', 'private' => 1]))->assertRedirect(route('reauth.show'));
        $csv = $this->actingAsUser($admin)->get(route('admin.reports.export', ['player_summary', 'format' => 'csv', 'private' => 1]))->getContent();
        $this->assertStringContainsString('PRIVATE PERSON', $csv);
        $this->assertStringContainsString('050315-14-0043', $csv);
        $this->assertTrue(AuditLog::where('action', 'report.exported_private')->exists());
        $marshal = $this->makeUser(Role::MARSHAL);
        $this->actingAsUser($marshal)->get(route('admin.reports.export', ['player_summary', 'format' => 'csv']))->assertForbidden();
    }

    #[Test] public function every_report_renders_in_every_format(): void
    {
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        $this->lockedTeam(6);
        $admin = $this->makeAdmin();
        foreach (ReportService::REPORTS as $r) {
            foreach (['html', 'csv', 'pdf'] as $f) {
                $this->actingAsUser($admin)->get(route('admin.reports.export', [$r, 'format' => $f]))->assertOk();
            }
        }
    }

    #[Test] public function refunds_are_recorded_and_capped(): void
    {
        $team = $this->makeApprovedTeam();
        $admin = $this->makeAdmin();
        $this->actingAsUser($admin)->post(route('admin.refunds.store'), ['team_id' => $team->id, 'amount' => '350', 'reason' => 'Too much'])->assertSessionHasErrors();
        $this->actingAsUser($admin)->post(route('admin.refunds.store'), ['team_id' => $team->id, 'amount' => '300', 'reason' => 'Team withdrew', 'details' => 'Bank ref 123'])->assertSessionHasNoErrors();
        $this->assertSame('REFUNDED', $team->fresh()->payment_status->value);
        $this->assertSame(30000, (int) Refund::sum('amount_cents'));
        $this->assertNotEmpty($this->sheets()->rows['PRIVATE_REFUNDS'] ?? []);
    }

    #[Test] public function data_requests_flow(): void
    {
        $team = $this->makeApprovedTeam();
        $p = $this->registerPlayer($team, $this->mykad('050315', 77));
        $this->actingAsUser($team->captain)->post(route('captain.data_requests.store'), ['type' => 'ACCESS', 'player_id' => $p->id, 'details' => 'Player asked for a copy of the data'])->assertSessionHasNoErrors();
        $admin = $this->makeAdmin();
        $this->actingAsUser($admin)->get(route('admin.data_requests.index'))->assertOk()->assertSee($p->code);
        $json = $this->actingAsUser($admin)->get(route('admin.privacy.export_player', $p))->assertOk()->json();
        $this->assertSame('050315140077', $json['private_record']['mykad']);
        $req = \App\Models\DataRequest::first();
        $this->actingAsUser($admin)->post(route('admin.data_requests.respond', $req), ['status' => 'COMPLETED', 'response' => 'Sent by email'])->assertSessionHasNoErrors();
        $this->assertSame('COMPLETED', $req->fresh()->status);
    }

    #[Test] public function retention_purge_removes_personal_data_from_every_store(): void
    {
        $team = $this->lockedTeam(6);
        app(PaymentService::class); // ensure container
        $player = $team->players()->first();
        $this->assertNotEmpty($this->sheets()->rows['PRIVATE_PLAYERS']);
        $docsBefore = count($this->docsVault()->files);
        $this->assertGreaterThan(0, $docsBefore);

        $svc = app(RetentionService::class);
        $this->assertFalse($svc->isDue($this->tournament->fresh()));
        $stats = $svc->purgeTournament($this->tournament->fresh(), $this->makeAdmin());
        $this->assertSame(6, $stats['players']);
        IntegrationJob::where('status', 'PENDING')->update(['available_at' => now()->subMinute()]);
        app(\App\Services\Integration\IntegrationOutbox::class)->processDue(30);

        $this->assertEmpty($this->sheets()->rows['PRIVATE_PLAYERS'] ?? []);
        $this->assertArrayNotHasKey($team->captain_user_id, $this->sheets()->rows['PRIVATE_USERS'] ?? []);
        $this->assertSame(0, count($this->docsVault()->files));
        $p = $player->fresh();
        $this->assertNotNull($p->personal_data_purged_at);
        $this->assertSame('XXXX', $p->mykad_last4);
        $this->assertNull($p->active_identity_key);
        $this->assertSame('deleted', $team->captain->fresh()->email_hint);
        $this->assertSame('SUSPENDED', $team->captain->fresh()->status);
    }

    #[Test] public function t075_backup_and_restore_round_trip(): void
    {
        $team = $this->lockedTeam(6);
        $svc = app(BackupService::class);
        $b = $svc->create(null, true, true);
        $raw = file_get_contents($svc->dir().'/'.$b->filename);
        $this->assertStringNotContainsString('LOCKED FC', $raw); // encrypted at rest
        $opened = $svc->open($b->filename);
        $this->assertArrayHasKey('players', $opened['database']);
        $this->assertSame(6, count($opened['database']['players']));
        $this->assertNotEmpty($opened['documents']);

        // Disaster: data deleted and vault lost.
        $playerIds = Player::pluck('id')->all();
        $this->sheets()->rows = [];
        $this->docsVault()->files = [];
        \Illuminate\Support\Facades\DB::statement('PRAGMA foreign_keys = OFF');
        Player::query()->delete();
        Team::query()->delete();
        \Illuminate\Support\Facades\DB::statement('PRAGMA foreign_keys = ON');
        $this->assertSame(0, Player::count());

        $stats = $svc->restore($b->filename);
        $this->assertGreaterThan(0, $stats['rows']);
        $this->assertSame($playerIds, Player::pluck('id')->all());
        $this->assertCount(6, $this->sheets()->rows['PRIVATE_PLAYERS']);
        $this->assertSame('TEST PLAYER', substr(app(\App\Services\Vault\PrivateDataStore::class)->get('PRIVATE_PLAYERS', $playerIds[0])['full_name'], 0, 11));
        $doc = PrivateDocument::whereNotNull('vault_ref')->first();
        $this->assertNotEmpty(app(\App\Services\Integration\DocumentService::class)->read($doc));

        // Tampered backup is rejected.
        file_put_contents($svc->dir().'/'.$b->filename, substr($raw, 0, -5).'xxxxx');
        $this->expectException(\RuntimeException::class);
        $svc->open($b->filename);
    }

    #[Test] public function backup_admin_pages_require_super_admin_and_reauth(): void
    {
        $this->actingAsUser($this->makeAdmin())->get(route('admin.backups.index'))->assertForbidden();
        $sa = $this->makeSuperAdmin();
        $this->actingAsUser($sa)->post(route('admin.backups.store'))->assertSessionHasNoErrors();
        $b = Backup::first();
        $this->actingAsUser($sa)->post(route('admin.backups.verify', $b))->assertSessionHas('status');
        $this->actingAsUser($sa)->get(route('admin.backups.download', $b))->assertOk();
        @unlink(app(BackupService::class)->dir().'/'.$b->filename);
    }

    #[Test] public function service_worker_never_caches_private_routes(): void
    {
        $sw = file_get_contents(public_path('sw.js'));
        $this->assertStringContainsString("/build/assets/", $sw);
        $this->assertStringNotContainsString('/documents', $sw);
        $this->assertStringNotContainsString('/captain', $sw);
        $this->assertJson(file_get_contents(public_path('manifest.webmanifest')));
        $this->get('/')->assertSee('manifest.webmanifest', false);
    }
}
