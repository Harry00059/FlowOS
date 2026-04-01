<?php

declare(strict_types=1);

namespace App\Support\Smoke;

use App\Models\Employee;
use App\Services\Lyra\LyraInterfaceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

/**
 * Drives {@see LyraInterfaceService::handle} (Lyra → FlowChat → Kairon → Aeron → Aegis) with safe defaults for smoke runs.
 */
final class FlowOSSmokeHarness
{
    public function __construct(
        private readonly LyraInterfaceService $lyraInterface,
    ) {}

    /**
     * @return array{
     *     payload: array<string, mixed>,
     *     http_status: int,
     *     raw_body: string,
     *     throwable: ?Throwable,
     *     response: ?JsonResponse
     * }
     */
    public function runMessage(Employee $employee, string $message, string $confirmToken = ''): array
    {
        Config::set('flowchat.enabled', true);

        $rateKey = sprintf('flowchat:command:%d', (int) $employee->id);
        RateLimiter::clear($rateKey);

        $body = $confirmToken !== '' ? ['message' => $message, 'confirm_token' => $confirmToken] : ['message' => $message];
        $request = Request::create('/employee/lyra/command', 'POST', $body);
        $request->headers->set('Accept', 'application/json');
        $request->setUserResolver(static fn (): Employee => $employee);
        Auth::guard('web')->login($employee);

        $throwable = null;
        $payload = [];
        $httpStatus = 500;
        $rawBody = '';
        $response = null;

        try {
            $response = $this->lyraInterface->handle($request);
            if ($response instanceof JsonResponse) {
                $httpStatus = $response->getStatusCode();
                $rawBody = (string) $response->getContent();
                $decoded = json_decode($rawBody, true);
                $payload = is_array($decoded) ? $decoded : [];
            }
        } catch (Throwable $e) {
            $throwable = $e;
            $httpStatus = 500;
            $payload = [
                'type' => 'error',
                'text' => $e->getMessage(),
                'data' => ['smoke_caught_exception' => $e::class],
                'actions' => [],
            ];
        }

        return [
            'payload' => $payload,
            'http_status' => $httpStatus,
            'raw_body' => $rawBody,
            'throwable' => $throwable,
            'response' => $response,
        ];
    }
}
