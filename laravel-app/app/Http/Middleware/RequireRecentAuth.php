<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** Re-authentication for sensitive operations (spec §26.2). */
class RequireRecentAuth
{
    public function handle(Request $request, Closure $next)
    {
        $at = (int) $request->session()->get('ff_reauth_at', 0);
        if (time() - $at > config('ffarena.reauth_minutes') * 60) {
            $request->session()->put('url.intended', $request->fullUrl());

            return redirect()->route('reauth.show');
        }

        return $next($request);
    }
}
