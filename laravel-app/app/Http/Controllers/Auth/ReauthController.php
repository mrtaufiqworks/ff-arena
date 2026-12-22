<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\Auth\MfaService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

/** Step-up confirmation before sensitive actions (viewing private data, exports, security changes). */
class ReauthController extends Controller
{
    public function show()
    {
        return view('auth.reauth');
    }

    public function confirm(Request $request, MfaService $mfa)
    {
        $request->validate(['password' => 'required|string', 'code' => 'nullable|string|max:20']);
        $user = $request->user();
        $ok = Hash::check($request->input('password'), $user->password)
            && (! $user->mfaEnabled() || $mfa->verifyForUser($user, (string) $request->input('code')));
        if (! $ok) {
            return back()->withErrors(['password' => __('auth.reauth_failed')]);
        }
        $request->session()->put('ff_reauth_at', time());

        return redirect()->intended(route('portal'));
    }
}
