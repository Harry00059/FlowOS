<?php

declare(strict_types=1);

namespace App\Services\Flow;

use App\Support\Kairon\KaironActionBridge;

/**
 * Deterministic control layer: confidence gating, pre-validation, routing, engine sequencing.
 *
 * Accepts ONLY the normalized integration contract (see CommandNormalizer output shape).
 */
final class FlowConductor
{
    /**
     * Flow key → ordered engine names. Single source of routing truth.
     *
     * @var array<string, list<string>>
     */
    private const INTENT_MAP = [
        'create_invoice' => ['IONA', 'Kairon', 'Aeron', 'FlowApex'],
        'create_customer' => ['IONA', 'Kairon', 'Aeron', 'FlowApex'],
        'create_job' => ['IONA', 'Kairon', 'Aeron', 'FlowOps'],
        'record_payment' => ['Kairon', 'Aeron', 'FlowApex'],
        'update_status' => ['Kairon', 'Aeron', 'FlowOps'],
    ];

    /**
     * Normalized intent fragment (often from CommandNormalizer) → flow key in INTENT_MAP.
     *
     * @var array<string, string>
     */
    private const INTENT_FRAGMENT_TO_FLOW_KEY = [
        'create_invoice' => 'create_invoice',
        'invoice' => 'create_invoice',
        'create_customer' => 'create_customer',
        'create_job' => 'create_job',
        'record_payment' => 'record_payment',
        'payment_update' => 'record_payment',
        'payment' => 'record_payment',
        'update_status' => 'update_status',
        'status_change' => 'update_status',
        'action_execute' => 'update_status',
    ];

    /** Below this: suggest (low confidence), with missing-customer UX for invoice intents. */
    private const CONFIDENCE_LOW_MAX = 0.4;

    /** From this upward: execute path (after pre-validation). */
    private const CONFIDENCE_EXECUTE_MIN = 0.6;

    public function __construct(
        private readonly FlowConductorEngineInvoker $engineInvoker,
    ) {}

    /**
     * @param  array<string, mixed>  $payload  Either one normalized command or { "commands": list<normalized> }
     * @return array{
     *     type: 'execute'|'confirm'|'suggest'|'blocked'|'error',
     *     flow_trace_id: string,
     *     intent: string,
     *     data: array{normalized: array<string, mixed>, source_of_truth: 'normalized', execution?: array<string, mixed>, reason?: string, results?: list<array<string, mixed>>}
     * }
     */
    public function handle(array $payload): array
    {
        $flowTraceId = $this->newFlowTraceId();

        $commands = $this->extractNormalizedCommands($payload);
        if ($commands === null) {
            return $this->response(
                'error',
                $flowTraceId,
                '',
                [
                    'normalized' => [],
                    'reason' => 'Invalid normalized contract',
                ]
            );
        }

        $atomic = [];
        foreach ($commands as $command) {
            foreach ($this->expandCompositeIntent($command) as $atom) {
                $atomic[] = $atom;
            }
        }

        $results = [];
        foreach ($atomic as $normalized) {
            $results[] = $this->processAtomic($normalized, $flowTraceId);
        }

        if (count($results) === 1) {
            return $this->ensureResponseContract($results[0]);
        }

        return $this->ensureResponseContract($this->aggregateValidatedMulti($flowTraceId, $results));
    }

    /**
     * @return list<?string> Per-flow-key missing-field reason, or null if OK
     */
    public static function preValidationReasons(string $flowKey, array $normalized): ?string
    {
        return match ($flowKey) {
            'create_invoice' => self::hasNonEmptyString($normalized['entities']['customer'] ?? null)
                ? null
                : 'Missing customer',
            'create_customer', 'create_job' => null,
            'update_status' => self::hasNonEmptyString($normalized['status'] ?? null)
                || self::hasNonEmptyString($normalized['entities']['job_id'] ?? null)
                ? null
                : 'Missing status or job reference',
            'record_payment' => self::recordPaymentPreValidation($normalized),
            default => 'Unsupported flow',
        };
    }

    /**
     * @param  array<string, mixed>  $normalized
     */
    private static function recordPaymentPreValidation(array $normalized): ?string
    {
        $st = strtolower((string) ($normalized['payment']['status'] ?? ''));
        if ($st === 'paid' && ! self::hasPaymentAmount($normalized)) {
            return 'Missing payment amount';
        }
        if (self::hasPaymentAmount($normalized) || self::hasNonEmptyString($normalized['entities']['customer'] ?? null)) {
            return null;
        }

        return 'Missing payment amount or customer';
    }

    /**
     * @param  list<array<string, mixed>>|null  $commands
     * @return list<array<string, mixed>>|null
     */
    private function extractNormalizedCommands(array $payload): ?array
    {
        if (isset($payload['commands']) && is_array($payload['commands'])) {
            $list = [];
            foreach ($payload['commands'] as $item) {
                if (! is_array($item) || ! $this->isValidNormalizedShape($item)) {
                    return null;
                }
                $coerced = $this->coerceNormalized($item);
                if ($this->validateNormalizedContractStrict($coerced) !== null) {
                    return null;
                }
                $list[] = $coerced;
            }

            return $list === [] ? null : $list;
        }

        if ($this->isValidNormalizedShape($payload)) {
            $coerced = $this->coerceNormalized($payload);
            if ($this->validateNormalizedContractStrict($coerced) !== null) {
                return null;
            }

            return [$coerced];
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $n
     */
    private function isValidNormalizedShape(array $n): bool
    {
        if (! isset($n['intent']) || ! is_string($n['intent']) || trim($n['intent']) === '') {
            return false;
        }
        if (! isset($n['entities']) || ! is_array($n['entities'])) {
            return false;
        }
        if (! isset($n['payment']) || ! is_array($n['payment'])) {
            return false;
        }
        if (! isset($n['flags']) || ! is_array($n['flags'])) {
            return false;
        }
        if (! isset($n['unknown_tokens']) || ! is_array($n['unknown_tokens'])) {
            return false;
        }
        if (! array_key_exists('confidence', $n) || ! is_numeric($n['confidence'])) {
            return false;
        }

        return true;
    }

    /**
     * Post-coerce hard validation (confidence numeric range).
     *
     * @param  array<string, mixed>  $n
     */
    private function validateNormalizedContractStrict(array $n): ?string
    {
        $c = (float) ($n['confidence'] ?? -1);

        if (! is_finite($c) || $c < 0.0 || $c > 1.0) {
            return 'Invalid normalized contract';
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $n
     * @return array<string, mixed>
     */
    private function coerceNormalized(array $n): array
    {
        $confidence = (float) $n['confidence'];
        $confidence = max(0.0, min(1.0, $confidence));

        $out = [
            'intent' => trim((string) $n['intent']),
            'entities' => $n['entities'],
            'payment' => $n['payment'],
            'flags' => array_values(array_map('strval', $n['flags'])),
            'unknown_tokens' => array_values(array_map('strval', $n['unknown_tokens'])),
            'confidence' => round($confidence, 2),
        ];
        if (isset($n['status']) && is_string($n['status']) && $n['status'] !== '') {
            $out['status'] = $n['status'];
        }
        if (array_key_exists('negation_detected', $n)) {
            $out['negation_detected'] = (bool) $n['negation_detected'];
        }
        if (isset($n['normalized_action']) && is_string($n['normalized_action']) && trim($n['normalized_action']) !== '') {
            $out['normalized_action'] = trim($n['normalized_action']);
        }
        if (array_key_exists('normalized_status', $n)) {
            $v = $n['normalized_status'];
            if ($v === null || (is_string($v) && $v !== '')) {
                $out['normalized_status'] = $v;
            }
        }
        if (array_key_exists('intent_resolved', $n)) {
            $out['intent_resolved'] = (bool) $n['intent_resolved'];
        }
        if (isset($n['action_confidence']) && is_numeric($n['action_confidence'])) {
            $out['action_confidence'] = (float) $n['action_confidence'];
        }

        return ActionExecutionStrategy::transform($out);
    }

    /**
     * @param  array<string, mixed>  $normalized
     * @return list<array<string, mixed>>
     */
    private function expandCompositeIntent(array $normalized): array
    {
        $parts = array_values(array_filter(array_map(
            'trim',
            explode('+', $normalized['intent'])
        ), static fn (string $s): bool => $s !== ''));

        if (count($parts) <= 1) {
            return [$normalized];
        }

        $out = [];
        foreach ($parts as $fragment) {
            $copy = $normalized;
            $copy['intent'] = $fragment;
            $out[] = $copy;
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $normalized
     * @return array{type: string, flow_trace_id: string, intent: string, data: array<string, mixed>}
     */
    private function processAtomic(array $normalized, string $flowTraceId): array
    {
        $fragment = $normalized['intent'];
        $confidence = (float) $normalized['confidence'];

        if ($confidence < self::CONFIDENCE_LOW_MAX) {
            $missingCustomer = ! self::hasNonEmptyString($normalized['entities']['customer'] ?? null);
            $invoiceLike = in_array(mb_strtolower($fragment), ['create_invoice', 'invoice'], true);

            return $this->response(
                'suggest',
                $flowTraceId,
                $fragment,
                [
                    'normalized' => $normalized,
                    'reason' => ($invoiceLike && $missingCustomer)
                        ? 'Missing customer'
                        : 'Low confidence',
                ]
            );
        }

        $flowKey = self::INTENT_FRAGMENT_TO_FLOW_KEY[$fragment] ?? null;

        if ($flowKey === null || ! isset(self::INTENT_MAP[$flowKey])) {
            return $this->response(
                'suggest',
                $flowTraceId,
                $fragment,
                [
                    'normalized' => $normalized,
                    'reason' => 'No automated route for this intent.',
                ]
            );
        }

        if ($confidence < self::CONFIDENCE_EXECUTE_MIN) {
            $pre = self::preValidationReasons($flowKey, $normalized);
            if ($pre !== null) {
                return $this->response(
                    'suggest',
                    $flowTraceId,
                    $fragment,
                    [
                        'normalized' => $normalized,
                        'reason' => $pre,
                    ]
                );
            }

            $payBlock = $this->recordPaymentExecutionGuards($flowKey, $normalized);
            if ($payBlock !== null) {
                return $this->response(
                    'suggest',
                    $flowTraceId,
                    $fragment,
                    [
                        'normalized' => $normalized,
                        'reason' => $payBlock,
                    ]
                );
            }

            return $this->response(
                'confirm',
                $flowTraceId,
                $fragment,
                [
                    'normalized' => $normalized,
                    'reason' => 'Confirmation required before execution.',
                ]
            );
        }

        $pre = self::preValidationReasons($flowKey, $normalized);
        if ($pre !== null) {
            return $this->response(
                'suggest',
                $flowTraceId,
                $fragment,
                [
                    'normalized' => $normalized,
                    'reason' => $pre,
                ]
            );
        }

        $payBlock = $this->recordPaymentExecutionGuards($flowKey, $normalized);
        if ($payBlock !== null) {
            return $this->response(
                'suggest',
                $flowTraceId,
                $fragment,
                [
                    'normalized' => $normalized,
                    'reason' => $payBlock,
                ]
            );
        }

        return $this->runPipeline($flowKey, $normalized, $flowTraceId);
    }

    /**
     * @return ?string Reason to block execution, or null
     */
    private function recordPaymentExecutionGuards(string $flowKey, array $normalized): ?string
    {
        if ($flowKey !== 'record_payment') {
            return null;
        }

        if ($this->isPaymentNegationNormalized($normalized)) {
            return 'Payment negation — execution skipped';
        }

        $st = strtolower((string) ($normalized['payment']['status'] ?? ''));
        if ($st === 'paid' && ! self::hasPaymentAmount($normalized)) {
            return 'Missing payment amount';
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $normalized
     */
    private function isPaymentNegationNormalized(array $normalized): bool
    {
        if (in_array('negation_unknown', $normalized['flags'] ?? [], true)) {
            return true;
        }

        $st = strtolower((string) ($normalized['payment']['status'] ?? ''));

        return in_array($st, ['unpaid', 'pending'], true);
    }

    /**
     * @param  array<string, mixed>  $normalized
     * @return array{type: string, flow_trace_id: string, intent: string, data: array<string, mixed>}
     */
    private function runPipeline(string $flowKey, array $normalized, string $flowTraceId): array
    {
        if ($flowKey === 'update_status') {
            $normalized = ActionExecutionStrategy::transform($normalized);
            $normalized = KaironActionBridge::mapActionToCommand($normalized);
        }

        $engines = self::INTENT_MAP[$flowKey];
        $steps = [];

        foreach ($engines as $engine) {
            $stepInput = [
                'flow_intent' => $flowKey,
                'normalized' => $normalized,
            ];
            $started = hrtime(true);
            $out = $this->engineInvoker->invoke($engine, $flowKey, $normalized, $flowTraceId);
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
                return $this->response(
                    'blocked',
                    $flowTraceId,
                    $normalized['intent'],
                    [
                        'normalized' => $normalized,
                        'reason' => (string) ($out['reason'] ?? 'blocked'),
                        'execution' => ['steps' => $steps],
                    ]
                );
            }
            if ($status === 'error') {
                return $this->response(
                    'error',
                    $flowTraceId,
                    $normalized['intent'],
                    [
                        'normalized' => $normalized,
                        'reason' => (string) ($out['message'] ?? 'Execution failed'),
                        'execution' => ['steps' => $steps],
                    ]
                );
            }
        }

        return $this->response(
            'execute',
            $flowTraceId,
            $normalized['intent'],
            [
                'normalized' => $normalized,
                'execution' => ['steps' => $steps],
            ]
        );
    }

    /**
     * @param  list<array{type: string, flow_trace_id: string, intent: string, data: array<string, mixed>}>  $results
     * @return array{type: string, flow_trace_id: string, intent: string, data: array<string, mixed>}
     */
    private function aggregateValidatedMulti(string $flowTraceId, array $results): array
    {
        foreach ($results as $r) {
            if (($r['flow_trace_id'] ?? '') !== $flowTraceId) {
                return $this->response(
                    'error',
                    $flowTraceId,
                    '',
                    [
                        'normalized' => [],
                        'reason' => 'Invalid normalized contract',
                    ]
                );
            }
        }

        $types = array_column($results, 'type');
        $aggregateType = $this->worstType($types);
        $intents = array_column($results, 'intent');
        $primaryNormalized = $results[0]['data']['normalized'] ?? [];

        return [
            'type' => $aggregateType,
            'flow_trace_id' => $flowTraceId,
            'intent' => implode('+', $intents),
            'data' => [
                'normalized' => is_array($primaryNormalized) ? $primaryNormalized : [],
                'results' => $results,
            ],
        ];
    }

    /**
     * @param  list<string>  $types
     */
    private function worstType(array $types): string
    {
        $order = ['execute' => 0, 'confirm' => 1, 'suggest' => 2, 'blocked' => 3, 'error' => 4];
        $worst = 'execute';
        $rank = $order['execute'];
        foreach ($types as $t) {
            $r = $order[$t] ?? 0;
            if ($r >= $rank) {
                $rank = $r;
                $worst = $t;
            }
        }

        return $worst;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{type: string, flow_trace_id: string, intent: string, data: array<string, mixed>}
     */
    private function response(string $type, string $flowTraceId, string $intent, array $data): array
    {
        if (! isset($data['normalized']) || ! is_array($data['normalized'])) {
            $data['normalized'] = [];
        }
        $data['source_of_truth'] = 'normalized';

        return [
            'type' => $type,
            'flow_trace_id' => $flowTraceId,
            'intent' => $intent,
            'data' => $data,
        ];
    }

    /**
     * @param  array{type: string, flow_trace_id: string, intent: string, data: array<string, mixed>}  $r
     * @return array{type: string, flow_trace_id: string, intent: string, data: array<string, mixed>}
     */
    private function ensureResponseContract(array $r): array
    {
        $data = $r['data'];
        if (! isset($data['normalized']) || ! is_array($data['normalized'])) {
            $data['normalized'] = [];
        }
        $data['source_of_truth'] = 'normalized';
        $r['data'] = $data;

        return $r;
    }

    private function newFlowTraceId(): string
    {
        return 'flow_'.time().'_'.substr(bin2hex(random_bytes(2)), 0, 4);
    }

    private static function hasNonEmptyString(mixed $v): bool
    {
        return is_string($v) && trim($v) !== '';
    }

    /**
     * @param  array<string, mixed>  $normalized
     */
    private static function hasPaymentAmount(array $normalized): bool
    {
        $p = $normalized['payment']['amount'] ?? null;
        if (is_numeric($p) && (float) $p > 0) {
            return true;
        }
        $e = $normalized['entities']['amount'] ?? null;

        return is_numeric($e) && (float) $e > 0;
    }
}
