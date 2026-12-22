<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\Auth\AccountService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class PasswordController extends Controller
{
    public function forgot()
    {
        return view('auth.forgot-password');
    }

    public function sendLink(Request $request, AccountService $accounts)
    {
        $request->validate(['email' => 'required|string|max:254']);
        $accounts->requestPasswordReset($request->input('email'));

        return back()->with('status', __('auth.reset_link_generic'));
    }

    public function resetForm(string $token)
    {
        return view('auth.reset-password', ['token' => $token]);
    }

    public function reset(Request $request, AccountService $accounts)
    {
        $request->validate([
            'token' => 'required|string|max:100',
            'password' => ['required', 'confirmed', 'max:200', Password::min(10)->letters()->numbers()],
        ]);
        if (! $accounts->resetPassword($request->input('token'), $request->input('password'))) {
            return back()->withErrors(['password' => __('auth.token_invalid')]);
        }

        return redirect()->route('login')->with('status', __('auth.password_reset_done'));
    }

    public function change(Request $request, AccountService $accounts)
    {
        $user = $request->user();
        $request->validate([
            'current_password' => 'required|string',
            'password' => ['required', 'confirmed', 'max:200', $user->requiresMfa() ? Password::min(12)->mixedCase()->numbers()->symbols() : Password::min(10)->letters()->numbers()],
        ]);
        if (! Hash::check($request->input('current_password'), $user->password)) {
            return back()->withErrors(['current_password' => __('auth.password')]);
        }
        $accounts->setPassword($user, $request->input('password'));
        $request->session()->regenerate();
        $request->session()->put('ff_session_version', $user->fresh()->session_version);

        return back()->with('status', __('auth.password_changed'));
    }
}
