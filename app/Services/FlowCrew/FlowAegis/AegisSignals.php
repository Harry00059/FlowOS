<?php

declare(strict_types=1);

namespace App\Services\FlowCrew\FlowAegis;

use App\Services\FlowCrew\FlowAegisBuffer;
use App\Services\FlowCrew\FlowCrewTrace;
use App\Services\Kairon\KaironDecision;
use Illuminate\Support\Facades\Log;

/**
 * Anomaly, drift, and ambiguity detection phases (detector registry + scoring snapshots).
 */
final class AegisSignals
{
    public function __construct(
        private readonly FlowAegisDetectorRegistry $detectorRegistry,
    ) {}

    /**
     * @param  array{intent:string,entity:string,entity_id:int|null,payload:array<string,mixed>,confidence:float}  $legacyIntent
     * @param  array<string, mixed>  $pack
     */
    public function preIntent(FlowCrewTrace $trace, string $rawMessage, array $legacyIntent, array $pack): void
    {
        unset($rawMessage, $legacyIntent, $pack);
        $b = $trace->flowAegisBuffer;
        if ($b === null) {
            return;
        }
        $phaseSignals = $this->collectPhaseSignals('pre_intent', $trace, $b);
        $this->finalizePhaseSnapshot($trace, 'pre_intent', $phaseSignals, $b);
    }

    /**
     * @param  array{intent:string,entity:string,entity_id:int|null,payload:array<string,mixed>,confidence:float}  $legacyIntent
     * @param  array<string, mixed>  $pack
     */
    public function postIona(FlowCrewTrace $trace, array $pack, string $rawMessage, array $legacyIntent): void
    {
        unset($pack, $rawMessage);
        $b = $trace->flowAegisBuffer;
        if ($b === null) {
            return;
        }

        $legacyConf = isset($legacyIntent['confidence']) && is_numeric($legacyIntent['confidence'])
            ? (float) $legacyIntent['confidence']
            : null;
        $post = $trace->normalizedPostIona;
        $normConf = null;
        if ($post !== null && isset($post['confidence']) && is_numeric($post['confidence'])) {
            $normConf = (float) $post['confidence'];
        }
        if ($legacyConf !== null && $normConf !== null) {
            $b->confidenceGap = abs($legacyConf - $normConf);
        }

        $phaseSignals = $this->collectPhaseSignals('post_iona', $trace, $b);
        $this->syncBufferDerivedScores($b);
        $this->finalizePhaseSnapshot($trace, 'post_iona', $phaseSignals, $b);
    }

    /**
     * @return list<FlowAegisSignal>
     */
    public function collectPhaseSignals(string $phase, FlowCrewTrace $trace, FlowAegisBuffer $b): array
    {
        $ctx = $trace->crewContext;
        if ($ctx === null) {
            return [];
        }

        $new = $this->detectorRegistry->runPhase($phase, $ctx, $trace);
        $b->addSignals($new);

        return $new;
    }

    /**
     * @param  list<FlowAegisSignal>  $phaseSignals
     * @param  array<string, mixed>  $extra
     */
    public function finalizePhaseSnapshot(
        FlowCrewTrace $trace,
        string $phaseKey,
        array $phaseSignals,
        FlowAegisBuffer $b,
        array $extra = [],
    ): void {
        $agg = FlowAegisScoringEngine::aggregate($b->signals);
        $truthSnap = FlowAegisScoringEngine::truthScoreFromSignals($b);
        $truthMeta = FlowAegisScoringEngine::truthMetaForBuffer($b);
        $trace->flowAegisPhases[$phaseKey] = array_merge(
            $trace->flowAegisPhases[$phaseKey] ?? [],
            $extra,
            [
                'signals' => array_map(static fn (FlowAegisSignal $s): array => $s->toArray(), $phaseSignals),
                'scores' => array_merge([
                    'risk_score' => round($agg['risk_score'], 4),
                    'ambiguity_score' => round($agg['ambiguity_score'], 4),
                    'drift_score' => round($agg['drift_score'], 4),
                    'truth_assessment' => FlowAegisScoringEngine::truthAssessmentFromScore($truthSnap['truth_score']),
                    'risk_level' => $agg['risk_level'],
                ], $truthMeta),
            ],
        );
    }

    public function syncBufferDerivedScores(FlowAegisBuffer $b): void
    {
        $agg = FlowAegisScoringEngine::aggregate($b->signals);
        $b->driftScore = $agg['drift_score'];
        $b->ambiguityScore = $agg['ambiguity_score'];
        $b->riskFromSignals = $agg['risk_level'];
    }

    /**
     * @param  array<string, mixed>  $scores
     */
    public function buildOverrideReason(array $scores, FlowAegisBuffer $b, float $truthGateScore): string
    {
        $types = array_map(static fn (FlowAegisSignal $s): string => $s->type, $b->signals);

        return sprintf(
            'FlowAegis downgrade: risk_score=%.2f ambiguity_score=%.2f drift_score=%.2f truth_gate=%.2f signals=[%s]',
            $scores['risk_score'],
            $scores['ambiguity_score'],
            $scores['drift_score'],
            $truthGateScore,
            implode(', ', array_values(array_unique($types))),
        );
    }

    /**
     * @param  array{intent:string,entity:string,entity_id:int|null,payload:array<string,mixed>,confidence:float}  $legacyIntent
     * @param  array<string, mixed>  $pack
     */
    public function applyKaironOversight(
        FlowCrewTrace $trace,
        KaironDecision $gateDecision,
        array $pack,
        string $rawMessage,
        array $legacyIntent,
        string $aegisConfirmReason,
        string $aegisStrongConfirmReason,
    ): KaironDecision {
        unset($pack, $rawMessage);
        $b = $trace->flowAegisBuffer;
        if ($b === null) {
            $trace->flowAegisPhases['kairon_effective'] = $gateDecision->toArray();

            return $gateDecision;
        }

        $phaseSignals = $this->collectPhaseSignals('kairon', $trace, $b);
        $scores = FlowAegisScoringEngine::aggregate($b->signals);

        $truthGate = FlowAegisScoringEngine::truthScoreFromSignals($b)['truth_score'];
        $trace->flowAegisPhases['kairon_oversight_input'] = [
            'gate_status' => $gateDecision->status,
            'risk_score' => $scores['risk_score'],
            'ambiguity_score' => $scores['ambiguity_score'],
            'drift_score' => $scores['drift_score'],
            'truth_score' => $truthGate,
        ];

        $this->finalizePhaseSnapshot($trace, 'kairon', $phaseSignals, $b);
        $b->riskFromSignals = $scores['risk_level'];

        $riskScore = $scores['risk_score'];
        $intervene = $gateDecision->isApproved()
            && FlowAegisScoringEngine::shouldIntervene(
                $scores['risk_score'],
                $scores['ambiguity_score'],
                $truthGate,
                $b->signals,
            );

        $mode = strtolower(trim((string) config('flowaegis.mode', 'observe')));
        if ($mode === 'strict') {
            $mode = 'observe';
        }

        if ($intervene) {
            $b->anomalies[] = 'aegis_recommended_confirmation';
            $b->anomalies = array_values(array_unique($b->anomalies));

            $strongRisk = $riskScore >= FlowAegisScoringEngine::THRESHOLD_RISK_STRONG;
            $advisoryReason = $strongRisk ? $aegisStrongConfirmReason : $aegisConfirmReason;

            if ($mode === 'soft') {
                $trace->flowAegisPhases['intervention'] = [
                    'type' => 'confirmation_required',
                    'reason' => 'Aegis detected risk',
                    'scores' => $scores,
                ];
                $trace->flowAegisPhases['intervention_flag'] = true;

                $userId = (int) ($trace->input['user_id'] ?? 0);
                if ($userId <= 0 && $trace->crewContext !== null) {
                    $userId = (int) ($trace->crewContext->user->id ?? 0);
                }

                Log::info('flowaegis.intervention', [
                    'user_id' => $userId,
                    'intent' => (string) ($legacyIntent['intent'] ?? ''),
                    'scores' => $scores,
                ]);

                $trace->recordFlowAegisTrace('intervention', [
                    'type' => 'confirmation_required',
                    'scores' => $scores,
                    'truth_gate' => $truthGate,
                ]);

                $confirmDecision = KaironDecision::requiresConfirmation('Risk detected by FlowAegis', [], [
                    'source' => 'aegis',
                    'scores' => $scores,
                ]);

                $trace->flowAegisPhases['kairon_effective'] = $confirmDecision->toArray();

                return $confirmDecision;
            }

            $trace->flowAegisPhases['kairon_oversight_advisory'] = [
                'would_escalate' => true,
                'advisory_reason' => $advisoryReason,
                'strong_risk' => $strongRisk,
                'override_scores' => $scores,
                'truth_gate' => $truthGate,
            ];
            $trace->recordFlowAegisTrace('kairon_oversight_advisory', [
                'signal' => 'recommended_confirmation',
                'reason' => $this->buildOverrideReason($scores, $b, $truthGate),
                'advisory_copy' => $advisoryReason,
            ]);
        }

        $trace->flowAegisPhases['kairon_effective'] = $gateDecision->toArray();

        return $gateDecision;
    }

    /**
     * @param  list<array<string, mixed>>  $violations
     * @return list<FlowAegisSignal>
     */
    public function buildTruthViolationSignals(array $violations): array
    {
        $signals = [];
        foreach ($violations as $v) {
            $subtype = (string) ($v['subtype'] ?? 'unknown');
            $severity = match ($subtype) {
                'entity_mismatch', 'strict_mode_violation' => FlowAegisSignal::SEVERITY_HIGH,
                default => FlowAegisSignal::SEVERITY_MEDIUM,
            };
            $message = match ($subtype) {
                'missing_expected_change' => sprintf(
                    'Expected DB update for field "%s" did not occur.',
                    (string) ($v['field'] ?? ''),
                ),
                'field_mismatch' => sprintf(
                    'DB field "%s" does not match expected outcome.',
                    (string) ($v['field'] ?? ''),
                ),
                'entity_mismatch' => 'Target entity for DB verification does not match expected entities.',
                'unexpected_change' => sprintf(
                    'Unexpected DB change on field "%s".',
                    (string) ($v['field'] ?? ''),
                ),
                'strict_mode_violation' => (string) ($v['detail'] ?? 'Strict outcome mode violated.'),
                default => 'Truth violation detected.',
            };

            $meta = ['subtype' => $subtype];
            foreach (['field', 'expected', 'actual', 'detail'] as $k) {
                if (array_key_exists($k, $v)) {
                    $meta[$k] = $v[$k];
                }
            }

            $signals[] = new FlowAegisSignal(
                'truth_violation',
                $severity,
                1.0,
                $message,
                'post_execution_guard',
                $meta,
            );
        }

        return $signals;
    }

    /**
     * @param  list<FlowAegisSignal>  $phaseSignals
     */
    public function postExecutionSignalsThreatenIntegrity(array $phaseSignals): bool
    {
        foreach ($phaseSignals as $s) {
            if ($s->type === 'execution_mismatch' && $s->severity === FlowAegisSignal::SEVERITY_HIGH) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<FlowAegisSignal>  $signals
     */
    public function dominantSignalType(array $signals): string
    {
        if ($signals === []) {
            return 'none';
        }

        $order = [FlowAegisSignal::SEVERITY_HIGH => 3, FlowAegisSignal::SEVERITY_MEDIUM => 2, FlowAegisSignal::SEVERITY_LOW => 1];
        $best = 'unknown';
        $bestRank = 0;
        foreach ($signals as $s) {
            $r = $order[$s->severity] ?? 0;
            if ($r > $bestRank) {
                $bestRank = $r;
                $best = $s->type;
            }
        }

        return $best;
    }
}
