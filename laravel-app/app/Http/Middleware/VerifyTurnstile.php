<?php

namespace App\Http\Middleware;

use App\Services\Security\Turnstile;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Rejects a public form post whose Cloudflare Turnstile token does not verify. */
class VerifyTurnstile
{
    public function __construct(private Turnstile $turnstile) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (Turnstile::enabled() && ! $this->turnstile->verify($request->input('cf-turnstile-response'), $request->ip())) {
            if ($request->expectsJson()) {
                return response()->json(['message' => __('auth.turnstile_failed'), 'errors' => ['turnstile' => [__('auth.turnstile_failed')]]], 422);
            }

            return back()
                ->withInput($request->except(['password', 'password_confirmation', 'cf-turnstile-response']))
                ->withErrors(['turnstile' => __('auth.turnstile_failed')]);
        }

        return $next($request);
    }
}
