<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class EnsurePermission
{
    public function handle(Request $request, Closure $next, string $permission)
    {
        if (! $request->user()?->hasPermission($permission)) {
            app(\App\Services\AuditLogger::class)->security('PERMISSION_DENIED', $request->user()?->id, ['permission' => $permission]);
            abort(403);
        }

        return $next($request);
    }
}
