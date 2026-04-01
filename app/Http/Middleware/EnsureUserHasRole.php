<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserHasRole
{
    /**
     * Restrict route to authenticated users whose role is in the list.
     *
     * Laravel splits comma-separated middleware arguments into separate parameters, so
     * role:admin,employee invokes handle(..., 'admin', 'employee'), not a single string.
     *
     * @param  Closure(Request): (Response)  $next
     * @param  string  ...$roles
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if ($user === null) {
            return redirect()->route('login');
        }

        $allowed = array_values(array_filter(array_map('trim', $roles)));

        if ($allowed === []) {
            return $next($request);
        }

        // Normalize: DB values may not match exact casing (e.g. "Employee" vs "employee").
        $userRole = strtolower(trim((string) ($user->role ?? '')));
        $allowedLower = array_map(static fn (string $r) => strtolower(trim($r)), $allowed);

        if ($userRole === '' || ! in_array($userRole, $allowedLower, true)) {
            abort(Response::HTTP_FORBIDDEN);
        }

        return $next($request);
    }
}
