<?php

declare(strict_types=1);

namespace App\Services\Lyra;

use App\DTOs\Flow\FlowIntentResult;
use App\Http\Controllers\LyraChatController;
use App\Models\Employee;
use App\Services\Flow\FlowIntentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Lyra interface: classify intent, enforce role permissions, log; execution stays in FlowChat / Kairon.
 */
final class LyraInterfaceService
{
    public function __construct(
        private readonly FlowIntentService $flowIntent,
    ) {}

    /**
     * When the client is completing a confirmation turn, skip the gate — the initial turn was already authorized.
     */
    public function shouldBypassForConfirmationToken(string $confirmToken): bool
    {
        return trim($confirmToken) !== '';
    }

    /**
     * Full Lyra → FlowChat (Kairon/Aeron/Aegis) entrypoint; same handler as the HTTP route.
     */
    public function handle(Request $request): JsonResponse
    {
        return app(LyraChatController::class)->handle($request);
    }

    /**
     * @return LyraGateEvaluation Allowed evaluations return http 200 with empty body; callers delegate to FlowChat.
     */
    public function evaluate(Employee $user, string $message, bool $skipGate): LyraGateEvaluation
    {
        if ($skipGate) {
            return new LyraGateEvaluation(
                allowed: true,
                httpStatus: 200,
                body: [],
                actionKind: 'confirm_bypass',
                intentTypes: [],
                blockReason: null,
            );
        }

        $lyraRolesCfg = (array) config('lyra_roles', []);
        if (! (bool) ($lyraRolesCfg['gate_enabled'] ?? true)) {
            return new LyraGateEvaluation(
                allowed: true,
                httpStatus: 200,
                body: [],
                actionKind: 'gate_disabled',
                intentTypes: [],
                blockReason: null,
            );
        }

        $role = strtolower(trim((string) $user->role));
        /** @var array<string, array{query: mixed, command: mixed, response_tone?: string, ui_hints?: list<string>}> $roles */
        $roles = $lyraRolesCfg;
        unset($roles['gate_enabled']);
        if ($role === '' || ! isset($roles[$role])) {
            $this->logGate($user, $role, 'unknown', [], false, 'unknown_role');

            return $this->denied('unknown_role');
        }

        $rules = $roles[$role];
        $context = [
            'thread_id' => 0,
            'job_id' => null,
            'user_id' => (int) $user->id,
        ];

        $pack = $this->flowIntent->processWithNormalizedContract($message, $context);
        $flow = $pack['flow_intent'] ?? null;
        if (! $flow instanceof FlowIntentResult) {
            $this->logGate($user, $role, 'bypass', [], true, null);

            return new LyraGateEvaluation(
                allowed: true,
                httpStatus: 200,
                body: [],
                actionKind: 'bypass',
                intentTypes: [],
                blockReason: null,
            );
        }

        $intentTypes = [];
        foreach ($flow->intents as $row) {
            $t = (string) ($row['type'] ?? '');
            if ($t !== '') {
                $intentTypes[] = $t;
            }
        }
        $intentTypes = array_values(array_unique($intentTypes));

        if ($intentTypes === [] || $flow->tier() === 'ignore') {
            $this->logGate($user, $role, 'bypass', $intentTypes, true, null);

            return new LyraGateEvaluation(
                allowed: true,
                httpStatus: 200,
                body: [],
                actionKind: 'bypass',
                intentTypes: $intentTypes,
                blockReason: null,
            );
        }

        $mutating = array_values(array_filter(
            $intentTypes,
            static fn (string $t): bool => FlowIntentResult::isMutatingIntentType($t),
        ));
        $readTypes = array_values(array_diff($intentTypes, $mutating));

        if ($mutating !== []) {
            return $this->evaluateCommandPath($user, $role, $mutating, $rules);
        }

        if ($readTypes !== []) {
            return $this->evaluateQueryPath($user, $role, $readTypes, $rules);
        }

        $this->logGate($user, $role, 'bypass', $intentTypes, true, null);

        return new LyraGateEvaluation(
            allowed: true,
            httpStatus: 200,
            body: [],
            actionKind: 'bypass',
            intentTypes: $intentTypes,
            blockReason: null,
        );
    }

    /**
     * @param  array{query: mixed, command: mixed, response_tone?: string, ui_hints?: list<string>}  $rules
     */
    private function evaluateCommandPath(Employee $user, string $role, array $mutating, array $rules): LyraGateEvaluation
    {
        $command = $rules['command'] ?? false;
        if ($command === false) {
            $this->logGate($user, $role, 'command', $mutating, false, 'command_disabled');

            return $this->denied('command_disabled');
        }
        if ($command === true) {
            $this->logGate($user, $role, 'command', $mutating, true, null);

            return new LyraGateEvaluation(
                allowed: true,
                httpStatus: 200,
                body: [],
                actionKind: 'command',
                intentTypes: $mutating,
                blockReason: null,
            );
        }

        if (! is_array($command)) {
            $this->logGate($user, $role, 'command', $mutating, false, 'invalid_command_rule');

            return $this->denied('invalid_command_rule');
        }

        $allowed = array_map('strval', $command);
        foreach ($mutating as $t) {
            if (! in_array($t, $allowed, true)) {
                $this->logGate($user, $role, 'command', $mutating, false, 'intent_not_in_allowlist');

                return $this->denied('intent_not_in_allowlist');
            }
        }

        $this->logGate($user, $role, 'command', $mutating, true, null);

        return new LyraGateEvaluation(
            allowed: true,
            httpStatus: 200,
            body: [],
            actionKind: 'command',
            intentTypes: $mutating,
            blockReason: null,
        );
    }

    /**
     * @param  array{query: mixed, command: mixed, response_tone?: string, ui_hints?: list<string>}  $rules
     */
    private function evaluateQueryPath(Employee $user, string $role, array $readTypes, array $rules): LyraGateEvaluation
    {
        $query = $rules['query'] ?? true;
        if ($query === true) {
            $this->logGate($user, $role, 'query', $readTypes, true, null);

            return new LyraGateEvaluation(
                allowed: true,
                httpStatus: 200,
                body: [],
                actionKind: 'query',
                intentTypes: $readTypes,
                blockReason: null,
            );
        }

        if (! is_array($query)) {
            $this->logGate($user, $role, 'query', $readTypes, false, 'invalid_query_rule');

            return $this->denied('invalid_query_rule');
        }

        $allowed = array_map('strval', $query);
        foreach ($readTypes as $t) {
            if (! in_array($t, $allowed, true)) {
                $this->logGate($user, $role, 'query', $readTypes, false, 'read_intent_not_in_allowlist');

                return $this->denied('read_intent_not_in_allowlist');
            }
        }

        $this->logGate($user, $role, 'query', $readTypes, true, null);

        return new LyraGateEvaluation(
            allowed: true,
            httpStatus: 200,
            body: [],
            actionKind: 'query',
            intentTypes: $readTypes,
            blockReason: null,
        );
    }

    private function denied(string $reason): LyraGateEvaluation
    {
        return new LyraGateEvaluation(
            allowed: false,
            httpStatus: 403,
            body: [
                'type' => 'error',
                'text' => 'You are not allowed to perform this action.',
                'data' => [
                    'lyra_gate' => [
                        'blocked' => true,
                        'reason' => $reason,
                    ],
                ],
                'actions' => [],
            ],
            actionKind: 'blocked',
            intentTypes: [],
            blockReason: $reason,
        );
    }

    /**
     * @param  list<string>  $intentTypes
     */
    private function logGate(Employee $user, string $role, string $actionKind, array $intentTypes, bool $allowed, ?string $blockReason): void
    {
        Log::info('lyra.role_gate', [
            'employee_id' => (int) $user->id,
            'role' => $role,
            'action_kind' => $actionKind,
            'intent_types' => $intentTypes,
            'allowed' => $allowed,
            'block_reason' => $blockReason,
        ]);
    }
}
