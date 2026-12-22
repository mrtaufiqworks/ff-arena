<?php

use App\Exceptions\BusinessRuleException;
use App\Http\Middleware\AccountGuard;
use App\Http\Middleware\EnsurePermission;
use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\RequireRecentAuth;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetLocale;
use App\Http\Middleware\VerifyTurnstile;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

$app = Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(prepend: [SecurityHeaders::class], append: [SetLocale::class, AccountGuard::class]);
        $middleware->alias([
            'role' => EnsureRole::class,
            'permission' => EnsurePermission::class,
            'reauth' => RequireRecentAuth::class,
            'turnstile' => VerifyTurnstile::class,
        ]);
        $middleware->encryptCookies(except: ['ff_theme']);
        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn () => route('portal'));
        // Trusted reverse proxies come from config/trustedproxy.php (FF_TRUSTED_PROXIES), read per request.
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontReport([BusinessRuleException::class]);
        $exceptions->render(function (BusinessRuleException $e, Request $request) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $e->getMessage(), 'errors' => [$e->field => [$e->getMessage()]]], 422);
            }

            return back()->withInput($request->except(['password', 'password_confirmation', 'mykad', 'photo', 'certificate', 'logo', 'receipt']))
                ->withErrors([$e->field => $e->getMessage()]);
        });
        $exceptions->dontFlash(['password', 'password_confirmation', 'current_password', 'mykad', 'code']);
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => $request->is('api/*') || $request->expectsJson());
    })->create();

/*
 * Split hosting layout (project outside the web root, public files in the domain folder):
 * a one-line file ".public_path" in the project root holds the absolute path of the public folder.
 * Read here, before configuration loads, so web requests, artisan, cron and `config:cache`
 * all agree on where logos, build assets and the PWA files live.
 */
$publicMarker = dirname(__DIR__).'/.public_path';
if (is_file($publicMarker) && ($publicDir = trim((string) file_get_contents($publicMarker))) !== '' && is_dir($publicDir)) {
    $app->usePublicPath(rtrim($publicDir, '/'));
}

return $app;
