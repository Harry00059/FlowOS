<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Helpers\FlowOsInternalApiResponse;
use App\Models\Employee;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class VerifyFlowOSInternalApi
{
    public function handle(Request $request, Closure $next): Response
    {
        $expected = config('services.flowos.internal_api_token');
        if (! is_string($expected) || $expected === '') {
            return FlowOsInternalApiResponse::error('Internal API is not configured.', 503);
        }

        $token = $request->bearerToken();
        if (! is_string($token) || $token === '' || ! hash_equals($expected, $token)) {
            return FlowOsInternalApiResponse::error('Unauthorized.', 401);
        }

        $rawHeader = $request->header('X-FlowOS-Employee-Id');
        if ($rawHeader === null || $rawHeader === '') {
            return FlowOsInternalApiResponse::error('X-FlowOS-Employee-Id header is required.', 403);
        }

        $employeeId = (int) $rawHeader;
        if ($employeeId < 1) {
            return FlowOsInternalApiResponse::error('Invalid X-FlowOS-Employee-Id.', 403);
        }

        $employee = Employee::query()->find($employeeId);
        if ($employee === null) {
            return FlowOsInternalApiResponse::error('Employee not found.', 404);
        }

        $request->setUserResolver(static fn () => $employee);

        return $next($request);
    }
}
