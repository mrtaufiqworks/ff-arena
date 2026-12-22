<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\Auth\AccountService;
use App\Services\Vault\PrivateDataStore;
use Illuminate\Http\Request;

class VerificationController extends Controller
{
    public function notice(Request $request)
    {
        return $request->user()?->hasVerifiedEmail() ? redirect()->route('portal') : view('auth.verify-notice');
    }

    public function verify(string $token, AccountService $accounts)
    {
        $ok = $accounts->verifyEmail($token);

        return redirect()->route(auth()->check() ? 'portal' : 'login')
            ->with($ok ? 'status' : 'error', $ok ? __('auth.email_verified') : __('auth.token_invalid'));
    }

    public function resend(Request $request, AccountService $accounts)
    {
        $user = $request->user();
        if (! $user->hasVerifiedEmail()) {
            $email = app(PrivateDataStore::class)->get('PRIVATE_USERS', $user->id)['email'] ?? null;
            if ($email) {
                $accounts->sendVerification($user, $email);
            } else {
                return back()->with('error', __('errors.private_data_unavailable'));
            }
        }

        return back()->with('status', __('auth.verification_sent'));
    }
}
