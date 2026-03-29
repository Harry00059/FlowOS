<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class LogRequestTiming
{
    public function handle(Request $request, Closure $next): Response
    {
        $start = hrtime(true);
        /** @var Response $response */
        $response = $next($request);
        $durationMs = (hrtime(true) - $start) / 1_000_000;

        if ($durationMs >= (float) config('observability.request_slow_ms', 800)) {
            Log::channel('performance')->warning('slow_request', [
                'method' => $request->method(),
                'path' => $request->path(),
                'status' => $response->getStatusCode(),
                'duration_ms' => round($durationMs, 2),
                'memory_mb' => round(memory_get_peak_usage(true) / 1048576, 2),
            ]);
        }

        return $response;
    }
}
