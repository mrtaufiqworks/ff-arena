<?php

namespace Tests;

use App\Enums\PaymentStatus;
use App\Enums\Role as RoleEnum;
use App\Enums\SquadStatus;
use App\Enums\TeamStatus;
use App\Models\RegistrationWindow;
use App\Models\Role;
use App\Models\School;
use App\Models\SquadSubmission;
use App\Models\Team;
use App\Models\Tournament;
use App\Models\User;
use App\Services\CurrentTournament;
use App\Services\Vault\DocumentVault;
use App\Services\Vault\InMemoryDocumentVault;
use App\Services\Vault\InMemorySheetTransport;
use App\Services\Vault\SheetTransport;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\TournamentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Http\UploadedFile;

/**
 * Shared fixtures. ALL data is synthetic: MyKad numbers, names and contacts
 * below are fabricated for testing and do not belong to real people.
 */
abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    protected Tournament $tournament;

    protected School $schoolA;

    protected School $schoolB;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ffarena.uploads.staging_path' => storage_path('framework/testing/staging-'.getmypid())]);
        $this->seed([RolesAndPermissionsSeeder::class, TournamentSeeder::class]);
        $this->tournament = Tournament::active();
        $this->openWindows('TEAM', 'PLAYER', 'AMENDMENT', 'FINAL');
        $this->schoolA = School::create(['name' => 'TEST SCHOOL ALPHA', 'name_normalized' => 'TEST SCHOOL ALPHA', 'category' => 'SBP', 'is_active' => true]);
        $this->schoolB = School::create(['name' => 'TEST SCHOOL BRAVO', 'name_normalized' => 'TEST SCHOOL BRAVO', 'category' => 'MRSM', 'is_active' => true]);
        app(CurrentTournament::class)->forget();
    }

    protected function sheets(): InMemorySheetTransport
    {
        return app(SheetTransport::class);
    }

    protected function docsVault(): InMemoryDocumentVault
    {
        return app(DocumentVault::class);
    }

    protected function openWindows(string ...$windows): void
    {
        foreach (['TEAM', 'PLAYER', 'AMENDMENT', 'FINAL'] as $w) {
            $open = in_array($w, $windows, true);
            RegistrationWindow::updateOrCreate(['tournament_id' => $this->tournament->id, 'window' => $w], [
                'opens_at' => $open ? now()->subDay() : now()->addMonth(),
                'closes_at' => $open ? now()->addMonth() : now()->addMonths(2),
            ]);
        }
        app(CurrentTournament::class)->forget();
    }

    protected function makeUser(RoleEnum $role, array $attrs = []): User
    {
        static $n = 0;
        $n++;
        $u = new User;
        $u->forceFill(array_merge([
            'code' => 'FF27-U-'.str_pad((string) (9000 + $n), 4, '0', STR_PAD_LEFT),
            'email_fp' => hash('sha256', 'user'.$n.uniqid()),
            'email_hint' => 'u***@e***.test',
            'password' => 'Password123!',
            'status' => 'ACTIVE',
            'email_verified_at' => now(),
            'private_sync_status' => 'SYNCED',
        ], $attrs))->save();
        $u->roles()->attach(Role::where('name', $role->value)->value('id'));

        return $u->fresh();
    }

    /** Authenticated session state as set by LoginController (session version, MFA passed). */
    protected function actingAsUser(User $user): static
    {
        return $this->actingAs($user)->withSession([
            'ff_session_version' => $user->session_version ?? 1,
            'ff_last_activity' => time(),
            'ff_mfa_passed' => true,
            'ff_reauth_at' => time(),
        ]);
    }

    protected function makeSuperAdmin(): User
    {
        return $this->withMfa($this->makeUser(RoleEnum::SUPER_ADMIN));
    }

    protected function withMfa(User $u): User
    {
        $u->forceFill(['mfa_enabled_at' => now(), 'mfa_secret_enc' => \App\Services\Crypto\AeadCipher::forPurpose('data')->encrypt('JBSWY3DPEHPK3PXP', 'mfa|'.$u->id)])->save();

        return $u->fresh();
    }

    protected function makeAdmin(): User
    {
        $u = $this->makeUser(RoleEnum::ADMIN);
        $u->forceFill(['mfa_enabled_at' => now(), 'mfa_secret_enc' => \App\Services\Crypto\AeadCipher::forPurpose('data')->encrypt('JBSWY3DPEHPK3PXP', 'mfa|'.$u->id)])->save();

        return $u->fresh();
    }

    protected function makeApprovedTeam(?User $captain = null, ?School $school = null, string $name = 'TEST UNITED'): Team
    {
        $captain ??= $this->makeUser(RoleEnum::CAPTAIN);
        $team = new Team;
        $team->forceFill([
            'tournament_id' => $this->tournament->id,
            'code' => 'FF27-T-'.random_int(1000, 9999),
            'captain_user_id' => $captain->id,
            'name' => $name,
            'name_normalized' => preg_replace('/[^A-Z0-9]/', '', $name),
            'school_id' => ($school ?? $this->schoolA)->id,
            'logo_path' => 'logos/test.png',
            'status' => TeamStatus::APPROVED,
            'payment_status' => PaymentStatus::VERIFIED,
            'verified_amount_cents' => 30000,
            'approved_at' => now(),
        ])->save();
        $s = new SquadSubmission;
        $s->forceFill(['team_id' => $team->id, 'status' => SquadStatus::NOT_STARTED])->save();

        return $team->fresh();
    }

    /** Synthetic MyKad: YYMMDD + 2-digit place code + 4 digits. */
    protected function mykad(string $yymmdd, int $seq): string
    {
        return $yymmdd.'-14-'.str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
    }

    protected function photo(string $name = 'photo.jpg'): UploadedFile
    {
        $img = imagecreatetruecolor(300, 400);
        imagefill($img, 0, 0, imagecolorallocate($img, random_int(0, 255), random_int(0, 255), random_int(0, 255)));
        imagestring($img, 3, 10, 10, uniqid('', true), imagecolorallocate($img, 255, 255, 255));
        ob_start();
        imagejpeg($img);
        $path = tempnam(sys_get_temp_dir(), 'ff').'.jpg';
        file_put_contents($path, ob_get_clean());

        return new UploadedFile($path, $name, 'image/jpeg', null, true);
    }

    protected function logo(): UploadedFile
    {
        $img = imagecreatetruecolor(256, 256);
        imagefill($img, 0, 0, imagecolorallocate($img, 200, 30, 30));
        ob_start();
        imagepng($img);
        $path = tempnam(sys_get_temp_dir(), 'ff').'.png';
        file_put_contents($path, ob_get_clean());

        return new UploadedFile($path, 'logo.png', 'image/png', null, true);
    }

    protected function pdf(string $name = 'doc.pdf', string $extra = ''): UploadedFile
    {
        $content = "%PDF-1.4\n1 0 obj << /Type /Catalog /Pages 2 0 R >> endobj\n2 0 obj << /Type /Pages /Kids [] /Count 0 >> endobj\n% ".uniqid('', true)."\n{$extra}\ntrailer << /Root 1 0 R >>\n%%EOF\n";
        $path = tempnam(sys_get_temp_dir(), 'ff').'.pdf';
        file_put_contents($path, $content);

        return new UploadedFile($path, $name, 'application/pdf', null, true);
    }

    protected function playerInput(string $mykad, array $over = []): array
    {
        static $i = 0;
        $i++;

        $letters = '';
        for ($n = $i; $n > 0; $n = intdiv($n, 26)) {
            $letters .= chr(65 + $n % 26);
        }

        return array_merge([
            'full_name' => "test player {$letters}",
            'mykad' => $mykad,
            'phone' => '012-34567'.str_pad((string) ($i % 100), 2, '0', STR_PAD_LEFT),
            'email' => "player{$i}@example.test",
            'spm_candidate_no' => 'TA'.str_pad((string) $i, 6, '0', STR_PAD_LEFT),
            'spm_exam_year' => '2022',
            'original_school_id' => $this->schoolA->id,
            'home_jersey' => (string) ($i % 90),
            'away_jersey' => '',
            'declaration' => true,
        ], $over);
    }

    /** Approved team with $n approved players, final squad approved and LOCKED (cards active). */
    protected function lockedTeam(int $n = 6, ?School $school = null, string $name = 'LOCKED FC', ?User $admin = null): Team
    {
        static $seq = 0;
        $seq++;
        $team = $this->makeApprovedTeam(school: $school, name: $name.' '.$seq);
        $admin ??= $this->makeAdmin();
        $players = [];
        for ($i = 1; $i <= $n; $i++) {
            $players[] = $this->registerPlayer($team, sprintf('05%02d%02d-14-%04d', ($seq % 12) + 1, $i, $seq * 100 + $i),
                ['home_jersey' => (string) $i, 'original_school_id' => ($school ?? $this->schoolA)->id, 'spm_candidate_no' => sprintf('S%03dX%03d', $seq, $i)]);
        }
        $this->actingAs($admin);
        $squads = app(\App\Services\Registration\SquadService::class);
        $squads->submitFinal($team->fresh(), $team->captain, true);
        foreach ($players as $p) {
            app(\App\Services\Registration\PlayerRegistrationService::class)->approve($p->fresh(), $admin);
        }
        $squads->approve($team->fresh(), $admin);
        $squads->lock($team->fresh(), $admin);

        return $team->fresh();
    }

    protected function openCheckinSession(): \App\Models\CheckinSession
    {
        $s = new \App\Models\CheckinSession(['name' => 'Matchday', 'opens_at' => now()->subHour(), 'closes_at' => now()->addHours(10)]);
        $s->forceFill(['tournament_id' => $this->tournament->id, 'is_active' => true])->save();

        return $s;
    }

    protected function credentialFor(\App\Models\Player $p): string
    {
        $qr = app(\App\Services\Accreditation\QrCredentialService::class);

        return $qr->credentialFor($qr->current($p->fresh()->card));
    }

    protected function registerPlayer(Team $team, string $mykad, array $over = [], bool $certificate = true)
    {
        return app(\App\Services\Registration\PlayerRegistrationService::class)->register(
            $team, $team->captain, $this->playerInput($mykad, $over), $this->photo(), $certificate ? $this->pdf('cert.pdf') : null);
    }
}
