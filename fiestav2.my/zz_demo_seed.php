<?php
/**
 * ZZ: Data DUMMY untuk demo localhost FF ARENA (dijalankan oleh ..\zz_setup.bat selepas migrate --seed).
 * Semua nama, emel, telefon dan sekolah adalah rekaan.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__.'/vendor/autoload.php';
$app = require __DIR__.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Enums\PaymentStatus;
use App\Enums\Role;
use App\Enums\SquadStatus;
use App\Enums\TeamStatus;
use App\Models\RegistrationWindow;
use App\Models\School;
use App\Models\SquadSubmission;
use App\Models\Team;
use App\Models\Tournament;
use App\Services\Auth\AccountService;
use App\Services\CurrentTournament;

$pw = 'Demo-FFArena-2027!';
$acc = app(AccountService::class);
$out = [];

// 1) Akaun staf
$sa = $acc->createStaff(['full_name' => 'SUPER ADMIN DEMO', 'email' => 'superadmin@ffarena.test', 'phone' => '0123000001'], $pw, Role::SUPER_ADMIN);
$sa->roles()->syncWithoutDetaching([\App\Models\Role::where('name', 'ADMIN')->value('id')]);
$out[] = "Super Admin : superadmin@ffarena.test / $pw  (MFA wajib didaftar kali pertama log masuk)";
$acc->createStaff(['full_name' => 'MARSHAL DEMO', 'email' => 'marshal@ffarena.test', 'phone' => '0123000002'], $pw, Role::MARSHAL);
$out[] = "Marshal     : marshal@ffarena.test / $pw";

// 2) Buka semua tetingkap pendaftaran supaya boleh didemo hari ini
$t = Tournament::where('edition', 2027)->firstOrFail();
foreach (['TEAM', 'PLAYER', 'AMENDMENT', 'FINAL'] as $w) {
    RegistrationWindow::updateOrCreate(['tournament_id' => $t->id, 'window' => $w], ['opens_at' => now()->subDay(), 'closes_at' => now()->addMonths(2)]);
}
app(CurrentTournament::class)->forget();

// 3) Sekolah dummy
$sekolah = [];
foreach ([['SMK CONTOH BANDAR BARU', 'SMK'], ['SEKOLAH BERASRAMA PENUH DEMO', 'SBP'], ['MRSM UJIAN', 'MRSM'], ['SMK TAMAN REKAAN', 'SMK'], ['SEKOLAH SAMPEL JAYA', 'OTHER']] as [$n, $c]) {
    $sekolah[] = School::firstOrCreate(['name_normalized' => School::normalizeName($n)], ['name' => $n, 'category' => $c, 'is_active' => true]);
}

// 4) Kapten + pasukan dummy
$pasukan = [['KAPTEN DEMO', 'kapten@ffarena.test', '0123000010', 'HARIMAU DEMO FC', TeamStatus::APPROVED, PaymentStatus::VERIFIED],
            ['KAPTEN DUA', 'kapten2@ffarena.test', '0123000011', 'HELANG UJIAN FC', TeamStatus::APPROVED, PaymentStatus::VERIFIED],
            ['KAPTEN TIGA', 'kapten3@ffarena.test', '0123000012', 'SERIGALA SAMPEL', TeamStatus::APPROVED, PaymentStatus::VERIFIED],
            ['KAPTEN EMPAT', 'kapten4@ffarena.test', '0123000013', 'PANTHER REKAAN', TeamStatus::APPROVED, PaymentStatus::VERIFIED]];
foreach ($pasukan as $i => [$nama, $emel, $tel, $tn, $st, $ps]) {
    try {
        $cap = $acc->registerCaptain(['full_name' => $nama, 'email' => $emel, 'phone' => $tel], $pw);
        $cap = $cap ?? $acc->findByEmail($emel);
        $cap->forceFill(['email_verified_at' => now()])->save();
        $team = new Team;
        $team->forceFill([
            'tournament_id' => $t->id,
            'code' => 'FF27-T-'.str_pad((string) (101 + $i), 4, '0', STR_PAD_LEFT),
            'captain_user_id' => $cap->id,
            'name' => $tn,
            'name_normalized' => preg_replace('/[^A-Z0-9]/', '', $tn),
            'school_id' => $sekolah[$i]->id,
            'status' => $st,
            'payment_status' => $ps,
            'verified_amount_cents' => 30000,
            'logo_path' => 'logos/demo.png',
            'approved_at' => now(),
        ])->save();
        $s = new SquadSubmission;
        $s->forceFill(['team_id' => $team->id, 'status' => SquadStatus::NOT_STARTED])->save();
        $out[] = sprintf('Kapten      : %s / %s  (pasukan %s)', $emel, $pw, $tn);
    } catch (\Throwable $e) {
        fwrite(STDERR, "Amaran: pasukan dummy '$tn' tidak dapat dicipta: ".$e->getMessage()."\n");
    }
}

$info = "FF ARENA - akaun DEMO (data dummy)\nLaman: http://127.0.0.1:8002\n\n".implode("\n", $out)."\n\nEmel sistem (pengesahan, reset) ditulis dalam storage\\logs\\laravel-*.log\n";
file_put_contents(dirname(__DIR__).'/zz_LOGIN-INFO.txt', $info);
echo $info;
