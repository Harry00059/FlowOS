<?php

namespace App\Http\Middleware;

use App\Models\Employee;
use App\Support\LegacyEmployeeSession;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * After Laravel resolves the user (including via native remember-me), populate legacy session keys
 * when the session is new or missing them (e.g. browser reopened with remember cookie only).
 */
class EnsureLegacyEmployeeSession
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! Auth::check()) {
            return $next($request);
        }

        if ($request->session()->has('employee_id')) {
            return $next($request);
        }

        /** @var Employee $user */
        $user = Auth::user();
        LegacyEmployeeSession::apply($request, $user, false);

        return $next($request);
    }
}
