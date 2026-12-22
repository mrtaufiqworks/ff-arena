<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class AccountController extends Controller
{
    public function show(Request $request)
    {
        $u = $request->user();

        return view('account.show', ['user' => $u, 'notifications' => $u->notifications()->latest()->limit(20)->get()]);
    }

    public function markNotificationsRead(Request $request)
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return back();
    }
}
