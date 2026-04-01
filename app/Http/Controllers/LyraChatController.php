<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Services\Lyra\LyraGateEvaluation;
use App\Services\Lyra\LyraInterfaceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Lyra interface entrypoint: role gate then delegates to {@see FlowChatController} (Kairon unchanged).
 */
final class LyraChatController extends Controller
{
    public function __construct(
        private readonly LyraInterfaceService $lyraInterface,
        private readonly FlowChatController $flowChat,
    ) {}

    public function handle(Request $request): JsonResponse
    {
        if (! config('flowchat.enabled', false)) {
            return response()->json([
                'type' => 'error',
                'text' => 'FlowChat is disabled.',
                'data' => [],
                'actions' => [],
            ], 404);
        }

        $user = $request->user();
        if (! $user instanceof Employee) {
            return response()->json([
                'type' => 'error',
                'text' => 'Unauthorized.',
                'data' => [],
                'actions' => [],
            ], 403);
        }

        $rateKey = sprintf('flowchat:command:%d', (int) $user->id);
        if (RateLimiter::tooManyAttempts($rateKey, 20)) {
            return response()->json([
                'type' => 'error',
                'text' => 'Too many requests. Please wait a moment.',
                'data' => [],
                'actions' => [],
            ], 429);
        }
        RateLimiter::hit($rateKey, 60);

        $confirmToken = trim((string) $request->input('confirm_token', ''));
        $skipGate = $this->lyraInterface->shouldBypassForConfirmationToken($confirmToken);
        $message = trim((string) $request->input('message', ''));

        $gate = $this->lyraInterface->evaluate($user, $message, $skipGate);
        if (! $gate->allowed) {
            return response()->json($gate->body, $gate->httpStatus);
        }

        $response = $this->flowChat->handle($request);
        if (! $response instanceof JsonResponse) {
            return response()->json([
                'type' => 'error',
                'text' => 'Unexpected response.',
                'data' => [],
                'actions' => [],
            ], 500);
        }

        $decoded = json_decode($response->getContent(), true);
        if (! is_array($decoded)) {
            return $response;
        }

        $decoded = $this->mergeLyraLayer($decoded, $user, $gate);

        return response()->json($decoded, $response->getStatusCode());
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function mergeLyraLayer(array $payload, Employee $employee, LyraGateEvaluation $gate): array
    {
        $cfg = (array) config('lyra_roles', []);
        unset($cfg['gate_enabled']);
        $role = strtolower(trim((string) $employee->role));
        $roleCfg = $cfg[$role] ?? [];
        $hints = isset($roleCfg['ui_hints']) && is_array($roleCfg['ui_hints'])
            ? array_values(array_map('strval', $roleCfg['ui_hints']))
            : [];
        $tone = isset($roleCfg['response_tone']) ? (string) $roleCfg['response_tone'] : 'default';

        $data = isset($payload['data']) && is_array($payload['data']) ? $payload['data'] : [];
        $data['lyra'] = array_filter([
            'response_tone' => $tone,
            'ui_hints' => $hints !== [] ? $hints : null,
            'gate_action' => $gate->actionKind,
        ], static fn (mixed $v): bool => $v !== null && $v !== []);

        $payload['data'] = $data;

        return $payload;
    }
}
