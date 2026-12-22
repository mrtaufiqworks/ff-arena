<?php

namespace Database\Seeders;

use App\Models\RegistrationWindow;
use App\Models\Tournament;
use App\Models\TournamentSetting;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

/**
 * Initial FUTSAL FIESTA 2027 configuration from the organiser's brief.
 * Every value is editable later in Admin Portal → Tournament Settings.
 * Registration window dates are PLACEHOLDERS: the Admin sets the real dates in Tournament Settings.
 */
class TournamentSeeder extends Seeder
{
    public function run(): void
    {
        $t = Tournament::firstOrNew(['edition' => 2027]);
        $t->fill([
            'name' => 'FUTSAL FIESTA 2027',
            'code_prefix' => 'FF27',
            'venue' => 'Arena@BBST, Sepang, Malaysia',
            'tournament_date' => '2027-06-05',
            'start_time' => '07:00',
            'end_time' => '18:00',
            'timezone' => 'Asia/Kuala_Lumpur',
            'currency' => 'MYR',
            'fee_cents' => 30000,
            'min_players' => 6,
            'max_players' => 10,
            'max_imports' => 3,
            'min_matchday_attendance' => 5,
            'alumni_birth_year' => 2005,
            'earliest_import_birth_year' => 2005,
            'max_teams' => 32,
            'waitlist_enabled' => true,
            'allow_multiple_teams_per_school' => false,
            'team_name_max_length' => 40,
            'player_email_verification' => false,
        ]);
        $t->forceFill(['is_active' => true, 'status' => 'SETUP'])->save();

        // Edition policies (defaults in App\Support\PolicyDefaults; editable by Admin).
        foreach (\App\Support\PolicyDefaults::VALUES as $k => $v) {
            TournamentSetting::firstOrCreate(['tournament_id' => $t->id, 'key' => $k], ['value' => json_encode($v)]);
        }

        $tz = 'Asia/Kuala_Lumpur';
        $windows = [
            'TEAM' => ['2027-01-01 00:00', '2027-03-31 23:59'],
            'PLAYER' => ['2027-02-01 00:00', '2027-04-30 23:59'],
            'AMENDMENT' => ['2027-05-01 00:00', '2027-05-15 23:59'],
            'FINAL' => ['2027-05-16 00:00', '2027-05-25 23:59'],
        ];
        foreach ($windows as $w => [$o, $c]) {
            RegistrationWindow::firstOrCreate(['tournament_id' => $t->id, 'window' => $w], [
                'opens_at' => CarbonImmutable::parse($o, $tz)->utc(),
                'closes_at' => CarbonImmutable::parse($c, $tz)->utc(),
            ]);
        }
    }
}
