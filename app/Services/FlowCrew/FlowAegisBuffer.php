<?php

declare(strict_types=1);

namespace App\Services\FlowCrew;

use App\Services\FlowCrew\FlowAegis\FlowAegisSignal;

/**
 * Per-execution mutable state for FlowAegis (stored on FlowCrewTrace — not on the service singleton).
 *
 * @internal
 */
final class FlowAegisBuffer
{
    /** @var list<string> */
    public array $anomalies = [];

    /** @var list<FlowAegisSignal> */
    public array $signals = [];

    /** @var array{is_verified: bool, reason: string, anomalies?: list<string>}|null */
    public ?array $lastVerificationResult = null;

    public float $driftScore = 0.0;

    public float $ambiguityScore = 0.0;

    /** @var 'low'|'medium'|'high' */
    public string $riskFromSignals = FlowAegisResult::RISK_LOW;

    public string $decisionOverride = FlowAegisResult::OVERRIDE_NONE;

    public ?bool $executionVerified = null;

    /** Set when {@see FlowAegis::postExecution} runs (HTTP execution path attempted verification). */
    public bool $executionAttempted = false;

    /** |legacy intent confidence − post-IONA confidence| when both known. */
    public ?float $confidenceGap = null;

    /** @var array<string, mixed>|null */
    public ?array $dbSnapshotBefore = null;

    /** @var array<string, mixed>|null */
    public ?array $dbSnapshotAfter = null;

    /** @var array<string, mixed>|null */
    public ?array $dbDiff = null;

    /**
     * Structured truth violations from expected-outcome vs DB diff (post_execution_guard).
     *
     * @var list<array<string, mixed>>
     */
    public array $expectedOutcomeViolations = [];

    /**
     * Populated during {@see FlowAegis::finalize} from `flow_aegis_meta` on the response
     * (HTTP status, execution_path, payload_type).
     *
     * @var array{http_status?: int, execution_path?: string, payload_type?: string}
     */
    public array $lastFinalizeResponseMeta = [];

    /**
     * @param  list<FlowAegisSignal>  $signals
     */
    public function addSignals(array $signals): void
    {
        foreach ($signals as $s) {
            if ($s->type === 'confidence_gap_large' && $this->hasConfidenceGapLargeSignal()) {
                continue;
            }
            $this->signals[] = $s;
            $this->anomalies[] = $s->type;
        }
        $this->anomalies = array_values(array_unique($this->anomalies));
    }

    private function hasConfidenceGapLargeSignal(): bool
    {
        foreach ($this->signals as $existing) {
            if ($existing->type === 'confidence_gap_large') {
                return true;
            }
        }

        return false;
    }
}
