<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Enforces: active account, session version (revocation after password change
 * or admin revoke), inactivity timeout, verified email for Captains, and the
 * MFA requirement for Admin / Super Admin (spec §7, §26.2).
 */
class AccountGuard
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        if (! $user) {
            return $next($request);
        }
        $s = $request->session();
        $idle = config('ffarena.session_idle_minutes') * 60;
        $last = (int) $s->get('ff_last_activity', time());
        if (! $user->isActive() || (int) $s->get('ff_session_version') !== (int) $user->session_version || (time() - $last) > $idle) {
            Auth::logout();
            $s->invalidate();
            $s->regenerateToken();

            return redirect()->route('login')->with('status', __('auth.session_ended'));
        }
        $s->put('ff_last_activity', time());

        if ($user->hasRole('CAPTAIN') && ! $user->hasVerifiedEmail() && ! $request->routeIs('verification.*', 'logout', 'locale.*', 'theme.*')) {
            return redirect()->route('verification.notice');
        }

        if ($user->requiresMfa() && ! $request->routeIs('mfa.*', 'logout', 'locale.*', 'theme.*')) {
            if (! $user->mfaEnabled()) {
                return redirect()->route('mfa.setup');
            }
            if (! $s->get('ff_mfa_passed')) {
                return redirect()->route('mfa.challenge');
            }
        } elseif ($user->mfaEnabled() && ! $s->get('ff_mfa_passed') && ! $request->routeIs('mfa.*', 'logout', 'locale.*', 'theme.*')) {
            return redirect()->route('mfa.challenge');
        }

        return $next($request);
    }
}
