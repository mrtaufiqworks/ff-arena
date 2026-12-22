<?php

namespace Tests\Feature;

use App\Enums\CardStatus;
use App\Enums\Role;
use App\Exceptions\BusinessRuleException;
use App\Models\Attendance;
use App\Models\QrCredential;
use App\Services\Accreditation\CardService;
use App\Services\Accreditation\CheckinService;
use App\Services\Accreditation\QrCredentialService;
use App\Services\Competition\DisciplineService;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AccreditationTest extends TestCase
{
    #[Test] public function t043_generates_a_real_scannable_qr_code_without_personal_data(): void
    {
        $team = $this->lockedTeam();
        $p = $team->players()->first();
        $this->assertSame(CardStatus::ACTIVE, $p->card->status);
        $cred = $this->credentialFor($p);
        $this->assertMatchesRegularExpression('/^FFQ1-[A-Za-z0-9_-]{43}$/', $cred); // 256-bit opaque value
        $this->assertStringNotContainsString($p->code, $cred);
        $this->assertStringNotContainsString($p->mykad_last4, $cred);
        // Only the hash is stored.
        $this->assertSame(hash('sha256', $cred), QrCredential::where('player_card_id', $p->card->id)->value('credential_hash'));
        $this->assertNull(QrCredential::where('credential_hash', $cred)->first());

        // Decode the rendered QR image with an independent decoder (jsQR via Node) to prove machine readability.
        $png = app(QrCredentialService::class)->pngFor($cred, 400);
        $path = tempnam(sys_get_temp_dir(), 'qr').'.png';
        file_put_contents($path, $png);
        $decoded = trim((string) shell_exec('node '.escapeshellarg(base_path('tests/Support/decode-qr.mjs')).' '.escapeshellarg($path).' 2>&1'));
        $this->assertSame($cred, $decoded);
    }

    #[Test] public function card_downloads_are_authenticated_and_watermarked_before_lock(): void
    {
        $team = $this->makeApprovedTeam();
        $p = $this->registerPlayer($team, $this->mykad('050315', 1));
        $this->get(route('captain.cards.image', $p))->assertRedirect(route('login'));
        $other = $this->makeUser(Role::CAPTAIN);
        $this->actingAsUser($other)->get(route('captain.cards.image', $p))->assertForbidden();
        $res = $this->actingAsUser($team->captain)->get(route('captain.cards.image', $p));
        $res->assertOk()->assertHeader('Content-Type', 'image/png')->assertHeader('Cache-Control', 'no-store, private');
        $d = app(CardService::class)->cardData($p);
        $this->assertFalse($d['active']);
        $this->assertNull($d['credential']);
        $pdf = $this->actingAsUser($team->captain)->get(route('captain.cards.pdf', $p));
        $pdf->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
    }

    #[Test] public function bulk_card_pdf_for_locked_squad(): void
    {
        $team = $this->lockedTeam();
        $res = $this->actingAsUser($team->captain)->get(route('captain.cards.all'));
        $res->assertOk();
        $this->assertStringStartsWith('%PDF', $res->getContent());
    }

    #[Test] public function t044_regeneration_revokes_previous_credential(): void
    {
        $team = $this->lockedTeam();
        $this->openCheckinSession();
        $p = $team->players()->first();
        $old = $this->credentialFor($p);
        $admin = $this->makeAdmin();
        app(CardService::class)->regenerate($p->card, $admin);
        $r = app(CheckinService::class)->scan($admin, $this->tournament, $old);
        $this->assertSame('revoked', $r['code']);
        $this->assertTrue(app(CheckinService::class)->scan($admin, $this->tournament, $this->credentialFor($p))['ok']);
    }

    #[Test] public function t045_expired_credentials_are_rejected(): void
    {
        $team = $this->lockedTeam();
        $this->openCheckinSession();
        $p = $team->players()->first();
        QrCredential::where('player_card_id', $p->card->id)->update(['expires_at' => now()->subMinute()]);
        $this->assertSame('expired', app(CheckinService::class)->scan($this->makeAdmin(), $this->tournament, $this->credentialFor($p))['code']);
        $this->artisan('ffarena:expire-credentials')->assertSuccessful();
        $this->assertSame(CardStatus::EXPIRED, $p->card->fresh()->status);
    }

    #[Test] public function t046_unauthorised_scanner_access_is_rejected(): void
    {
        $team = $this->lockedTeam();
        $this->openCheckinSession();
        $cred = $this->credentialFor($team->players()->first());
        $this->post(route('marshal.scan'), ['credential' => $cred])->assertRedirect(route('login'));
        $this->actingAsUser($team->captain)->postJson(route('marshal.scan'), ['credential' => $cred])->assertForbidden();
    }

    #[Test] public function t047_scanning_alone_never_records_attendance(): void
    {
        $team = $this->lockedTeam();
        $this->openCheckinSession();
        $marshal = $this->makeUser(Role::MARSHAL);
        $p = $team->players()->first();
        $res = $this->actingAsUser($marshal)->postJson(route('marshal.scan'), ['credential' => $this->credentialFor($p)]);
        $res->assertOk()->assertJson(['ok' => true, 'code' => 'valid'])->assertJsonPath('player.code', $p->code);
        $this->assertArrayNotHasKey('mykad', $res->json('player'));
        $this->assertSame(0, Attendance::count());
        $this->actingAsUser($marshal)->postJson(route('marshal.confirm'), ['token' => $res->json('token')])->assertOk()->assertJson(['ok' => true]);
        $a = Attendance::first();
        $this->assertSame('QR', $a->method);
        $this->assertSame($marshal->id, $a->verified_by);
        $this->assertNotNull($a->checkin_session_id);
        // Tokens are single-use and bound to the scanning staff member.
        $this->actingAsUser($marshal)->postJson(route('marshal.confirm'), ['token' => $res->json('token')])->assertStatus(422);
    }

    #[Test] public function t048_duplicate_attendance_is_prevented(): void
    {
        $team = $this->lockedTeam();
        $this->openCheckinSession();
        $admin = $this->makeAdmin();
        $svc = app(CheckinService::class);
        $p = $team->players()->first();
        $svc->confirm($admin, $svc->scan($admin, $this->tournament, $this->credentialFor($p))['token']);
        $again = $svc->scan($admin, $this->tournament, $this->credentialFor($p));
        $this->assertSame('already', $again['code']);
        $this->expectException(BusinessRuleException::class);
        $svc->manual($p, $admin, 'MANUAL', 'Testing duplicate manual entry');
    }

    #[Test] public function t049_simultaneous_attendance_is_blocked_by_the_database(): void
    {
        $team = $this->lockedTeam();
        $this->openCheckinSession();
        $admin = $this->makeAdmin();
        $svc = app(CheckinService::class);
        $p = $team->players()->first();
        // Two scans validated before either confirms (race).
        $t1 = $svc->scan($admin, $this->tournament, $this->credentialFor($p))['token'];
        $t2 = $svc->scan($admin, $this->tournament, $this->credentialFor($p))['token'];
        $svc->confirm($admin, $t1);
        try {
            $svc->confirm($admin, $t2);
            $this->fail('second concurrent confirmation accepted');
        } catch (BusinessRuleException) {
        }
        $this->assertSame(1, Attendance::where('player_id', $p->id)->count());
    }

    #[Test] public function t050_unapproved_players_cannot_check_in(): void
    {
        $team = $this->lockedTeam();
        $this->openCheckinSession();
        $p = $team->players()->first();
        $cred = $this->credentialFor($p);
        $p->forceFill(['status' => 'UNDER_REVIEW'])->save();
        $this->assertSame('player_not_approved', app(CheckinService::class)->scan($this->makeAdmin(), $this->tournament, $cred)['code']);
    }

    #[Test] public function t051_suspended_players_cannot_check_in(): void
    {
        $team = $this->lockedTeam();
        $this->openCheckinSession();
        $admin = $this->makeAdmin();
        $p = $team->players()->first();
        $cred = $this->credentialFor($p);
        app(DisciplineService::class)->record($p, $admin, 'SUSPENSION', 2, 'Test suspension');
        $this->assertSame('player_suspended', app(CheckinService::class)->scan($admin, $this->tournament, $cred)['code']);
        $this->expectException(BusinessRuleException::class);
        app(CheckinService::class)->manual($p->fresh(), $admin, 'MANUAL', 'Should be refused for suspended');
    }

    #[Test] public function scan_requires_an_open_checkin_session(): void
    {
        $team = $this->lockedTeam();
        $r = app(CheckinService::class)->scan($this->makeAdmin(), $this->tournament, $this->credentialFor($team->players()->first()));
        $this->assertSame('no_session', $r['code']);
    }

    #[Test] public function random_and_forged_credentials_are_invalid(): void
    {
        $this->openCheckinSession();
        $svc = app(CheckinService::class);
        foreach (['FFQ1-'.str_repeat('A', 43), 'hello', '050315-14-0001', ''] as $raw) {
            $this->assertFalse($svc->scan($this->makeAdmin(), $this->tournament, $raw)['ok']);
        }
    }

    #[Test] public function attendance_reversal_requires_reason_and_allows_recheck(): void
    {
        $team = $this->lockedTeam();
        $this->openCheckinSession();
        $admin = $this->makeAdmin();
        $p = $team->players()->first();
        $a = app(CheckinService::class)->manual($p, $admin, 'EMERGENCY', 'Paper list reconciliation after outage');
        $this->actingAsUser($admin)->post(route('admin.checkin.reverse', $a), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->actingAsUser($admin)->post(route('admin.checkin.reverse', $a), ['reason' => 'Wrong player ticked'])->assertSessionHasNoErrors();
        $this->assertSame('REVERSED', $a->fresh()->status);
        app(CheckinService::class)->manual($p, $admin, 'MANUAL', 'Re-checked at the desk with MyKad');
        $this->assertSame(2, Attendance::where('player_id', $p->id)->count()); // history preserved
    }

    #[Test] public function released_player_loses_credential(): void
    {
        $team = $this->lockedTeam();
        $this->openCheckinSession();
        $admin = $this->makeAdmin();
        $p = $team->players()->first();
        $cred = $this->credentialFor($p);
        app(\App\Services\Registration\PlayerRegistrationService::class)->release($p, $admin, 'Injury');
        $this->assertFalse(app(CheckinService::class)->scan($admin, $this->tournament, $cred)['ok']);
    }

    #[Test] public function marshal_cannot_see_private_fields_or_documents(): void
    {
        $team = $this->lockedTeam();
        $marshal = $this->makeUser(Role::MARSHAL);
        $p = $team->players()->first();
        $this->actingAsUser($marshal)->get(route('documents.show', $p->certificate_document_id))->assertForbidden();
        $this->actingAsUser($marshal)->get(route('admin.cards.index'))->assertForbidden();
        $this->actingAsUser($marshal)->get(route('admin.checkin.emergency'))->assertForbidden();
        $this->actingAsUser($marshal)->get(route('marshal.scanner'))->assertOk();
    }
}
