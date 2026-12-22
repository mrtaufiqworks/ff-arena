<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * HTTP security headers (spec §26.4). Scripts are served from 'self' with a
 * per-request nonce; inline event handlers are not used anywhere.
 * camera=(self) keeps the QR scanner working while blocking third parties.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $nonce = base64_encode(random_bytes(16));
        Vite::useCspNonce($nonce);
        $request->attributes->set('csp_nonce', $nonce);
        $request->attributes->set('correlation_id', $request->headers->get('X-Request-Id') ?: bin2hex(random_bytes(8)));

        /** @var Response $response */
        $response = $next($request);
        $h = $response->headers;
        $dev = app()->environment('local') ? ' http://localhost:5173 ws://localhost:5173' : '';
        $ts = \App\Services\Security\Turnstile::enabled() ? ' '.\App\Services\Security\Turnstile::HOST : '';
        $h->set('Content-Security-Policy', implode('; ', [
            "default-src 'self'",
            "script-src 'self' 'nonce-{$nonce}'".$ts.$dev,
            "frame-src 'self'".$ts,
            "style-src 'self' 'unsafe-inline'".$dev,
            "img-src 'self' data: blob:",
            "font-src 'self'",
            "connect-src 'self'".$dev,
            "media-src 'self' blob:",
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'none'",
        ]));
        $h->set('X-Content-Type-Options', 'nosniff');
        $h->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $h->set('Permissions-Policy', 'camera=(self), microphone=(), geolocation=(), payment=(), usb=()');
        $h->set('X-Frame-Options', 'DENY');
        $h->set('Cross-Origin-Opener-Policy', 'same-origin');
        $h->set('X-Request-Id', $request->attributes->get('correlation_id'));
        if (config('ffarena.hsts') && $request->isSecure()) {
            $h->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }
        if ($request->user()) {
            // Authenticated pages may contain private data: never cache.
            $h->set('Cache-Control', 'no-store, private');
            $h->set('Pragma', 'no-cache');
        }
        $h->remove('X-Powered-By');

        return $response;
    }
}
