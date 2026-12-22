<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\Auth\AccountService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;

/** Public registration is for Captains only (spec §7). */
class RegisterController extends Controller
{
    public function show()
    {
        return view('auth.register');
    }

    public function store(Request $request, AccountService $accounts)
    {
        $request->validate([
            'full_name' => 'required|string|max:150',
            'email' => 'required|string|max:254',
            'phone' => 'required|string|max:20',
            'password' => ['required', 'confirmed', 'max:200', Password::min(10)->letters()->numbers()],
            'consent' => 'accepted',
        ]);
        $accounts->registerCaptain($request->only('full_name', 'email', 'phone'), $request->input('password'));

        // Same response whether the email was new or already registered.
        return redirect()->route('login')->with('status', __('auth.registered_check_email'));
    }
}
