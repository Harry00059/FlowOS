<?php

declare(strict_types=1);

namespace App\Services\FlowCrew;

use App\Services\FlowCrew\FlowAegis\FlowAegisSignal;
use App\Services\Kairon\FlowChatExecutionPipeline;
use App\Services\Kairon\KaironDecision;

/**
 * Step-by-step observability for Conductor → IONA → Kairon → Aeron.
 *
 * @phpstan-type TraceStep array{step: string, detail: array<string, mixed>}
 */
final class FlowCrewTrace
{
    /** @var array<string, mixed> */
    public array $input = [];

    /** Post-IONA authoritative normalized payload from the bridge (when present). */
    /** @var array<string, mixed>|null */
    public ?array $normalizedPostIona = null;

    /** Correlates Lyra / crew logs to conductor bridge output (when present). */
    public ?string $flowTraceId = null;

    /** Canonical intent string after IONA merge on the normalized row (when present). */
    public ?string $intentAfterIona = null;

    /** Last Kairon decision snapshot for trace integrity exports. */
    /** @var array<string, mixed>|null */
    public ?array $kaironDecision = null;

    public bool $executionStarted = false;

    public bool $executionCompleted = false;

    /** @var list<string> */
    public array $aegisFlags = [];

    public ?string $kaironStatus = null;

    public ?string $kaironReason = null;

    public bool $aeronInvoked = false;

    /** @var list<TraceStep> */
    public array $steps = [];

    /** @var array<string, mixed> */
    public array $flowAegisPhases = [];

    public ?FlowAegisBuffer $flowAegisBuffer = null;

    public ?FlowAegisResult $flowAegisResult = null;

    /** @var array<string, mixed>|null */
    public ?array $flowAegisSummary = null;

    /**
     * Micro-benchmarks for DB guard (milliseconds), when {@see config('flowaegis.record_performance')} is on.
     *
     * @var array<string, float>|null
     */
    public ?array $flowAegisPerf = null;

    /** Set by FlowCrewOrchestrator for execution verifiers and auditing. */
    public ?FlowCrewContext $crewContext = null;

    /**
     * True when {@see FlowAegis::beginAssessment()} ran (lazy buffer init logs when this is false).
     */
    public bool $flowAegisExplicitlyStarted = false;

    /** FlowCrew v1.1 structured trace: legacy intent name at capture. */
    public ?string $traceOriginalIntent = null;

    /** Authoritative bridge intent string when present. */
    public ?string $bridgeIntent = null;

    /** approved | blocked | confirm (after gate + Aegis oversight). */
    public ?string $traceDecision = null;

    /** Snapshot of FlowAegis pre_intent phase (scores + signals). */
    /** @var array<string, mixed>|null */
    public ?array $aegisPreSnapshot = null;

    /** Snapshot of FlowAegis post_iona phase. */
    /** @var array<string, mixed>|null */
    public ?array $aegisPostIonaSnapshot = null;

    /** executed | error | blocked | confirm | none */
    public ?string $executionStatus = null;

    /** Final FlowAegis summary / finalize payload for this request. */
    /** @var array<string, mixed>|null */
    public ?array $aegisPostSnapshot = null;

    /** Whether execution used a stamped Kairon seal on the intent payload. */
    public ?bool $sealValid = null;

    /**
     * HTTP UI mutation recorded after {@see KaironExecutionSeal} — Aeron was not invoked; domain service already wrote.
     */
    public bool $domMutationViaUi = false;

    /** @var array<string, mixed>|null */
    public ?array $lyraResponseSnapshot = null;

    /**
     * @param  array<string, mixed>  $pack
     * @param  array{intent:string,entity:string,entity_id:int|null,payload:array<string,mixed>,confidence:float}  $legacyIntent
     */
    public function captureInput(int $userId, string $rawMessage, array $legacyIntent, array $pack): void
    {
        $this->traceOriginalIntent = (string) ($legacyIntent['intent'] ?? $legacyIntent['name'] ?? '');
        if ($this->traceOriginalIntent === '') {
            $this->traceOriginalIntent = null;
        }
        $this->input = [
            'user_id' => $userId,
            'raw_message' => $rawMessage,
            'legacy_intent' => $legacyIntent,
            'pack_snapshot' => self::packSnapshot($pack),
        ];
    }

    public function setFlowTraceId(string $flowTraceId): void
    {
        $flowTraceId = trim($flowTraceId);
        if ($flowTraceId !== '') {
            $this->flowTraceId = $flowTraceId;
        }
    }

    public function markExecutionStarted(): void
    {
        $this->executionStarted = true;
        $this->steps[] = [
            'step' => 'execution_started',
            'detail' => ['at' => microtime(true)],
        ];
    }

    public function markExecutionCompleted(): void
    {
        $this->executionCompleted = true;
        $this->steps[] = [
            'step' => 'execution_completed',
            'detail' => ['at' => microtime(true)],
        ];
    }

    /**
     * @param  array<string, mixed>  $bridgeResult
     */
    public function recordConductorIona(array $bridgeResult): void
    {
        $norm = null;
        if (isset($bridgeResult['data']) && is_array($bridgeResult['data'])) {
            $data = $bridgeResult['data'];
            if (isset($data['normalized']) && is_array($data['normalized'])) {
                $norm = $data['normalized'];
            }
        }
        if ($norm !== null) {
            $this->normalizedPostIona = $norm;
            $intentNorm = $norm['intent'] ?? null;
            if (is_string($intentNorm) && trim($intentNorm) !== '') {
                $this->intentAfterIona = trim($intentNorm);
            }
        }

        $this->steps[] = [
            'step' => 'conductor_iona',
            'detail' => [
                'bridge_type' => $bridgeResult['type'] ?? null,
                'flow_trace_id' => $bridgeResult['flow_trace_id'] ?? null,
            ],
        ];
    }

    public function recordKairon(KaironDecision $decision): void
    {
        $this->kaironDecision = $decision->toArray();
        $this->kaironStatus = $decision->status;
        $this->kaironReason = $decision->reason;
        $this->steps[] = [
            'step' => 'kairon',
            'detail' => $decision->toArray(),
        ];
    }

    /**
     * Records FlowAegis changing the effective Kairon outcome (e.g. downgrade to confirmation).
     * Updates {@see $kaironStatus} / {@see $kaironReason} to match the execution path.
     */
    public function recordAegisOverride(KaironDecision $originalDecision, KaironDecision $effectiveDecision, string $reason): void
    {
        $this->kaironDecision = $effectiveDecision->toArray();
        $this->kaironStatus = $effectiveDecision->status;
        $this->kaironReason = $effectiveDecision->reason;
        $this->steps[] = [
            'step' => 'flow_aegis_override',
            'detail' => [
                'original_decision' => $originalDecision->toArray(),
                'effective_decision' => $effectiveDecision->toArray(),
                'reason' => $reason,
            ],
        ];
    }

    /**
     * FlowAegis phase observability (scores, decisions) for traces and smoke reporting.
     *
     * @param  array<string, mixed>  $detail
     */
    public function recordFlowAegisTrace(string $phase, array $detail): void
    {
        $this->steps[] = [
            'step' => 'flow_aegis:'.$phase,
            'detail' => $detail,
        ];
    }

    /**
     * Read-only legacy intents skip the Kairon gate but still invoke Aeron in {@see FlowChatExecutionPipeline::run}.
     *
     * @param  'run'|'preflight'  $phase
     */
    public function recordReadOnlyShortCircuit(string $phase, string $legacyIntentName): void
    {
        $this->kaironStatus = 'skipped';
        $this->kaironReason = 'read_only_intent';
        $this->kaironDecision = [
            'status' => 'skipped',
            'reason' => 'read_only_intent',
            'phase' => $phase,
            'legacy_intent' => $legacyIntentName,
        ];
        $this->steps[] = [
            'step' => 'kairon_skipped_read_only',
            'detail' => [
                'phase' => $phase,
                'legacyIntent' => $legacyIntentName,
            ],
        ];
    }

    public function markAeronInvoked(): void
    {
        $this->aeronInvoked = true;
        $this->steps[] = [
            'step' => 'aeron',
            'detail' => ['invoked' => true],
        ];
    }

    public function markSealValid(?bool $valid): void
    {
        $this->sealValid = $valid;
    }

    /**
     * Populate v1.1 structured fields after pipeline + finalize (FlowCrewOrchestrator).
     *
     * @param  array{type?: string, text?: string, data?: array<string, mixed>}  $response
     */
    public function finalizeStructuredTraceV11(array $response): void
    {
        $this->aegisPreSnapshot = is_array($this->flowAegisPhases['pre_intent'] ?? null)
            ? $this->flowAegisPhases['pre_intent']
            : null;
        $this->aegisPostIonaSnapshot = is_array($this->flowAegisPhases['post_iona'] ?? null)
            ? $this->flowAegisPhases['post_iona']
            : null;
        $this->aegisPostSnapshot = is_array($this->flowAegisSummary)
            ? $this->flowAegisSummary
            : null;

        $type = (string) ($response['type'] ?? '');
        $this->executionStatus = match (true) {
            $this->aeronInvoked && $type === 'error' => 'error',
            $this->aeronInvoked => 'executed',
            $this->domMutationViaUi && $type === 'error' => 'error',
            $this->domMutationViaUi => 'executed',
            $this->kaironStatus === 'blocked' => 'blocked',
            $this->kaironStatus === 'requires_confirmation' => 'confirm',
            default => 'none',
        };

        $flags = [];
        if ($this->flowAegisSummary !== null) {
            $an = $this->flowAegisSummary['anomalies'] ?? [];
            if (is_array($an)) {
                foreach ($an as $a) {
                    if (is_string($a) && $a !== '') {
                        $flags[] = $a;
                    }
                }
            }
        }
        $buf = $this->flowAegisBuffer;
        if ($buf !== null) {
            foreach ($buf->signals as $sig) {
                $flags[] = $sig->type;
            }
        }
        $this->aegisFlags = array_values(array_unique($flags));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $out = [
            'input' => $this->input,
            'normalized_post_iona' => $this->normalizedPostIona,
            'kairon_status' => $this->kaironStatus,
            'kairon_reason' => $this->kaironReason,
            'aeron_invoked' => $this->aeronInvoked,
            'steps' => $this->steps,
            'trace_steps_count' => count($this->steps),
            'flow_aegis_phases' => $this->flowAegisPhases,
            'flow_aegis' => $this->flowAegisResult?->toArray(),
            'flow_aegis_summary' => $this->flowAegisSummary,
            'intent' => $this->traceOriginalIntent,
            'bridge_intent' => $this->bridgeIntent,
            'decision' => $this->traceDecision,
            'aegis_pre' => $this->aegisPreSnapshot,
            'aegis_post_iona' => $this->aegisPostIonaSnapshot,
            'execution_status' => $this->executionStatus,
            'aegis_post' => $this->aegisPostSnapshot,
            'seal_valid' => $this->sealValid,
            'dom_mutation_via_ui' => $this->domMutationViaUi,
            'flow_trace_id' => $this->flowTraceId,
            'intent_original' => $this->traceOriginalIntent,
            'intent_after_iona' => $this->intentAfterIona,
            'kairon_decision' => $this->kaironDecision,
            'execution_started' => $this->executionStarted,
            'execution_completed' => $this->executionCompleted,
            'aegis_flags' => $this->aegisFlags,
        ];
        if ($this->flowAegisSummary !== null && isset($this->flowAegisSummary['final_scores']) && is_array($this->flowAegisSummary['final_scores'])) {
            $out['final_scores'] = $this->flowAegisSummary['final_scores'];
        }
        $buf = $this->flowAegisBuffer;
        if ($buf !== null && $buf->signals !== []) {
            $out['flow_aegis_all_signals'] = array_map(
                static fn (FlowAegisSignal $s): array => $s->toArray(),
                $buf->signals,
            );
        }
        if ($this->flowAegisPerf !== null) {
            $out['flow_aegis_perf'] = $this->flowAegisPerf;
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $pack
     * @return array<string, mixed>
     */
    private static function packSnapshot(array $pack): array
    {
        $out = [];
        if (isset($pack['normalized']) && is_array($pack['normalized'])) {
            $out['normalized_pre_iona'] = $pack['normalized'];
        }
        if (isset($pack['normalized_commands']) && is_array($pack['normalized_commands'])) {
            $out['has_normalized_commands'] = $pack['normalized_commands'] !== [];
        }
        if (isset($pack['flowchat_control']) && is_array($pack['flowchat_control'])) {
            $out['flowchat_control'] = $pack['flowchat_control'];
        }

        return $out;
    }
}
