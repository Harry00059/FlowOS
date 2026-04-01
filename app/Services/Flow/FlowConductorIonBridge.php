<?php

declare(strict_types=1);

namespace App\Services\Flow;

use App\Services\IONA\IONAService;
use App\Services\Kairon\FlowChatExecutionPipeline;

/**
 * Post-processor around FlowConductor: IONA recovery (suggest + Low confidence only) and enrichment (execute only).
 *
 * Does not modify FlowConductor; duplicates engine ordering only for IONA-verified manual pipeline runs.
 * After enrichment, IONA merged_normalized (see IONAService::finalize) replaces data.normalized so
 * DefaultKaironGate::decideConversation uses that contract as authoritative.
 *
 * Intent authority lock (IONA/top-level {@code intent} vs legacy FlowChat intent) is enforced immediately
 * after the bridge returns in {@see FlowChatExecutionPipeline::applyIntentAuthorityLock()}.
 */
final class FlowConductorIonBridge
{
    /**
     * Must match FlowConductor::INTENT_MAP order and keys (locked upstream).
     *
     * @var array<string, list<string>>
     */
    private const FLOW_KEY_ENGINES = [
        'create_invoice' => ['IONA', 'Kairon', 'Aeron', 'FlowApex'],
        'create_customer' => ['IONA', 'Kairon', 'Aeron', 'FlowApex'],
        'create_job' => ['IONA', 'Kairon', 'Aeron', 'FlowOps'],
        'record_payment' => ['Kairon', 'Aeron', 'FlowApex'],
        'update_status' => ['Kairon', 'Aeron', 'FlowOps'],
    ];

    /**
     * Must match FlowConductor::INTENT_FRAGMENT_TO_FLOW_KEY.
     *
     * @var array<string, string>
     */
    private const FRAGMENT_TO_FLOW_KEY = [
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

    public function __construct(
        private readonly FlowConductor $conductor,
        private readonly FlowConductorEngineInvoker $engineInvoker,
        private readonly IONAService $iona,
    ) {}

    /**
     * @param  array<string, mixed>  $input  Normalized command or { commands: list<normalized> }, optional "raw", optional "iona_context"
     * @return array<string, mixed>
     */
    public function handle(array $input): array
    {
        $raw = trim((string) ($input['raw'] ?? ''));
        $ionaOptions = isset($input['iona_context']) && is_array($input['iona_context']) ? $input['iona_context'] : [];

        $conductorPayload = $input;
        unset($conductorPayload['raw'], $conductorPayload['iona_context']);

        if (isset($conductorPayload['commands']) && is_array($conductorPayload['commands']) && count($conductorPayload['commands']) > 1) {
            return $this->handleMultiCommands($conductorPayload['commands'], $raw, $ionaOptions);
        }

        $result = $this->conductor->handle($conductorPayload);
        $traceId = (string) ($result['flow_trace_id'] ?? '');

        if ($this->isMultiResult($result)) {
            return $this->withSequentialStrategyMetadata($result, $raw);
        }

        $normalizedRow = isset($result['data']['normalized']) && is_array($result['data']['normalized'])
            ? $result['data']['normalized']
            : $this->firstNormalizedFromInput($input);

        return $this->processAfterConductor($result, $normalizedRow, $raw, $raw, $ionaOptions, $traceId, $input);
    }

    /**
     * @param  list<array<string, mixed>>  $commands
     */
    private function handleMultiCommands(array $commands, string $fullRaw, array $ionaOptions): array
    {
        $sharedTrace = $this->newBridgeTraceId($fullRaw.'|'.json_encode($commands, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $segments = $this->splitRawSegments($fullRaw);
        $results = [];

        foreach ($commands as $i => $norm) {
            if (! is_array($norm)) {
                continue;
            }
            $segmentRaw = $segments[$i] ?? $fullRaw;
            $sub = $this->conductor->handle($norm);
            $sub = $this->rewriteFlowTraceId($sub, $sharedTrace);
            $results[] = $this->processAfterConductor($sub, $norm, $segmentRaw, $fullRaw, $ionaOptions, $sharedTrace, []);
        }

        if ($results === []) {
            return $this->conductor->handle(['commands' => $commands]);
        }

        return $this->aggregateMultiResults($results, $sharedTrace, $fullRaw);
    }

    private function newBridgeTraceId(string $deterministicSeed): string
    {
        return 'flow_'.substr(hash('sha256', $deterministicSeed), 0, 24);
    }

    /**
     * @return list<string>
     */
    private function splitRawSegments(string $raw): array
    {
        $raw = trim($raw);
        if ($raw === '') {
            return [];
        }

        return app(CommandNormalizer::class)->splitCompositeInputForBridge($raw);
    }

    /**
     * @param  array<string, mixed>  $r
     * @return array<string, mixed>
     */
    private function rewriteFlowTraceId(array $r, string $traceId): array
    {
        $r['flow_trace_id'] = $traceId;

        return $r;
    }

    /**
     * @param  list<array<string, mixed>>  $results
     */
    private function aggregateMultiResults(array $results, string $sharedTrace, string $fullRaw): array
    {
        $types = array_column($results, 'type');
        $worst = $this->worstAggregateType($types);
        $intents = array_column($results, 'intent');
        $primary = $results[0]['data']['normalized'] ?? [];

        return [
            'type' => $worst,
            'flow_trace_id' => $sharedTrace,
            'intent' => implode('+', $intents),
            'data' => [
                'normalized' => is_array($primary) ? $primary : [],
                'source_of_truth' => 'normalized',
                'results' => $results,
                'iona' => [
                    'strategy' => 'sequential',
                    'execution_mode' => $this->detectExecutionModeFromRaw($fullRaw),
                ],
            ],
        ];
    }

    /**
     * @param  list<string>  $types
     */
    private function worstAggregateType(array $types): string
    {
        $order = ['execute' => 0, 'confirm' => 1, 'suggest' => 2, 'blocked' => 3, 'error' => 4];
        $worst = 'execute';
        $rank = 0;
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
     * @param  array<string, mixed>  $result
     * @param  array<string, mixed>  $normalizedRow
     * @param  array<string, mixed>  $fullInput  Original bridge input (for enrichment fallback only)
     */
    private function processAfterConductor(
        array $result,
        array $normalizedRow,
        string $segmentRaw,
        string $fullRaw,
        array $ionaOptions,
        string $traceId,
        array $fullInput,
    ): array {
        $type = (string) ($result['type'] ?? '');

        if ($type === 'execute') {
            $enrichInput = $fullInput !== []
                ? $fullInput
                : array_merge($normalizedRow, ['raw' => $fullRaw, 'iona_context' => $ionaOptions]);

            return $this->withEnrichment($result, $enrichInput, $fullRaw, $traceId, $ionaOptions);
        }

        if ($type === 'suggest' && (
            (($result['data']['reason'] ?? '') === 'Low confidence')
            || $this->suggestShouldForceIonRecovery($segmentRaw, $result)
        )) {
            $iona = $this->iona->process($normalizedRow, $result, $segmentRaw, $traceId, 'recovery', $ionaOptions);

            return match ($iona['decision']) {
                'execute_override', 'warn' => $this->afterExecuteOverride($iona, $traceId),
                'ask_missing' => $this->askMissingResponse($result, $iona, $traceId),
                default => $this->recoverySuggestFallback($result, $iona, $traceId),
            };
        }

        return $this->tagConductorSuggestReasonCodes($result);
    }

    /**
     * @param  array<string, mixed>  $result
     * @return array<string, mixed>
     */
    private function tagConductorSuggestReasonCodes(array $result): array
    {
        if (($result['type'] ?? '') !== 'suggest') {
            return $result;
        }
        $data = $result['data'] ?? null;
        if (! is_array($data)) {
            return $result;
        }
        if (isset($data['reason_code']) && trim((string) $data['reason_code']) !== '') {
            return $result;
        }
        $reason = (string) ($data['reason'] ?? '');
        $code = match ($reason) {
            'Missing customer' => 'missing_customer',
            'Missing payment amount', 'Missing payment amount or customer' => 'missing_amount',
            'Low confidence' => 'low_confidence',
            default => '',
        };
        if ($code !== '') {
            $data['reason_code'] = $code;
            $result['data'] = $data;
        }

        return $result;
    }

    /**
     * Run IONA recovery on non–low-confidence suggests when billing semantics need disambiguation (e.g. paid + invoice).
     *
     * @param  array<string, mixed>  $result
     */
    private function suggestShouldForceIonRecovery(string $raw, array $result): bool
    {
        $lower = mb_strtolower($raw);
        if (! str_contains($lower, 'invoice')) {
            return false;
        }
        if (preg_match('/\bpaid\b/u', $lower) !== 1) {
            return false;
        }

        return ($result['data']['reason'] ?? '') === 'Missing customer';
    }

    /**
     * @param  array<string, mixed>  $result
     */
    private function withSequentialStrategyMetadata(array $result, string $raw): array
    {
        $data = $result['data'] ?? [];
        if (! is_array($data)) {
            return $result;
        }
        $existing = isset($data['iona']) && is_array($data['iona']) ? $data['iona'] : [];
        $data['iona'] = array_merge($existing, [
            'strategy' => 'sequential',
            'execution_mode' => $this->detectExecutionModeFromRaw($raw),
            'messages' => $existing['messages'] ?? [],
            'predictions' => $existing['predictions'] ?? [],
        ]);
        $result['data'] = $data;

        return $result;
    }

    private function detectExecutionModeFromRaw(string $raw): string
    {
        $l = mb_strtolower($raw);
        if (preg_match('/\bfast\b/u', $l)) {
            return 'fast';
        }
        if (preg_match('/\bconfirm\b/u', $l)) {
            return 'confirm_required';
        }

        return 'safe';
    }

    /**
     * @param  array<string, mixed>  $result
     */
    private function isMultiResult(array $result): bool
    {
        $r = $result['data']['results'] ?? null;

        return is_array($r) && $r !== [];
    }

    /**
     * @param  array<string, mixed>  $result
     * @param  array<string, mixed>  $input
     * @param  array<string, mixed>  $ionaOptions
     */
    private function withEnrichment(
        array $result,
        array $input,
        string $raw,
        string $traceId,
        array $ionaOptions,
    ): array {
        $normalizedRow = isset($result['data']['normalized']) && is_array($result['data']['normalized'])
            ? $result['data']['normalized']
            : $this->firstNormalizedFromInput($input);

        if ($normalizedRow === []) {
            return $result;
        }

        $iona = $this->iona->process($normalizedRow, $result, $raw, $traceId, 'enrichment', $ionaOptions);
        $data = $result['data'];
        if (! is_array($data)) {
            return $result;
        }
        $this->promoteIonaMergedAsBridgeNormalized($data, $iona);
        $promotedIntent = $data['normalized']['intent'] ?? null;
        if (is_string($promotedIntent) && trim($promotedIntent) !== '') {
            $result['intent'] = trim($promotedIntent);
        }
        $data['iona'] = [
            'status' => $iona['status'] ?? 'ok',
            'decision' => $iona['decision'] ?? 'enrichment',
            'reason_code' => $iona['reason_code'] ?? 'enrichment',
            'messages' => $iona['messages'] ?? [],
            'predictions' => $iona['predictions'] ?? [],
            'intent_source' => $iona['intent_source'] ?? 'normalized',
            'recovery_confidence' => $iona['recovery_confidence'] ?? null,
            'data' => $iona['data'] ?? [],
        ];
        $result['data'] = $data;

        return $result;
    }

    /**
     * Replace bridge normalized contract with IONA merged output so Kairon and callers share one source of truth.
     *
     * @param  array<string, mixed>  $data  Mutable bridge result data slice (result["data"])
     * @param  array<string, mixed>  $iona  Return value of {@see IONAService::process()}
     */
    private function promoteIonaMergedAsBridgeNormalized(array &$data, array $iona): void
    {
        $merged = null;
        if (isset($iona['merged_normalized']) && is_array($iona['merged_normalized']) && $iona['merged_normalized'] !== []) {
            $merged = $iona['merged_normalized'];
        } else {
            $inner = $iona['data'] ?? null;
            if (is_array($inner) && isset($inner['merged_normalized']) && is_array($inner['merged_normalized']) && $inner['merged_normalized'] !== []) {
                $merged = $inner['merged_normalized'];
            }
        }
        if ($merged === null) {
            return;
        }
        $data['normalized'] = $merged;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function firstNormalizedFromInput(array $input): array
    {
        if (isset($input['commands'][0]) && is_array($input['commands'][0])) {
            return $input['commands'][0];
        }

        if ($this->looksLikeNormalizedRow($input)) {
            $copy = $input;
            unset($copy['raw'], $copy['iona_context']);

            return $copy;
        }

        return [];
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function looksLikeNormalizedRow(array $row): bool
    {
        return isset($row['intent'], $row['entities'], $row['payment'], $row['flags'], $row['unknown_tokens'])
            && array_key_exists('confidence', $row);
    }

    /**
     * @param  array<string, mixed>  $iona
     */
    private function afterExecuteOverride(array $iona, string $traceId): array
    {
        $merged = isset($iona['merged_normalized']) && is_array($iona['merged_normalized'])
            ? $iona['merged_normalized']
            : [];

        $intent = mb_strtolower(trim((string) ($merged['intent'] ?? '')));
        $flowKey = self::FRAGMENT_TO_FLOW_KEY[$intent] ?? null;

        $baseIonPayload = [
            'status' => $iona['status'] ?? 'ok',
            'decision' => $iona['decision'] ?? 'execute_override',
            'reason_code' => $iona['reason_code'] ?? 'execute_override',
            'messages' => $iona['messages'] ?? [],
            'predictions' => $iona['predictions'] ?? [],
            'data' => $iona['data'] ?? [],
        ];

        if ($flowKey === null || ! isset(self::FLOW_KEY_ENGINES[$flowKey])) {
            return [
                'type' => 'suggest',
                'flow_trace_id' => $traceId,
                'intent' => (string) ($iona['intent'] ?? $intent),
                'data' => [
                    'normalized' => $merged,
                    'reason' => $iona['messages'][0] ?? 'ambiguous_payment',
                    'reason_code' => 'ambiguous_payment',
                    'source_of_truth' => 'normalized',
                    'iona' => $baseIonPayload,
                ],
            ];
        }

        $pre = FlowConductor::preValidationReasons($flowKey, $merged);
        if ($pre !== null) {
            return [
                'type' => 'suggest',
                'flow_trace_id' => $traceId,
                'intent' => (string) ($merged['intent'] ?? ''),
                'data' => [
                    'normalized' => $merged,
                    'reason' => $pre,
                    'reason_code' => match ($pre) {
                        'Missing customer' => 'missing_customer',
                        'Missing payment amount', 'Missing payment amount or customer' => 'missing_amount',
                        default => 'low_confidence',
                    },
                    'source_of_truth' => 'normalized',
                    'iona' => $baseIonPayload,
                ],
            ];
        }

        $engines = self::FLOW_KEY_ENGINES[$flowKey];
        $pipe = $this->engineInvoker->runPipeline($flowKey, $engines, $merged, $traceId);
        $outNorm = isset($pipe['normalized']) && is_array($pipe['normalized'])
            ? $pipe['normalized']
            : $merged;

        if (! $pipe['ok']) {
            $failure = (string) ($pipe['failure_type'] ?? 'error');

            return [
                'type' => $failure,
                'flow_trace_id' => $traceId,
                'intent' => (string) ($outNorm['intent'] ?? ''),
                'data' => [
                    'normalized' => $outNorm,
                    'reason' => (string) ($pipe['reason'] ?? ''),
                    'source_of_truth' => 'normalized',
                    'execution' => ['steps' => $pipe['steps']],
                    'iona' => $baseIonPayload,
                ],
            ];
        }

        return [
            'type' => 'execute',
            'flow_trace_id' => $traceId,
            'intent' => (string) ($outNorm['intent'] ?? ''),
            'data' => [
                'normalized' => $outNorm,
                'source_of_truth' => 'normalized',
                'execution' => ['steps' => $pipe['steps']],
                'iona' => $baseIonPayload,
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $result
     * @param  array<string, mixed>  $iona
     */
    private function askMissingResponse(array $result, array $iona, string $traceId): array
    {
        $merged = isset($iona['merged_normalized']) && is_array($iona['merged_normalized'])
            ? $iona['merged_normalized']
            : (is_array($result['data']['normalized'] ?? null) ? $result['data']['normalized'] : []);

        $reason = (string) (($iona['messages'][0] ?? '') !== '' ? $iona['messages'][0] : ($iona['reason_code'] ?? ''));

        return [
            'type' => 'suggest',
            'flow_trace_id' => $traceId,
            'intent' => (string) ($iona['intent'] ?? $result['intent'] ?? ''),
            'data' => [
                'normalized' => $merged,
                'reason' => $reason,
                'reason_code' => (string) ($iona['reason_code'] ?? ''),
                'source_of_truth' => 'normalized',
                'iona' => [
                    'status' => $iona['status'] ?? 'ok',
                    'decision' => $iona['decision'] ?? 'ask_missing',
                    'reason_code' => $iona['reason_code'] ?? '',
                    'messages' => $iona['messages'] ?? [],
                    'predictions' => $iona['predictions'] ?? [],
                    'data' => $iona['data'] ?? [],
                ],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $result
     * @param  array<string, mixed>  $iona
     */
    private function recoverySuggestFallback(array $result, array $iona, string $traceId): array
    {
        $code = (string) ($iona['reason_code'] ?? '');
        if ($code === '' || $code === 'low_confidence') {
            return $result;
        }

        $merged = isset($iona['merged_normalized']) && is_array($iona['merged_normalized'])
            ? $iona['merged_normalized']
            : (is_array($result['data']['normalized'] ?? null) ? $result['data']['normalized'] : []);

        $msg = ($iona['messages'][0] ?? '') !== '' ? (string) $iona['messages'][0] : $code;

        return [
            'type' => 'suggest',
            'flow_trace_id' => $traceId,
            'intent' => (string) ($iona['intent'] ?? $result['intent'] ?? ''),
            'data' => [
                'normalized' => $merged,
                'reason' => $msg,
                'reason_code' => $code,
                'source_of_truth' => 'normalized',
                'iona' => [
                    'status' => $iona['status'] ?? 'ok',
                    'decision' => 'suggest',
                    'reason_code' => $code,
                    'messages' => $iona['messages'] ?? [],
                    'predictions' => $iona['predictions'] ?? [],
                    'data' => $iona['data'] ?? [],
                ],
            ],
        ];
    }
}
