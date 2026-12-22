<?php

namespace App\Providers;

use App\Models\PaymentReceipt;
use App\Models\Player;
use App\Models\PrivateDocument;
use App\Models\Team;
use App\Policies\DocumentPolicy;
use App\Policies\PaymentReceiptPolicy;
use App\Policies\PlayerPolicy;
use App\Policies\TeamPolicy;
use App\Services\CurrentTournament;
use App\Services\Vault\DocumentVault;
use App\Services\Vault\GoogleDriveDocumentVault;
use App\Services\Vault\GoogleOAuthTokenStore;
use App\Services\Vault\GoogleServiceAccountAuth;
use App\Services\Vault\GoogleSheetsTransport;
use App\Services\Vault\LocalEncryptedDocumentVault;
use App\Services\Vault\LocalEncryptedSheetTransport;
use App\Services\Vault\PrivateDataStore;
use App\Services\Vault\SheetTransport;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use RuntimeException;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(CurrentTournament::class);

        // Prefer Argon2id when the PHP build supports it (spec §7), unless explicitly configured.
        if (! env('HASH_DRIVER') && defined('PASSWORD_ARGON2ID')) {
            config(['hashing.driver' => 'argon2id']);
        }

        // Storage architecture is selected ONLY by explicit administrator configuration (spec §4).
        $this->app->singleton(SheetTransport::class, function () {
            return match (config('ffarena.data_vault.driver')) {
                'google_sheets' => new GoogleSheetsTransport(
                    new GoogleServiceAccountAuth(config('ffarena.google.service_account_json')),
                    config('ffarena.google.spreadsheets'),
                ),
                'local_encrypted' => new LocalEncryptedSheetTransport(config('ffarena.data_vault.local_path')),
                'memory' => $this->testingOnly(fn () => new \App\Services\Vault\InMemorySheetTransport),
                default => throw new RuntimeException('Unknown FF_DATA_VAULT_DRIVER.'),
            };
        });
        $this->app->singleton(PrivateDataStore::class, fn ($app) => new PrivateDataStore($app->make(SheetTransport::class)));

        $this->app->singleton(GoogleOAuthTokenStore::class, fn () => new GoogleOAuthTokenStore(storage_path('app/private-vault/google-oauth.ffenc')));
        $this->app->singleton(DocumentVault::class, function ($app) {
            return match (config('ffarena.document_vault.driver')) {
                'google_drive' => new GoogleDriveDocumentVault($app->make(GoogleOAuthTokenStore::class), config('ffarena.google.drive_folder_id')),
                'local_encrypted' => new LocalEncryptedDocumentVault(config('ffarena.document_vault.local_path')),
                'memory' => $this->testingOnly(fn () => new \App\Services\Vault\InMemoryDocumentVault),
                default => throw new RuntimeException('Unknown FF_DOCUMENT_VAULT_DRIVER.'),
            };
        });
    }

    public function boot(): void
    {
        // Mass-assignment protection and lazy-loading discipline (spec §26.1).
        Model::preventSilentlyDiscardingAttributes(! $this->app->isProduction());

        if ($this->app->isProduction() || config('app.force_https')) {
            URL::forceScheme('https');
        }

        Gate::policy(Team::class, TeamPolicy::class);
        Gate::policy(Player::class, PlayerPolicy::class);
        Gate::policy(PrivateDocument::class, DocumentPolicy::class);
        Gate::policy(PaymentReceipt::class, PaymentReceiptPolicy::class);

        $rl = config('ffarena.rate_limits');
        // Keyed per account (or email fingerprint) AND per IP with a generous IP ceiling,
        // so a whole venue sharing one public IP is not locked out (spec §26.6).
        RateLimiter::for('login', function (Request $r) use ($rl) {
            $email = strtolower((string) $r->input('email'));

            return [
                Limit::perMinute($rl['login_per_minute'])->by('login:'.sha1($email.'|'.$r->ip())),
                Limit::perMinute($rl['login_per_minute'] * 20)->by('login-ip:'.$r->ip()),
            ];
        });
        RateLimiter::for('password-reset', fn (Request $r) => [
            Limit::perHour($rl['password_reset_per_hour'])->by('reset:'.sha1(strtolower((string) $r->input('email')))),
            Limit::perHour($rl['password_reset_per_hour'] * 20)->by('reset-ip:'.$r->ip()),
        ]);
        RateLimiter::for('verification', fn (Request $r) => Limit::perHour(6)->by('verify:'.($r->user()?->id ?? $r->ip())));
        RateLimiter::for('eligibility', fn (Request $r) => Limit::perMinute($rl['eligibility_per_minute'])->by('elig:'.$r->user()?->id));
        RateLimiter::for('uploads', fn (Request $r) => Limit::perMinute($rl['uploads_per_minute'])->by('upl:'.$r->user()?->id));
        RateLimiter::for('qr', fn (Request $r) => Limit::perMinute($rl['qr_validate_per_minute'])->by('qr:'.$r->user()?->id));
        RateLimiter::for('exports', fn (Request $r) => Limit::perHour($rl['exports_per_hour'])->by('exp:'.$r->user()?->id));
        RateLimiter::for('public', fn (Request $r) => Limit::perMinute(120)->by('pub:'.$r->ip()));
        RateLimiter::for('mfa', fn (Request $r) => Limit::perMinute(5)->by('mfa:'.($r->user()?->id ?? $r->ip())));

        View::composer('*', function ($view) {
            $view->with('cspNonce', request()->attributes->get('csp_nonce'));
        });
    }

    private function testingOnly(callable $make)
    {
        if (! $this->app->environment('testing')) {
            throw new RuntimeException('In-memory vault drivers are only permitted in automated tests.');
        }

        return $make();
    }
}
