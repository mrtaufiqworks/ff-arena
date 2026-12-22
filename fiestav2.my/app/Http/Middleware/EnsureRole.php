<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** Server-side role gate: usage role:ADMIN,SUPER_ADMIN */
class EnsureRole
{
    public function handle(Request $request, Closure $next, string ...$roles)
    {
        $user = $request->user();
        if (! $user || ! $user->hasRole(...$roles)) {
            app(\App\Services\AuditLogger::class)->security('ACCESS_DENIED', $user?->id, ['path' => $request->path()]);
            abort(403);
        }

        return $next($request);
    }
}
