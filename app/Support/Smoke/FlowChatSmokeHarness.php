<?php

declare(strict_types=1);

namespace App\Support\Smoke;

use App\Http\Controllers\FlowChatController;
use App\Models\Employee;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

/**
 * Drives the real FlowChatController HTTP handler (no route middleware) for smoke observation.
 */
final class FlowChatSmokeHarness
{
    public function __construct(
        private readonly FlowChatController $flowChatController,
    ) {}

    /**
     * @return array{payload: array<string, mixed>, http_status: int, raw_body: string, throwable: ?Throwable}
     */
    public function runMessage(Employee $employee, string $message): array
    {
        Config::set('flowchat.enabled', true);
        RateLimiter::clear(sprintf('flowchat:command:%d', (int) $employee->id));

        $request = Request::create('/employee/flowchat/command', 'POST', ['message' => $message]);
        $request->headers->set('Accept', 'application/json');
        $request->setUserResolver(static fn (): Employee => $employee);

        Auth::guard('web')->login($employee);

        $throwable = null;
        $payload = [];
        $httpStatus = 500;
        $rawBody = '';

        try {
            $response = $this->flowChatController->handle($request);
            if ($response instanceof JsonResponse) {
                $httpStatus = $response->getStatusCode();
                $rawBody = (string) $response->getContent();
                $decoded = json_decode($rawBody, true);
                $payload = is_array($decoded) ? $decoded : [];
            } else {
                $rawBody = '';
                $httpStatus = 500;
            }
        } catch (Throwable $e) {
            $throwable = $e;
            $httpStatus = 500;
            $payload = [
                'type' => 'error',
                'text' => $e->getMessage(),
                'data' => [],
                'actions' => [],
            ];
        }

        return [
            'payload' => $payload,
            'http_status' => $httpStatus,
            'raw_body' => $rawBody,
            'throwable' => $throwable,
        ];
    }
}
