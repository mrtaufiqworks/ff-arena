<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use App\Services\Auth\MfaService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class MfaController extends Controller
{
    public function setup(Request $request, MfaService $mfa)
    {
        $user = $request->user();
        if ($user->mfaEnabled()) {
            return redirect()->route('portal');
        }
        $secret = $request->session()->get('ff_mfa_pending') ?? $mfa->newSecret();
        $request->session()->put('ff_mfa_pending', $secret);

        return view('auth.mfa-setup', ['qr' => $mfa->qrSvg($user, $secret), 'secret' => $secret]);
    }

    public function enable(Request $request, MfaService $mfa)
    {
        $request->validate(['code' => 'required|string|max:10']);
        $secret = $request->session()->get('ff_mfa_pending');
        $step = $secret ? $mfa->verifyCode($secret, $request->input('code')) : false;
        if ($step === false) {
            return back()->withErrors(['code' => __('auth.mfa_invalid')]);
        }
        $codes = $mfa->enable($request->user(), $secret);
        $request->user()->forceFill(['mfa_last_used_step' => $step])->save(); // the enrolment code cannot be replayed
        $request->session()->forget('ff_mfa_pending');
        $request->session()->put('ff_mfa_passed', true);
        $request->session()->regenerate();

        return view('auth.mfa-recovery', ['codes' => $codes]);
    }

    public function challenge()
    {
        return view('auth.mfa-challenge');
    }

    public function verify(Request $request, MfaService $mfa, AuditLogger $audit)
    {
        $request->validate(['code' => 'required|string|max:20']);
        if (! $mfa->verifyForUser($request->user(), $request->input('code'))) {
            $audit->security('MFA_FAILED', $request->user()->id);

            return back()->withErrors(['code' => __('auth.mfa_invalid')]);
        }
        $request->session()->put('ff_mfa_passed', true);
        $request->session()->regenerate();

        return redirect()->intended(route('portal'));
    }

    public function disable(Request $request, MfaService $mfa)
    {
        $user = $request->user();
        if ($user->requiresMfa()) {
            return back()->with('error', __('auth.mfa_required_for_role'));
        }
        $request->validate(['current_password' => 'required|string']);
        if (! Hash::check($request->input('current_password'), $user->password)) {
            return back()->withErrors(['current_password' => __('auth.password')]);
        }
        $mfa->disable($user);

        return back()->with('status', __('auth.mfa_disabled'));
    }

    /** Captains may opt in to MFA from My Account. */
    public function optIn(Request $request)
    {
        return redirect()->route('mfa.setup');
    }
}
