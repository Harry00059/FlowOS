<?php

declare(strict_types=1);

namespace App\Services\FlowCrew\FlowAegis;

use App\Services\FlowCrew\Execution\Expected\FlowAegisExpectedOutcomeComparator;
use App\Services\FlowCrew\Execution\Expected\FlowAegisExpectedOutcomeRegistry;
use App\Services\FlowCrew\Execution\FlowAegisVerifierRegistry;
use App\Services\FlowCrew\FlowAegis\Db\FlowAegisDbGuardSupport;
use App\Services\FlowCrew\FlowAegisBuffer;
use App\Services\FlowCrew\FlowAegisResult;
use App\Services\FlowCrew\FlowCrewTrace;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Post-execution verification, DB diff / truth checks, and finalize scoring for public FlowAegis results.
 */
final class AegisVerifier
{
    public function __construct(
        private readonly FlowAegisVerifierRegistry $verifierRegistry,
        private readonly FlowAegisDbGuardSupport $dbGuard,
        private readonly FlowAegisExpectedOutcomeRegistry $expectedOutcomeRegistry,
        private readonly AegisSignals $signals,
        private readonly AegisCore $core,
        private readonly string $postExecutionTruthAdvisory,
    ) {}

    /**
     * @param  array{type: string, text: string, data: array<string, mixed>, actions: array<int, array<string, mixed>>}  $response
     * @param  array{intent:string,entity:string,entity_id:int|null,payload:array<string,mixed>,confidence:float}  $legacyIntent
     */
    public function postExecution(FlowCrewTrace $trace, array $response, array $legacyIntent): void
    {
        $b = $this->core->ensureBuffer($trace);
        if (! $this->core->isEnabled()) {
            $b->executionVerified = true;
            $b->lastVerificationResult = [
                'is_verified' => true,
                'reason' => 'flow_aegis_disabled',
                'anomalies' => [],
            ];

            return;
        }

        $b->executionAttempted = true;

        $context = $trace->crewContext;
        $postIona = $trace->normalizedPostIona;

        $verifier = null;
        $vr = null;
        $verified = false;

        if ($context !== null) {
            $verifier = $this->verifierRegistry->resolve($context, $legacyIntent, $postIona);
        }

        if ($verifier !== null && $context !== null) {
            $vr = $verifier->verify($context, $response);
            $verified = $vr->isVerified;
            foreach ($vr->anomalies as $code) {
                $b->anomalies[] = $code;
            }
            $b->anomalies = array_values(array_unique($b->anomalies));
            $b->lastVerificationResult = [
                'is_verified' => $vr->isVerified,
                'reason' => $vr->reason,
                'anomalies' => $vr->anomalies,
            ];
        } else {
            $expectedId = (int) ($legacyIntent['entity_id'] ?? 0);
            $verified = $this->verifyEntityAlignment($response, $expectedId);
            if ($expectedId > 0 && ! $verified) {
                $b->anomalies[] = 'execution_entity_mismatch';
                $b->anomalies = array_values(array_unique($b->anomalies));
            }
            $b->lastVerificationResult = [
                'is_verified' => $verified,
                'reason' => $verified ? 'basic_entity_id_echo_check' : 'entity_id not echoed in response data',
                'anomalies' => $expectedId > 0 && ! $verified ? ['execution_entity_mismatch'] : [],
            ];
        }

        $phaseSignals = $this->signals->collectPhaseSignals('post_execution', $trace, $b);
        $integrityThreat = $this->signals->postExecutionSignalsThreatenIntegrity($phaseSignals);
        $preliminaryExecOk = $verified && ! $integrityThreat;

        $extra = [
            'execution_verified' => $preliminaryExecOk,
            'verifier' => $verifier !== null ? $verifier::class : null,
            'verification' => $b->lastVerificationResult,
        ];
        if ($verifier === null) {
            $extra['expected_entity_id'] = (int) ($legacyIntent['entity_id'] ?? 0) > 0
                ? (int) ($legacyIntent['entity_id'] ?? 0)
                : null;
        }

        $this->signals->finalizePhaseSnapshot($trace, 'post_execution', $phaseSignals, $b, $extra);
        $b->executionVerified = $preliminaryExecOk;

        try {
            if ($context !== null && Schema::hasTable('jobs') && $this->core->shouldRunDbGuardForIntent($legacyIntent)) {
                $entity = $this->dbGuard->resolveEntity($context, $legacyIntent);
                $tFetch = microtime(true);
                $after = $this->dbGuard->safeFetchEntityState($entity);
                $this->core->addPerfMs($trace, 'post_db_snapshot_ms', $tFetch);
                $b->dbSnapshotAfter = [
                    'entity' => $entity,
                    'state' => $after,
                ];
                $tDiff = microtime(true);
                $b->dbDiff = $this->dbGuard->computeSafeDiff($b->dbSnapshotBefore, $b->dbSnapshotAfter);
                $this->core->addPerfMs($trace, 'db_diff_compute_ms', $tDiff);

                $violations = [];
                $truthSignals = [];
                $expectedArr = null;
                if ($this->core->shouldRunExpectedOutcomeComparison($b, $legacyIntent)) {
                    $generator = $this->expectedOutcomeRegistry->resolve($context, $legacyIntent, $postIona);
                    if ($generator !== null) {
                        $postNorm = is_array($postIona) ? $postIona : [];
                        $expected = $generator->expect($context, $postNorm);
                        $expectedArr = $expected->toArray();
                        $beforeState = is_array($b->dbSnapshotBefore['state'] ?? null)
                            ? $b->dbSnapshotBefore['state']
                            : null;
                        $afterState = is_array($b->dbSnapshotAfter['state'] ?? null)
                            ? $b->dbSnapshotAfter['state']
                            : null;
                        $violations = FlowAegisExpectedOutcomeComparator::violations(
                            $expected,
                            $b->dbDiff,
                            $beforeState,
                            $afterState,
                            is_array($entity) ? $entity : null,
                        );
                    }
                }

                $b->expectedOutcomeViolations = $violations;
                $truthSignals = $this->signals->buildTruthViolationSignals($violations);
                $b->addSignals($truthSignals);

                $b->executionVerified = $preliminaryExecOk && $violations === [];

                $detectorSignals = $this->signals->collectPhaseSignals('post_execution_guard', $trace, $b);
                $allGuardSignals = array_merge($truthSignals, $detectorSignals);

                $guardExtra = [
                    'db_diff' => $b->dbDiff,
                    'actual_diff' => $b->dbDiff,
                    'violations' => $violations,
                ];
                if ($expectedArr !== null) {
                    $guardExtra['expected_outcome'] = $expectedArr;
                }

                $this->signals->finalizePhaseSnapshot($trace, 'post_execution_guard', $allGuardSignals, $b, $guardExtra);
            }
        } catch (\Throwable) {
            //
        }
    }

    /**
     * @param  array{type: string, text: string, data: array<string, mixed>, actions: array<int, array<string, mixed>>}  $response
     * @param  array{intent:string,entity:string,entity_id:int|null,payload:array<string,mixed>,confidence:float}  $legacyIntent
     */
    public function finalize(FlowCrewTrace $trace, array $response, array $legacyIntent): FlowAegisResult
    {
        $b = $this->core->ensureBuffer($trace);

        if (! $this->core->isEnabled()) {
            if ($b->executionVerified === null) {
                $b->executionVerified = true;
            }
            $truthBreakdown = [
                'db_verified' => 1,
                'execution_verified' => $b->executionVerified ? 1 : 0,
                'outcome_aligned' => 1,
            ];
            $neutral = new FlowAegisResult(
                FlowAegisResult::TRUTH_ALIGNED,
                FlowAegisResult::RISK_LOW,
                FlowAegisResult::OVERRIDE_NONE,
                [],
                (bool) $b->executionVerified,
                0.0,
                0.0,
                null,
                0.0,
                1.0,
                $truthBreakdown,
            );
            $trace->flowAegisSummary = [
                'total_signals' => 0,
                'dominant_risk_type' => 'none',
                'final_scores' => [
                    'risk_score' => 0.0,
                    'ambiguity_score' => 0.0,
                    'drift_score' => 0.0,
                    'truth_score' => 1.0,
                    'truth' => $truthBreakdown,
                    'truth_assessment' => FlowAegisResult::TRUTH_ALIGNED,
                    'risk_level' => FlowAegisResult::RISK_LOW,
                    'decision_override' => FlowAegisResult::OVERRIDE_NONE,
                    'execution_verified' => (bool) $b->executionVerified,
                ],
                'db_guard' => [
                    'pre_checked' => false,
                    'post_verified' => false,
                    'diff_present' => false,
                ],
                'post_execution_advisory' => [
                    'recommend_confirmation' => false,
                    'reason' => null,
                ],
                'flow_aegis_disabled' => true,
            ];
            $trace->flowAegisResult = $neutral;
            $trace->flowAegisPhases['all_signals_snapshot'] = ['signals' => []];
            $trace->flowAegisPhases['final'] = $neutral->toArray();
            $trace->recordFlowAegisTrace('finalize', [
                'risk_score' => 0.0,
                'truth_score' => 1.0,
                'decision_override' => FlowAegisResult::OVERRIDE_NONE,
                'execution_verified' => (bool) $b->executionVerified,
                'flow_aegis_disabled' => true,
                'signal_count' => 0,
            ]);

            return $neutral;
        }

        if ($b->executionVerified === null) {
            $expectedId = (int) ($legacyIntent['entity_id'] ?? 0);
            if ($trace->aeronInvoked) {
                if ($expectedId > 0) {
                    $context = $trace->crewContext;
                    $postIona = $trace->normalizedPostIona;
                    $verifier = $context !== null
                        ? $this->verifierRegistry->resolve($context, $legacyIntent, $postIona)
                        : null;

                    if ($verifier !== null && $context !== null) {
                        $vr = $verifier->verify($context, $response);
                        $b->executionVerified = $vr->isVerified;
                        foreach ($vr->anomalies as $code) {
                            $b->anomalies[] = $code;
                        }
                    } else {
                        $b->executionVerified = $this->verifyEntityAlignment($response, $expectedId);
                        if (! $b->executionVerified) {
                            $b->anomalies[] = 'execution_entity_mismatch';
                        }
                    }
                    $b->anomalies = array_values(array_unique($b->anomalies));
                } else {
                    $b->executionVerified = true;
                }
            } else {
                $b->executionVerified = null;
            }
        }

        $scores = FlowAegisScoringEngine::aggregate($b->signals);
        $risk = $scores['risk_level'];
        $truthBundle = FlowAegisScoringEngine::truthFromBuffer($b);
        $truth = FlowAegisScoringEngine::truthAssessmentFromScore($truthBundle['truth_score']);
        $execForResult = $this->resolveExecutionVerifiedForFinalize($b, $trace, $response);

        $truthBundle['truth']['execution_verified'] = $execForResult ? 1 : 0;

        $trace->flowAegisPhases['all_signals_snapshot'] = [
            'signals' => array_map(static fn (FlowAegisSignal $s): array => $s->toArray(), $b->signals),
        ];

        $diffPresent = $b->dbDiff !== null && $b->dbDiff['changed'] !== [];
        $adviseConfirmation = FlowAegisScoringEngine::shouldRecommendConfirmationAfterExecution($b);
        $trace->flowAegisSummary = [
            'total_signals' => count($b->signals),
            'dominant_risk_type' => $this->signals->dominantSignalType($b->signals),
            'final_scores' => [
                'risk_score' => round($scores['risk_score'], 4),
                'ambiguity_score' => round($scores['ambiguity_score'], 4),
                'drift_score' => round($scores['drift_score'], 4),
                'truth_score' => round($truthBundle['truth_score'], 4),
                'truth' => $truthBundle['truth'],
                'truth_assessment' => $truth,
                'risk_level' => $risk,
                'decision_override' => $b->decisionOverride,
                'execution_verified' => $execForResult,
            ],
            'db_guard' => [
                'pre_checked' => $b->dbSnapshotBefore !== null,
                'post_verified' => $b->dbSnapshotAfter !== null && $b->dbDiff !== null && ! ($b->dbDiff['missing'] ?? true),
                'diff_present' => $diffPresent,
            ],
            'post_execution_advisory' => [
                'recommend_confirmation' => $adviseConfirmation,
                'reason' => $adviseConfirmation ? $this->postExecutionTruthAdvisory : null,
            ],
        ];

        $result = new FlowAegisResult(
            $truth,
            $risk,
            $b->decisionOverride,
            array_values(array_unique($b->anomalies)),
            $execForResult,
            round($scores['drift_score'], 4),
            round($scores['ambiguity_score'], 4),
            $b->confidenceGap !== null ? round($b->confidenceGap, 4) : null,
            round($scores['risk_score'], 4),
            round($truthBundle['truth_score'], 4),
            $truthBundle['truth'],
        );

        $trace->flowAegisResult = $result;
        $trace->flowAegisPhases['final'] = $result->toArray();

        Log::debug('flow_aegis.finalize', [
            'signal_count' => count($b->signals),
            'risk_score' => round($scores['risk_score'], 4),
            'truth_score' => round($truthBundle['truth_score'], 4),
            'execution_attempted' => $b->executionAttempted,
            'execution_verified' => $execForResult,
            'decision_override' => $b->decisionOverride,
        ]);

        $trace->recordFlowAegisTrace('finalize', [
            'risk_score' => round($scores['risk_score'], 4),
            'truth_score' => round($truthBundle['truth_score'], 4),
            'decision_override' => $b->decisionOverride,
            'execution_verified' => $execForResult,
            'truth_assessment' => $truth,
            'risk_level' => $risk,
            'response_meta' => $b->lastFinalizeResponseMeta,
            'signal_count' => count($b->signals),
            'signal_types' => array_values(array_unique(array_map(
                static fn (FlowAegisSignal $s): string => $s->type,
                $b->signals,
            ))),
        ]);

        return $result;
    }

    /**
     * HTTP status, payload type, and execution path (from `flow_aegis_meta`) gate the public
     * execution_verified flag; buffer verifier output is required when execution was attempted.
     */
    public function resolveExecutionVerifiedForFinalize(FlowAegisBuffer $b, FlowCrewTrace $trace, array $response): bool
    {
        $meta = is_array($response['flow_aegis_meta'] ?? null) ? $response['flow_aegis_meta'] : [];

        $http = isset($meta['http_status']) ? (int) $meta['http_status'] : 0;
        if ($http === 0) {
            $http = (($response['type'] ?? '') === 'error') ? 400 : 200;
        }

        $path = isset($meta['execution_path']) ? (string) $meta['execution_path'] : '';
        if ($path === '') {
            $path = $b->executionAttempted ? 'executed' : 'no_execution';
        }

        $payloadType = isset($meta['payload_type']) ? (string) $meta['payload_type'] : (string) ($response['type'] ?? '');

        $b->lastFinalizeResponseMeta = [
            'http_status' => $http,
            'execution_path' => $path,
            'payload_type' => $payloadType,
        ];

        if ($http !== 200) {
            return false;
        }

        $unverifiedPaths = ['no_execution', 'fallback', 'selection', 'confirmation', 'blocked'];
        if (in_array($path, $unverifiedPaths, true)) {
            return false;
        }

        if (in_array($payloadType, ['fallback', 'confirmation', 'confirmation_required'], true)) {
            return false;
        }

        if (! $b->executionAttempted) {
            return false;
        }

        return $b->executionVerified === true;
    }

    /**
     * @param  array{type: string, text: string, data: array<string, mixed>, actions: array<int, array<string, mixed>>}  $response
     */
    public function verifyEntityAlignment(array $response, int $expectedId): bool
    {
        if ($expectedId <= 0) {
            return true;
        }

        $data = $response['data'] ?? [];
        if (! is_array($data)) {
            return false;
        }

        foreach (['job_id', 'entity_id', 'order_id', 'invoice_id'] as $key) {
            if (isset($data[$key]) && is_numeric($data[$key]) && (int) $data[$key] === $expectedId) {
                return true;
            }
        }

        return false;
    }
}
