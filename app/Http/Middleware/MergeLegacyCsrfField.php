<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Legacy forms send {@code csrf_token}; Laravel expects {@code _token} for CSRF verification.
 */
final class MergeLegacyCsrfField
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->has('_token') && $request->has('csrf_token')) {
            $request->merge(['_token' => (string) $request->input('csrf_token')]);
        }

        return $next($request);
    }
}
