<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use App\Services\Auth\AccountService;
use App\Services\Vault\PrivateDataStore;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

class LoginController extends Controller
{
    public function show()
    {
        return view('auth.login');
    }

    public function login(Request $request, AccountService $accounts, AuditLogger $audit)
    {
        $data = $request->validate(['email' => 'required|string|max:254', 'password' => 'required|string|max:200']);
        $user = $accounts->findByEmail($data['email']);

        // Constant-ish work whether or not the account exists (no enumeration).
        $ok = $user ? Hash::check($data['password'], $user->password) : (Hash::make($data['password']) && false);
        if (! $user || ! $ok || ! $user->isActive()) {
            $audit->security('LOGIN_FAILED', $user?->id);

            return back()->withInput($request->only('email'))->withErrors(['email' => __('auth.failed')]);
        }

        Auth::login($user, false);
        $request->session()->regenerate(); // session fixation defence
        $request->session()->put('ff_session_version', $user->session_version);
        $request->session()->put('ff_last_activity', time());
        $request->session()->put('ff_reauth_at', time());
        $user->forceFill(['last_login_at' => now()])->save();
        if (Hash::needsRehash($user->password)) {
            $user->forceFill(['password' => $data['password']])->save();
        }
        $this->rememberDisplayName($user);
        $audit->log('auth.login', 'user', $user->id);

        return redirect()->intended(route('portal'));
    }

    public function logout(Request $request, AuditLogger $audit)
    {
        $audit->log('auth.logout', 'user', $request->user()?->id);
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home')->with('clear_caches', true);
    }

    /** Name is fetched from the vault once per session; failure falls back to the user code. */
    private function rememberDisplayName($user): void
    {
        try {
            $row = app(PrivateDataStore::class)->get('PRIVATE_USERS', $user->id);
            if ($row && $row['full_name']) {
                session(['ff_display_name' => $row['full_name'], 'ff_display_name_for' => $user->id]);
            }
        } catch (\Throwable) {
            // Vault unavailable: the portal shows the user code instead.
        }
    }
}
