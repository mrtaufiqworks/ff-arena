<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class TurnstileTest extends TestCase
{
    private function enable(string $hostname = ''): void
    {
        config(['ffarena.turnstile.site_key' => '0x4AAAATESTSITEKEY', 'ffarena.turnstile.secret_key' => '0x4AAAATESTSECRET', 'ffarena.turnstile.hostname' => $hostname]);
    }

    private function registerCaptain(): void
    {
        Mail::fake();
        $this->post(route('register'), [
            'full_name' => 'Ahmad Ali', 'email' => 'cap@example.test', 'phone' => '012-3456789',
            'password' => 'Secret12345', 'password_confirmation' => 'Secret12345', 'consent' => '1',
        ]);
        User::first()->forceFill(['email_verified_at' => now()])->save();
    }

    #[Test] public function off_when_keys_are_missing_and_forms_work_as_before(): void
    {
        Http::fake();
        $res = $this->get(route('login'))->assertOk()->assertDontSee('cf-turnstile', false);
        $this->assertStringNotContainsString('challenges.cloudflare.com', $res->headers->get('Content-Security-Policy'));
        $this->registerCaptain();
        $this->post(route('login'), ['email' => 'cap@example.test', 'password' => 'Secret12345'])->assertRedirect(route('portal'));
        Http::assertNothingSent();
    }

    #[Test] public function widget_and_csp_appear_on_the_three_forms_when_enabled(): void
    {
        $this->enable();
        foreach (['login', 'register', 'password.request'] as $r) {
            $res = $this->get(route($r))->assertOk()->assertSee('data-sitekey="0x4AAAATESTSITEKEY"', false)
                ->assertSee('challenges.cloudflare.com/turnstile/v0/api.js', false)->assertDontSee('0x4AAAATESTSECRET');
            $csp = $res->headers->get('Content-Security-Policy');
            $this->assertStringContainsString('frame-src \'self\' https://challenges.cloudflare.com', $csp);
            $this->assertMatchesRegularExpression("/script-src 'self' 'nonce-[^']+' https:\\/\\/challenges\\.cloudflare\\.com/", $csp);
        }
    }

    #[Test] public function login_without_or_with_a_bad_token_is_refused(): void
    {
        $this->registerCaptain();
        $this->enable();
        Http::fake(['challenges.cloudflare.com/*' => Http::response(['success' => false, 'error-codes' => ['invalid-input-response']])]);
        $this->post(route('login'), ['email' => 'cap@example.test', 'password' => 'Secret12345'])
            ->assertSessionHasErrors(['turnstile' => __('auth.turnstile_failed')]);
        Http::assertNothingSent();
        $this->post(route('login'), ['email' => 'cap@example.test', 'password' => 'Secret12345', 'cf-turnstile-response' => 'bad'])
            ->assertSessionHasErrors('turnstile');
        $this->assertGuest();
    }

    #[Test] public function login_with_a_valid_token_succeeds_and_secret_is_sent_server_side(): void
    {
        $this->registerCaptain();
        $this->enable('fiestav2.my');
        Http::fake(['challenges.cloudflare.com/*' => Http::response(['success' => true, 'hostname' => 'fiestav2.my'])]);
        $this->post(route('login'), ['email' => 'cap@example.test', 'password' => 'Secret12345', 'cf-turnstile-response' => 'good-token'])
            ->assertRedirect(route('portal'));
        Http::assertSent(fn ($req) => $req['secret'] === '0x4AAAATESTSECRET' && $req['response'] === 'good-token');
    }

    #[Test] public function token_for_another_hostname_is_refused(): void
    {
        $this->registerCaptain();
        $this->enable('fiestav2.my');
        Http::fake(['challenges.cloudflare.com/*' => Http::response(['success' => true, 'hostname' => 'evil.example'])]);
        $this->post(route('login'), ['email' => 'cap@example.test', 'password' => 'Secret12345', 'cf-turnstile-response' => 't'])
            ->assertSessionHasErrors('turnstile');
        $this->assertGuest();
    }

    #[Test] public function cloudflare_unreachable_fails_closed(): void
    {
        $this->enable();
        Http::fake(fn () => throw new \Illuminate\Http\Client\ConnectionException('down'));
        $this->post(route('password.email'), ['email' => 'x@example.test', 'cf-turnstile-response' => 't'])
            ->assertSessionHasErrors('turnstile');
        $this->post(route('register'), ['full_name' => 'A', 'email' => 'y@example.test', 'cf-turnstile-response' => 't'])
            ->assertSessionHasErrors('turnstile');
        $this->assertSame(0, User::count());
    }
}
