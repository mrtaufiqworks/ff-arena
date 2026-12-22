<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class PortalController extends Controller
{
    public function __invoke(Request $request)
    {
        $u = $request->user();

        return match (true) {
            $u->hasRole('SUPER_ADMIN', 'ADMIN') => redirect()->route('admin.dashboard'),
            $u->hasRole('MARSHAL') => redirect()->route('marshal.dashboard'),
            default => redirect()->route('captain.dashboard'),
        };
    }
}
