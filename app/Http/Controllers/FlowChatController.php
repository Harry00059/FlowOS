<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Services\FlowLogos\FlowLogosService;
use App\Services\FlowLogos\EntityResolver;
use App\Services\FlowLogos\FlowchatAuditLogger;
use App\Services\FlowLogos\IntentExecutor;
use App\Services\FlowLogos\IntentValidator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;

final class FlowChatController extends Controller
{
    public function __construct(
        private readonly FlowLogosService $flowLogos,
        private readonly IntentValidator $validator,
        private readonly EntityResolver $resolver,
        private readonly IntentExecutor $executor,
        private readonly FlowchatAuditLogger $auditLogger,
    ) {}

    public function handle(Request $request): JsonResponse
    {
        $started = microtime(true);

        if (! config('flowchat.enabled', false)) {
            return response()->json($this->response('error', 'FlowChat is disabled.'), 404);
        }

        /** @var Employee|null $user */
        $user = $request->user();
        if (! $user instanceof Employee) {
            return response()->json($this->response('error', 'Unauthorized.'), 403);
        }

        $rateKey = sprintf('flowchat:command:%d', (int) $user->id);
        if (RateLimiter::tooManyAttempts($rateKey, 20)) {
            return response()->json($this->response('error', 'Too many requests. Please wait a moment.'), 429);
        }
        RateLimiter::hit($rateKey, 60);

        $message = trim((string) $request->input('message', ''));
        if ($message === '') {
            return response()->json($this->response('error', 'Please type a command.'), 422);
        }

        $confirmToken = trim((string) $request->input('confirm_token', ''));
        $payloadHash = '';
        if ($confirmToken !== '') {
            $cached = (array) Cache::pull($this->confirmKey($user->id, $confirmToken), []);
            $intent = (array) ($cached['intent'] ?? []);
            $payloadHash = (string) ($cached['payload_hash'] ?? '');
            $expectedHash = $this->payloadHash($intent);
            $tokenUserId = (int) ($cached['user_id'] ?? 0);
            if ($tokenUserId !== (int) $user->id || $payloadHash === '' || ! hash_equals($payloadHash, $expectedHash)) {
                return response()->json($this->response('error', 'Confirmation token is invalid.'), 422);
            }
        } else {
            $intent = $this->flowLogos->parse($message);
        }

        if ($intent === []) {
            return response()->json($this->response('error', 'Confirmation expired. Please run the command again.'), 422);
        }

        if ((float) ($intent['confidence'] ?? 0) < 0.7) {
            return response()->json($this->response(
                'fallback',
                'I couldn\'t understand. Open orders page?',
                ['href' => route('employee.jobs.index')],
                [['label' => 'Open orders', 'href' => route('employee.jobs.index')]]
            ), 200);
        }

        $resolved = $this->resolver->resolve($user, $intent, $request);
        if (! ($resolved['resolved'] ?? false)) {
            return response()->json($resolved['selection'] ?? $this->response('fallback', 'Please pick an order.'));
        }
        $intent = (array) ($resolved['intent'] ?? $intent);

        $check = $this->validator->validate($user, $intent);
        if (! ($check['ok'] ?? false)) {
            $resp = $this->response('error', (string) ($check['error'] ?? 'Command rejected.'));
            $this->writeLog($user->id, $message, $intent, $resp, false, $started);

            return response()->json($resp, 422);
        }

        if ($intent['intent'] === 'UPDATE_STATUS' && $confirmToken === '') {
            $token = bin2hex(random_bytes(16));
            $intentHash = $this->payloadHash($intent);
            Cache::put($this->confirmKey($user->id, $token), [
                'user_id' => (int) $user->id,
                'intent' => $intent,
                'payload_hash' => $intentHash,
            ], now()->addSeconds(10));
            $status = (string) ($intent['payload']['status'] ?? 'Pending');
            $jobId = (int) ($intent['entity_id'] ?? 0);

            $resp = $this->response(
                'confirmation',
                sprintf('Mark Order #%d as %s?', $jobId, $status),
                [
                    'intent' => $intent,
                    'confirm_token' => $token,
                ],
                [
                    [
                        'label' => 'Confirm',
                        'confirm_token' => $token,
                    ],
                ],
                $token
            );
            $this->writeLog($user->id, $message, $intent, $resp, true, $started);

            return response()->json($resp);
        }

        if (($intent['intent'] ?? '') === 'UPDATE_STATUS') {
            $actionHash = sha1((string) $user->id.'|'.json_encode($intent));
            $actionKey = sprintf('flowchat_action_%d_%s', (int) $user->id, $actionHash);
            if (Cache::has($actionKey)) {
                return response()->json($this->response('message', 'This action is already being processed.'));
            }
            Cache::put($actionKey, true, now()->addSeconds(8));
        }

        $result = $this->executor->execute($user, $intent, $request);
        $this->writeLog($user->id, $message, $intent, $result, $result['type'] !== 'error', $started);

        return response()->json($result);
    }

    /** @param array<string,mixed> $data @param array<int,array<string,mixed>> $actions */
    private function response(string $type, string $text, array $data = [], array $actions = [], string $confirmToken = ''): array
    {
        $out = [
            'type' => $type,
            'text' => $text,
            'data' => $data,
            'actions' => $actions,
        ];
        if ($confirmToken !== '') {
            $out['confirm_token'] = $confirmToken;
        }

        return $out;
    }

    /** @param array<string,mixed> $intent @param array<string,mixed> $result */
    private function writeLog(int $userId, string $message, array $intent, array $result, bool $ok, float $started): void
    {
        $latencyMs = (int) round((microtime(true) - $started) * 1000);
        $this->auditLogger->write($userId, $message, $intent + ['result_type' => $result['type'] ?? 'unknown'], $ok, $latencyMs);
    }

    private function confirmKey(int $userId, string $token): string
    {
        return sprintf('flowchat:confirm:%d:%s', $userId, $token);
    }

    /**
     * @param  array<string,mixed>  $intent
     */
    private function payloadHash(array $intent): string
    {
        $stable = [
            'intent' => (string) ($intent['intent'] ?? ''),
            'entity' => (string) ($intent['entity'] ?? ''),
            'entity_id' => (int) ($intent['entity_id'] ?? 0),
            'payload' => (array) ($intent['payload'] ?? []),
        ];

        return hash('sha256', (string) json_encode($stable));
    }
}
