<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\Team;
use App\Services\Registration\PaymentService;
use App\Services\Registration\TeamRegistrationService;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class SecurityTest extends TestCase
{
    #[Test] public function t052_captain_cannot_access_another_teams_records(): void
    {
        $a = $this->makeApprovedTeam(name: 'ALPHA');
        $b = $this->makeApprovedTeam(school: $this->schoolB, name: 'BRAVO');
        $pb = $this->registerPlayer($b, $this->mykad('050315', 1), ['original_school_id' => $this->schoolB->id]);
        $this->actingAsUser($a->captain)->get(route('captain.players.edit', $pb))->assertForbidden();
        $this->actingAsUser($a->captain)->put(route('captain.players.update', $pb), [])->assertForbidden();
        $this->actingAsUser($a->captain)->delete(route('captain.players.destroy', $pb))->assertForbidden();
        $this->actingAsUser($a->captain)->get(route('documents.show', $pb->photo_document_id))->assertForbidden();
        $this->actingAsUser($a->captain)->postJson(route('captain.players.eligibility'), ['mykad' => '050315140001', 'player_id' => $pb->id])->assertForbidden();
    }

    #[Test] public function t053_marshal_cannot_open_private_certificates_or_admin(): void
    {
        $team = $this->makeApprovedTeam();
        $p = $this->registerPlayer($team, $this->mykad('050315', 2));
        $marshal = $this->makeUser(Role::MARSHAL);
        $this->actingAsUser($marshal)->get(route('documents.show', $p->certificate_document_id))->assertForbidden();
        $this->actingAsUser($marshal)->get(route('documents.show', $p->photo_document_id))->assertOk(); // photo needed for identity checks
        $this->actingAsUser($marshal)->get(route('admin.players.index'))->assertForbidden();
        $this->actingAsUser($marshal)->get(route('admin.players.show', $p))->assertForbidden();
    }

    #[Test] public function t054_unauthorised_document_downloads_are_rejected(): void
    {
        $team = $this->makeApprovedTeam();
        $p = $this->registerPlayer($team, $this->mykad('050315', 3));
        $this->get(route('documents.show', $p->certificate_document_id))->assertRedirect(route('login'));
        $other = $this->makeUser(Role::CAPTAIN);
        $this->actingAsUser($other)->get(route('documents.show', $p->certificate_document_id))->assertForbidden();
        $res = $this->actingAsUser($team->captain)->get(route('documents.show', $p->certificate_document_id));
        $res->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->assertStringStartsWith('attachment', $res->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF', $res->getContent());
        $this->assertTrue(AuditLog::where('action', 'document.accessed')->exists());
    }

    #[Test] public function t055_rejects_malicious_uploads(): void
    {
        $captain = $this->makeUser(Role::CAPTAIN);
        $team = app(TeamRegistrationService::class)->create($this->tournament, $captain, 'SEC FC', $this->schoolA->id, $this->logo());
        $pay = app(PaymentService::class);
        $cases = [
            ['shell.php.jpg', '', 'image/jpeg'],
            ['shell.pdf', '<?php echo 1; ?>', 'application/pdf'],
            ['page.png', '<html><script>alert(1)</script></html>', 'image/png'],
            ['x.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>', 'image/svg+xml'],
            ['run.exe', "MZ\x90\x00", 'application/octet-stream'],
        ];
        foreach ($cases as [$name, $content, $mime]) {
            $path = tempnam(sys_get_temp_dir(), 'ff');
            file_put_contents($path, $content);
            try {
                $pay->upload($team, $captain, new \Illuminate\Http\UploadedFile($path, $name, $mime, null, true), '300', null, null);
                $this->fail("Accepted malicious upload {$name}");
            } catch (\App\Exceptions\BusinessRuleException) {
                $this->assertTrue(true);
            }
        }
        // PDFs with active content are refused.
        $this->expectException(\App\Exceptions\BusinessRuleException::class);
        $pay->upload($team, $captain, $this->pdf('js.pdf', '3 0 obj << /S /JavaScript /JS (app.alert(1)) >> endobj'), '300', null, null);
    }

    #[Test] public function images_are_re_encoded_without_metadata(): void
    {
        $captain = $this->makeUser(Role::CAPTAIN);
        $team = app(TeamRegistrationService::class)->create($this->tournament, $captain, 'EXIF FC', $this->schoolA->id, $this->logo());
        $photo = $this->photo();
        $raw = file_get_contents($photo->getRealPath());
        // Append a trailing payload after the JPEG end marker.
        file_put_contents($photo->getRealPath(), $raw.'<?php echo "x"; ?>');
        $r = app(PaymentService::class)->upload($team, $captain, $photo, '300', null, null);
        $bytes = app(\App\Services\Integration\DocumentService::class)->read($r->document);
        $this->assertStringNotContainsString('<?php', $bytes);
    }

    #[Test] public function t056_csrf_protection_is_enforced(): void
    {
        $mw = new class(app(), app('encrypter')) extends ValidateCsrfToken
        {
            protected function runningUnitTests()
            {
                return false;
            }
        };
        $req = Request::create('/captain/team/submit', 'POST');
        $req->setLaravelSession(app('session.store'));
        $this->expectException(TokenMismatchException::class);
        $mw->handle($req, fn () => response('ok'));
    }

    #[Test] public function t057_output_is_html_encoded(): void
    {
        $captain = $this->makeUser(Role::CAPTAIN);
        $team = app(TeamRegistrationService::class)->create($this->tournament, $captain, 'XSS FC', $this->schoolA->id, $this->logo());
        $team->forceFill(['correction_note' => '<script>alert("x")</script>', 'status' => 'CORRECTION_REQUIRED'])->save();
        $this->actingAsUser($captain)->get(route('captain.team.show'))->assertOk()
            ->assertDontSee('<script>alert("x")</script>', false)->assertSee('&lt;script&gt;', false);
    }

    #[Test] public function t058_sql_injection_payloads_are_inert(): void
    {
        $admin = $this->makeAdmin();
        $this->makeApprovedTeam();
        $this->actingAsUser($admin)->get(route('admin.teams.index', ['q' => "' OR 1=1 --", 'sort' => 'name; DROP TABLE teams']))->assertOk();
        $this->assertSame(1, Team::count());
    }

    #[Test] public function t059_mass_assignment_cannot_change_status(): void
    {
        $captain = $this->makeUser(Role::CAPTAIN);
        $this->actingAsUser($captain)->post(route('captain.team.store'), [
            'name' => 'MASS FC', 'school_id' => $this->schoolA->id, 'logo' => $this->logo(),
            'status' => 'APPROVED', 'payment_status' => 'VERIFIED', 'verified_amount_cents' => 30000,
        ]);
        $team = Team::where('captain_user_id', $captain->id)->first();
        $this->assertSame('DRAFT', $team->status->value);
        $this->assertSame('UNPAID', $team->payment_status->value);
        @unlink(public_path('uploads/'.$team->logo_path));
    }

    #[Test] public function t065_private_data_not_exposed_in_public_pages_or_api(): void
    {
        $team = $this->makeApprovedTeam();
        $this->registerPlayer($team, '050315-14-0777', ['full_name' => 'secret person']);
        foreach (['/', '/teams', '/info/rules', '/competition/fixtures'] as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            $this->assertStringNotContainsString('050315', $html);
            $this->assertStringNotContainsString('SECRET PERSON', $html);
        }
    }

    #[Test] public function security_headers_are_present(): void
    {
        $r = $this->get('/');
        $this->assertStringContainsString("frame-ancestors 'none'", $r->headers->get('Content-Security-Policy'));
        $this->assertSame('nosniff', $r->headers->get('X-Content-Type-Options'));
        $this->assertStringContainsString('camera=(self)', $r->headers->get('Permissions-Policy'));
    }

    #[Test] public function audit_logs_are_append_only_and_redacted(): void
    {
        app(\App\Services\AuditLogger::class)->log('test', 'x', '1', ['mykad' => '050315140001'], ['email' => 'a@b.c']);
        $log = AuditLog::first();
        $this->assertSame('[REDACTED]', $log->before['mykad']);
        $this->assertSame('[REDACTED]', $log->after['email']);
        $this->expectException(\LogicException::class);
        $log->delete();
    }

    #[Test] public function t064_sensitive_files_are_outside_the_public_directory(): void
    {
        foreach (['.env', 'composer.json', 'artisan', 'storage', 'app', 'config', 'database'] as $f) {
            $this->assertFileDoesNotExist(public_path($f));
        }
        $this->assertStringContainsString('-Indexes', file_get_contents(public_path('.htaccess')));
        $this->assertStringContainsString('Require all denied', file_get_contents(public_path('uploads/.htaccess')));
        $this->assertStringNotContainsString(public_path(), config('ffarena.uploads.staging_path'));
    }
}
