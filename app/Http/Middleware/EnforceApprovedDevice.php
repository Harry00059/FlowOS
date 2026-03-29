<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Employee;
use App\Services\Security\LoginRiskService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnforceApprovedDevice
{
    public function __construct(private readonly LoginRiskService $riskService) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user instanceof Employee && ! $this->riskService->isApprovedSession($user, $request)) {
            auth()->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->with('error', 'Session blocked: unapproved device/IP.');
        }

        return $next($request);
    }
}
