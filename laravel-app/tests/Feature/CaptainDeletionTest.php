<?php

namespace Tests\Feature;

use App\Enums\Role as RoleEnum;
use App\Models\PaymentReceipt;
use App\Models\Player;
use App\Models\PrivateDocument;
use App\Models\Team;
use App\Models\User;
use App\Services\Crypto\Fingerprinter;
use App\Services\Privacy\CaptainDeletionService;
use App\Services\Registration\PaymentService;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class CaptainDeletionTest extends TestCase
{
    private function captainWithData(): array
    {
        $captain = $this->makeUser(RoleEnum::CAPTAIN, ['email_fp' => app(Fingerprinter::class)->email(\App\Services\Normalizers\EmailNormalizer::lookupKey('test.captain@example.com'))]);
        $this->sheets()->rows['PRIVATE_USERS'][$captain->id] = ['x'];
        $team = $this->lockedTeam(6, null, 'DELETE ME FC');
        // lockedTeam() makes its own captain: hand the team to ours.
        $team->forceFill(['captain_user_id' => $captain->id])->save();
        $receipt = app(PaymentService::class)->upload($team->fresh(), $captain, $this->pdf('r.pdf'), '300', 'TXN-DEL-1', 'TEST PAYER');

        return [$captain->fresh(), $team->fresh(), $receipt];
    }

    #[Test] public function dry_run_lists_everything_and_deletes_nothing(): void
    {
        [$captain, $team] = $this->captainWithData();
        $this->artisan('ffarena:delete-captain', ['email' => ' Test.Captain@Example.com '])
            ->expectsOutputToContain('DELETE ME FC')->expectsOutputToContain('Dry run only')->assertSuccessful();
        $this->assertNotNull(User::find($captain->id));
        $this->assertSame(6, Player::where('team_id', $team->id)->count());
    }

    #[Test] public function force_deletes_account_team_players_receipts_cards_and_private_files(): void
    {
        [$captain, $team, $receipt] = $this->captainWithData();
        $playerIds = Player::where('team_id', $team->id)->pluck('id')->all();
        $docCount = PrivateDocument::count();
        $this->assertGreaterThan(0, count($this->docsVault()->files));
        $this->assertNotEmpty(array_intersect($playerIds, array_keys($this->sheets()->rows['PRIVATE_PLAYERS'] ?? [])));
        $this->assertGreaterThan(0, DB::table('player_cards')->whereIn('player_id', $playerIds)->count());

        $this->artisan('ffarena:delete-captain', ['email' => 'test.captain@example.com', '--force' => true])
            ->expectsConfirmation('Permanently delete everything listed above? This cannot be undone.', 'yes')
            ->assertSuccessful();

        $this->assertNull(User::find($captain->id));
        $this->assertNull(Team::find($team->id));
        $this->assertSame(0, Player::whereIn('id', $playerIds)->count());
        $this->assertNull(PaymentReceipt::find($receipt->id));
        $this->assertSame(0, DB::table('player_cards')->whereIn('player_id', $playerIds)->count());
        $this->assertSame(0, DB::table('squad_submissions')->where('team_id', $team->id)->count());
        $this->assertLessThan($docCount, PrivateDocument::count());
        $this->assertSame([], array_intersect($playerIds, array_keys($this->sheets()->rows['PRIVATE_PLAYERS'] ?? [])));
        $this->assertArrayNotHasKey($captain->id, $this->sheets()->rows['PRIVATE_USERS'] ?? []);
        $this->assertArrayNotHasKey($receipt->id, $this->sheets()->rows['PRIVATE_PAYMENTS'] ?? []);
        $this->assertSame(0, PrivateDocument::whereIn('owner_id', $playerIds)->count());
        $this->assertSame(0, DB::table('integration_jobs')->whereIn('entity_id', $playerIds)->count());
        $this->assertTrue(DB::table('audit_logs')->where('action', 'privacy.captain_deleted')->exists());
        // Running again finds nothing and fails cleanly.
        $this->artisan('ffarena:delete-captain', ['email' => 'test.captain@example.com'])->assertFailed();
    }

    #[Test] public function staff_accounts_are_refused(): void
    {
        $admin = $this->makeUser(RoleEnum::ADMIN, ['email_fp' => app(Fingerprinter::class)->email(\App\Services\Normalizers\EmailNormalizer::lookupKey('staff@example.com'))]);
        $this->artisan('ffarena:delete-captain', ['email' => 'staff@example.com', '--force' => true])
            ->expectsOutputToContain('staff role')->assertFailed();
        $this->assertNotNull(User::find($admin->id));
    }

    #[Test] public function teams_already_in_the_competition_are_refused(): void
    {
        [$captain, $team] = $this->captainWithData();
        $g = new \App\Models\TournamentGroup;
        $g->forceFill(['tournament_id' => $this->tournament->id, 'name' => 'GROUP A'])->save();
        DB::table('group_teams')->insert(['tournament_group_id' => $g->id, 'team_id' => $team->id, 'created_at' => now(), 'updated_at' => now()]);
        $plan = app(CaptainDeletionService::class)->plan($captain);
        $this->assertNotEmpty($plan['blockers']);
        $this->expectException(\RuntimeException::class);
        app(CaptainDeletionService::class)->delete($captain);
    }
}
