<?php

declare(strict_types=1);

namespace App\Services\Flow;

use App\Services\Kairon\KaironCommandFactory;
use App\Services\Kairon\KaironDecision;
use App\Services\Kairon\KaironGate;
use App\Support\Kairon\KaironActionBridge;

/**
 * Invokes a single named engine step. Control layer only — no AI, no parsing.
 *
 * @phpstan-type EngineOutput array{
 *     status: 'ok'|'blocked'|'error',
 *     reason?: string,
 *     message?: string,
 *     detail?: array<string, mixed>
 * }
 */
final class FlowConductorEngineInvoker
{
    /**
     * @param  list<string>  $blockedEngines  Uppercase engine names that always block (e.g. Kairon).
     */
    public function __construct(
        private readonly array $blockedEngines = [],
        private readonly ?KaironGate $kaironGate = null,
    ) {}

    /**
     * Run the same per-step loop as FlowConductor::runPipeline without modifying FlowConductor.
     *
     * @param  list<string>  $engines
     * @return array{
     *     ok: bool,
     *     steps: list<array<string, mixed>>,
     *     normalized?: array<string, mixed>,
     *     failure_type?: 'blocked'|'error',
     *     reason?: string
     * }
     */
    public function runPipeline(string $flowIntentKey, array $engines, array $normalized, string $flowTraceId): array
    {
        if ($flowIntentKey === 'update_status') {
            $normalized = ActionExecutionStrategy::transform($normalized);
            $normalized = KaironActionBridge::mapActionToCommand($normalized);
        }

        $steps = [];

        foreach ($engines as $engine) {
            $stepInput = [
                'flow_intent' => $flowIntentKey,
                'normalized' => $normalized,
            ];
            $started = hrtime(true);
            $out = $this->invoke($engine, $flowIntentKey, $normalized, $flowTraceId);
            $durationMs = (int) round((hrtime(true) - $started) / 1_000_000);

            $steps[] = [
                'engine' => $engine,
                'status' => (string) ($out['status'] ?? 'error'),
                'input' => $stepInput,
                'output' => $out,
                'duration_ms' => $durationMs,
            ];

            $status = (string) ($out['status'] ?? '');
            if ($status === 'blocked') {
                return [
                    'ok' => false,
                    'failure_type' => 'blocked',
                    'reason' => (string) ($out['reason'] ?? 'blocked'),
                    'steps' => $steps,
                    'normalized' => $normalized,
                ];
            }
            if ($status === 'error') {
                return [
                    'ok' => false,
                    'failure_type' => 'error',
                    'reason' => (string) ($out['message'] ?? 'Execution failed'),
                    'steps' => $steps,
                    'normalized' => $normalized,
                ];
            }
        }

        return [
            'ok' => true,
            'steps' => $steps,
            'normalized' => $normalized,
        ];
    }

    /**
     * @param  array<string, mixed>  $normalized  Full normalized command (contract shape).
     * @return EngineOutput
     */
    public function invoke(string $engineName, string $flowIntentKey, array $normalized, string $flowTraceId): array
    {
        try {
            if ($this->isBlockedEngine($engineName)) {
                return [
                    'status' => 'blocked',
                    'reason' => sprintf('Engine %s is blocked for this deployment.', $engineName),
                    'detail' => [
                        'engine' => $engineName,
                        'flow_intent' => $flowIntentKey,
                        'flow_trace_id' => $flowTraceId,
                    ],
                ];
            }

            if (strcasecmp($engineName, 'Kairon') === 0
                && $this->kaironGate !== null) {
                $normalized = ActionExecutionStrategy::transform($normalized);
                if ($flowIntentKey === 'update_status') {
                    $normalized = KaironActionBridge::mapActionToCommand($normalized);
                }
                $cmd = KaironCommandFactory::fromNormalized($normalized, $flowIntentKey, $flowTraceId);
                $decision = $this->kaironGate->decide($cmd, $cmd->context);

                return $this->engineOutputFromKairon($decision, $flowIntentKey, $flowTraceId);
            }

            return [
                'status' => 'ok',
                'detail' => [
                    'engine' => $engineName,
                    'flow_intent' => $flowIntentKey,
                    'flow_trace_id' => $flowTraceId,
                    'noop' => true,
                ],
            ];
        } catch (\Throwable $e) {
            report($e);

            return [
                'status' => 'error',
                'message' => 'Engine step failed.',
                'detail' => [
                    'engine' => $engineName,
                    'flow_trace_id' => $flowTraceId,
                ],
            ];
        }
    }

    private function engineOutputFromKairon(KaironDecision $decision, string $flowIntentKey, string $flowTraceId): array
    {
        $baseDetail = [
            'engine' => 'Kairon',
            'flow_intent' => $flowIntentKey,
            'flow_trace_id' => $flowTraceId,
            'kairon' => $decision->toArray(),
        ];

        if ($decision->isApproved()) {
            return [
                'status' => 'ok',
                'detail' => $baseDetail,
            ];
        }

        if ($decision->status === KaironDecision::STATUS_REQUIRES_CONFIRMATION) {
            return [
                'status' => 'blocked',
                'reason' => $decision->reason !== '' ? $decision->reason : 'Kairon requires confirmation.',
                'detail' => $baseDetail + ['requires_confirmation' => true],
            ];
        }

        return [
            'status' => 'blocked',
            'reason' => $decision->reason !== '' ? $decision->reason : 'Kairon blocked execution.',
            'detail' => $baseDetail,
        ];
    }

    private function isBlockedEngine(string $engineName): bool
    {
        foreach ($this->blockedEngines as $blocked) {
            if (strcasecmp((string) $blocked, $engineName) === 0) {
                return true;
            }
        }

        return false;
    }
}
