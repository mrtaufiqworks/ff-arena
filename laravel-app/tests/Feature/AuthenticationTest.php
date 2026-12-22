<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Mail\AccountMail;
use App\Models\AuthToken;
use App\Models\User;
use App\Services\Auth\AccountService;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\Test;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    private function register(string $email = 'captain@example.test')
    {
        return $this->post(route('register'), [
            'full_name' => 'Ahmad @ Ali', 'email' => $email, 'phone' => '012-3456789',
            'password' => 'Secret12345', 'password_confirmation' => 'Secret12345', 'consent' => '1',
        ]);
    }

    #[Test] public function captain_registration_stores_no_raw_email_and_sends_verification(): void
    {
        Mail::fake();
        $this->register()->assertRedirect(route('login'));
        $u = User::first();
        $this->assertTrue($u->hasRole('CAPTAIN'));
        $this->assertNull($u->email_verified_at);
        $this->assertStringNotContainsString('captain@example.test', json_encode($u->getAttributes()));
        $this->assertSame('SYNCED', $u->private_sync_status);
        Mail::assertSent(AccountMail::class, fn ($m) => $m->template === 'verify_email');
    }

    #[Test] public function registration_does_not_reveal_existing_accounts(): void
    {
        Mail::fake();
        $first = $this->register();
        $second = $this->register();
        $this->assertSame($first->getSession()->get('status'), $second->getSession()->get('status'));
        $this->assertSame(1, User::count());
        Mail::assertSent(AccountMail::class, fn ($m) => $m->template === 'already_registered');
    }

    #[Test] public function login_uses_email_fingerprint_and_generic_errors(): void
    {
        Mail::fake();
        $this->register();
        $this->post(route('login'), ['email' => 'nobody@example.test', 'password' => 'x'])->assertSessionHasErrors(['email' => __('auth.failed')]);
        $this->post(route('login'), ['email' => 'CAPTAIN@example.test', 'password' => 'wrong'])->assertSessionHasErrors(['email' => __('auth.failed')]);
        $this->post(route('login'), ['email' => 'captain@EXAMPLE.test', 'password' => 'Secret12345'])->assertRedirect(route('portal'));
        $this->assertAuthenticated();
    }

    #[Test] public function unverified_captain_is_held_at_verification(): void
    {
        Mail::fake();
        $this->register();
        $this->post(route('login'), ['email' => 'captain@example.test', 'password' => 'Secret12345']);
        $this->get(route('captain.dashboard'))->assertRedirect(route('verification.notice'));
    }

    #[Test] public function email_verification_token_is_single_use(): void
    {
        $u = $this->makeUser(Role::CAPTAIN, ['email_verified_at' => null]);
        $token = app(AccountService::class)->issueToken($u, AccountService::VERIFY_EMAIL, 60);
        $this->get(route('verification.verify', $token))->assertSessionHas('status');
        $this->assertNotNull($u->fresh()->email_verified_at);
        $this->get(route('verification.verify', $token))->assertSessionHas('error');
        $this->assertSame(64, strlen(AuthToken::first()->token_hash)); // only the hash is stored
    }

    #[Test] public function password_reset_flow_revokes_sessions(): void
    {
        Mail::fake();
        $this->register();
        $u = User::first();
        $this->post(route('password.email'), ['email' => 'captain@example.test'])->assertSessionHas('status', __('auth.reset_link_generic'));
        $this->post(route('password.email'), ['email' => 'ghost@example.test'])->assertSessionHas('status', __('auth.reset_link_generic'));
        $token = app(AccountService::class)->issueToken($u, AccountService::RESET_PASSWORD, 60);
        $before = $u->session_version;
        $this->post(route('password.update'), ['token' => $token, 'password' => 'NewSecret999', 'password_confirmation' => 'NewSecret999'])->assertRedirect(route('login'));
        $this->assertGreaterThan($before, $u->fresh()->session_version);
        $this->post(route('password.update'), ['token' => $token, 'password' => 'Again123456', 'password_confirmation' => 'Again123456'])->assertSessionHasErrors('password');
    }

    #[Test] public function t060_login_is_rate_limited(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post(route('login'), ['email' => 'x@example.test', 'password' => 'bad'])->assertStatus(302);
        }
        $this->post(route('login'), ['email' => 'x@example.test', 'password' => 'bad'])->assertStatus(429);
        // A different account from the same venue IP is not blocked.
        $this->post(route('login'), ['email' => 'y@example.test', 'password' => 'bad'])->assertStatus(302);
    }

    #[Test] public function admin_must_enrol_and_pass_mfa(): void
    {
        $admin = $this->makeUser(Role::ADMIN);
        $this->actingAs($admin)->withSession(['ff_session_version' => 1, 'ff_last_activity' => time()])
            ->get(route('admin.dashboard'))->assertRedirect(route('mfa.setup'));

        $g = new Google2FA;
        $this->get(route('mfa.setup'))->assertOk();
        $secret = session('ff_mfa_pending');
        $this->post(route('mfa.enable'), ['code' => $g->getCurrentOtp($secret)])->assertOk()->assertSee(__('auth.mfa_recovery_title'));
        $this->assertTrue($admin->fresh()->mfaEnabled());
        $this->assertStringNotContainsString($secret, (string) $admin->fresh()->mfa_secret_enc);

        // New session: challenge required; replayed code rejected.
        $this->flushSession();
        $this->actingAs($admin->fresh())->withSession(['ff_session_version' => 1, 'ff_last_activity' => time()])
            ->get(route('admin.dashboard'))->assertRedirect(route('mfa.challenge'));
        $this->post(route('mfa.verify'), ['code' => $g->getCurrentOtp($secret)])->assertSessionHasErrors('code');
    }

    #[Test] public function no_public_registration_for_staff_roles(): void
    {
        Mail::fake();
        $this->post(route('register'), ['full_name' => 'X', 'email' => 'a@example.test', 'phone' => '0123456789', 'password' => 'Secret12345',
            'password_confirmation' => 'Secret12345', 'consent' => '1', 'role' => 'ADMIN']);
        $this->assertFalse(User::first()->hasRole('ADMIN'));
    }

    #[Test] public function revoked_sessions_are_logged_out(): void
    {
        $u = $this->makeUser(Role::CAPTAIN);
        $u->forceFill(['session_version' => 2])->save();
        $this->actingAs($u)->withSession(['ff_session_version' => 1, 'ff_last_activity' => time()])
            ->get(route('captain.dashboard'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    #[Test] public function idle_sessions_expire(): void
    {
        $u = $this->makeUser(Role::CAPTAIN);
        $this->actingAs($u)->withSession(['ff_session_version' => 1, 'ff_last_activity' => time() - 7200])
            ->get(route('captain.dashboard'))->assertRedirect(route('login'));
    }
}
