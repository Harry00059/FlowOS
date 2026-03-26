<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class CheckIdleTimeout
{
    private const SESSION_LAST_ACTIVITY = 'last_activity';

    /**
     * Enforce idle timeout using last_activity (throttled writes), matching legacy guard behavior.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! Auth::check()) {
            return $next($request);
        }

        $timeout = (int) config('session.idle_timeout', 3600);
        $refresh = (int) config('session.idle_activity_refresh', 90);
        $now = time();

        if (! $request->session()->has(self::SESSION_LAST_ACTIVITY)) {
            $request->session()->put(self::SESSION_LAST_ACTIVITY, $now);

            return $next($request);
        }

        $last = (int) $request->session()->get(self::SESSION_LAST_ACTIVITY);

        if (($now - $last) > $timeout) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login', ['reason' => 'timeout']);
        }

        if (($now - $last) >= $refresh) {
            $request->session()->put(self::SESSION_LAST_ACTIVITY, $now);
        }

        return $next($request);
    }
}
