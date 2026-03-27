<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * GC/CCTV workflows require session flag for employees (see LegacyEmployeeSession).
 */
class EnsureCctvAccess
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null) {
            return redirect()->route('login');
        }

        $role = strtolower(trim((string) ($user->role ?? '')));
        if ($role === 'employee' && empty(session('can_cctv'))) {
            abort(Response::HTTP_FORBIDDEN);
        }

        return $next($request);
    }
}
