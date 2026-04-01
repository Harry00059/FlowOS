<?php

declare(strict_types=1);

namespace App\Services\FlowCrew;

use App\Services\FlowCrew\Execution\Expected\FlowAegisExpectedOutcomeRegistry;
use App\Services\FlowCrew\Execution\FlowAegisVerifierRegistry;
use App\Services\FlowCrew\FlowAegis\AegisCore;
use App\Services\FlowCrew\FlowAegis\AegisSignals;
use App\Services\FlowCrew\FlowAegis\AegisVerifier;
use App\Services\FlowCrew\FlowAegis\Db\FlowAegisDbGuardSupport;
use App\Services\FlowCrew\FlowAegis\FlowAegisDetectorRegistry as AegisDetectorRegistry;
use App\Services\FlowCrew\FlowAegis\FlowAegisScoringEngine;
use App\Services\FlowCrew\FlowAegis\FlowAegisSignal;
use App\Services\Kairon\KaironDecision;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;

/**
 * Detector-driven advisory integrity layer: delegates to AegisCore (validation / permissions),
 * AegisSignals (anomaly / drift / ambiguity), and AegisVerifier (post-execution DB validation).
 */
final class FlowAegis
{
    public const AEGIS_CONFIRMATION_REASON = 'Confirmation required due to risk or ambiguity in this request (FlowAegis integrity check).';

    public const AEGIS_STRONG_CONFIRMATION_REASON = 'High-risk request requires explicit confirmation before execution (FlowAegis).';

    public const POST_EXECUTION_TRUTH_ADVISORY = 'FlowAegis recommends confirmation for follow-up: post-execution truth score is low or a severe truth violation was detected.';

    public const INTERVENTION_ALLOW = 'allow';

    public const INTERVENTION_CONFIRM = 'confirm';

    public const INTERVENTION_BLOCK = 'block';

    public const INTERVENTION_DEFER = 'defer';

    private readonly AegisCore $core;

    private readonly AegisSignals $signals;

    private readonly AegisVerifier $verifier;

    public function __construct(
        FlowAegisVerifierRegistry $verifierRegistry,
        AegisDetectorRegistry $detectorRegistry,
        FlowAegisDbGuardSupport $dbGuard,
        FlowAegisExpectedOutcomeRegistry $expectedOutcomeRegistry,
    ) {
        $this->signals = new AegisSignals($detectorRegistry);
        $this->core = new AegisCore($dbGuard, $this->signals);
        $this->verifier = new AegisVerifier(
            $verifierRegistry,
            $dbGuard,
            $expectedOutcomeRegistry,
            $this->signals,
            $this->core,
            self::POST_EXECUTION_TRUTH_ADVISORY,
        );
    }

    public function beginAssessment(FlowCrewTrace $trace): void
    {
        $this->core->beginAssessment($trace);
    }

    /**
     * Read-only Aeron preflight guard (FlowCrew v1.1).
     *
     * @param  array<string, mixed>  $intent
     * @return array{allowed: bool, reason: ?string, pre_read_guard?: array<string, mixed>}
     */
    public function preReadGuard(Authenticatable $user, array $intent, Request $request): array
    {
        return $this->core->preReadGuard($user, $intent, $request);
    }

    /**
     * @param  array{intent:string,entity:string,entity_id:int|null,payload:array<string,mixed>,confidence:float}  $legacyIntent
     * @param  array<string, mixed>  $pack
     */
    public function preIntent(FlowCrewTrace $trace, string $rawMessage, array $legacyIntent, array $pack): void
    {
        if (! $this->core->isEnabled()) {
            $this->core->ensureBuffer($trace);

            return;
        }
        $this->core->ensureBuffer($trace);
        $this->signals->preIntent($trace, $rawMessage, $legacyIntent, $pack);
    }

    /**
     * @param  array{intent:string,entity:string,entity_id:int|null,payload:array<string,mixed>,confidence:float}  $legacyIntent
     * @param  array<string, mixed>  $pack
     */
    public function postIona(FlowCrewTrace $trace, array $pack, string $rawMessage, array $legacyIntent): void
    {
        $this->core->ensureBuffer($trace);
        if (! $this->core->isEnabled()) {
            return;
        }

        $this->signals->postIona($trace, $pack, $rawMessage, $legacyIntent);
    }

    /**
     * @param  array{intent:string,entity:string,entity_id:int|null,payload:array<string,mixed>,confidence:float}  $legacyIntent
     * @param  array<string, mixed>  $pack
     */
    public function preExecutionGuard(FlowCrewTrace $trace, array $pack, array $legacyIntent): void
    {
        $this->core->preExecutionGuard($trace, $pack, $legacyIntent);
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
    ): KaironDecision {
        $this->core->ensureBuffer($trace);
        if (! $this->core->isEnabled()) {
            $trace->flowAegisPhases['kairon_effective'] = $gateDecision->toArray();

            return $gateDecision;
        }

        if ($gateDecision->isApproved() && $this->isFlowCrewConfirmationReplayIntent($legacyIntent)) {
            $trace->flowAegisPhases['kairon_effective'] = $gateDecision->toArray();
            $trace->recordFlowAegisTrace('kairon_oversight', ['skipped' => 'confirmation_replay']);

            return $gateDecision;
        }

        return $this->signals->applyKaironOversight(
            $trace,
            $gateDecision,
            $pack,
            $rawMessage,
            $legacyIntent,
            self::AEGIS_CONFIRMATION_REASON,
            self::AEGIS_STRONG_CONFIRMATION_REASON,
        );
    }

    /**
     * @param  array{type: string, text: string, data: array<string, mixed>, actions: array<int, array<string, mixed>>}  $response
     * @param  array{intent:string,entity:string,entity_id:int|null,payload:array<string,mixed>,confidence:float}  $legacyIntent
     */
    public function assessWithoutExecutionAndFinalize(
        FlowCrewTrace $trace,
        string $rawMessage,
        array $legacyIntent,
        array $pack,
        array $response,
    ): FlowAegisResult {
        if ($trace->crewContext === null) {
            throw new \InvalidArgumentException('FlowCrewTrace::crewContext is required before assessWithoutExecutionAndFinalize.');
        }

        $this->beginAssessment($trace);
        if (is_array($pack['normalized'] ?? null) && $trace->normalizedPostIona === null) {
            $trace->normalizedPostIona = $pack['normalized'];
        }

        $this->preIntent($trace, $rawMessage, $legacyIntent, $pack);
        $this->postIona($trace, $pack, $rawMessage, $legacyIntent);

        return $this->finalize($trace, $response, $legacyIntent);
    }

    /**
     * @param  array{type: string, text: string, data: array<string, mixed>, actions: array<int, array<string, mixed>>}  $response
     * @param  array{intent:string,entity:string,entity_id:int|null,payload:array<string,mixed>,confidence:float}  $legacyIntent
     */
    public function postExecution(FlowCrewTrace $trace, array $response, array $legacyIntent): void
    {
        $this->verifier->postExecution($trace, $response, $legacyIntent);
    }

    /**
     * @param  array{type: string, text: string, data: array<string, mixed>, actions: array<int, array<string, mixed>>}  $response
     * @param  array{intent:string,entity:string,entity_id:int|null,payload:array<string,mixed>,confidence:float}  $legacyIntent
     */
    public function finalize(FlowCrewTrace $trace, array $response, array $legacyIntent): FlowAegisResult
    {
        return $this->verifier->finalize($trace, $response, $legacyIntent);
    }

    /**
     * @param  array{type: string, text: string, data?: array<string, mixed>, actions?: array<int, mixed>}  $response
     * @return array{
     *     outcome: string,
     *     strong_confirm: bool,
     *     reason: string,
     *     rule_codes: list<string>,
     *     risk_score: float,
     *     truth_score: float,
     *     execution_verified: ?bool,
     *     signal_types: list<string>
     * }
     */
    public function decideOutcome(FlowCrewTrace $trace, array $response): array
    {
        $b = $trace->flowAegisBuffer;
        if (! $this->core->isEnabled() || $b === null) {
            return [
                'outcome' => self::INTERVENTION_ALLOW,
                'strong_confirm' => false,
                'reason' => 'flow_aegis_disabled_or_no_buffer',
                'rule_codes' => [],
                'risk_score' => 0.0,
                'truth_score' => 1.0,
                'execution_verified' => null,
                'signal_types' => [],
            ];
        }

        $scores = FlowAegisScoringEngine::aggregate($b->signals);
        $truthBundle = FlowAegisScoringEngine::truthFromBuffer($b);
        $risk = (float) $scores['risk_score'];
        $truth = (float) $truthBundle['truth_score'];
        $signalTypes = array_values(array_unique(array_map(
            static fn (FlowAegisSignal $s): string => $s->type,
            $b->signals,
        )));

        $hasHighImpact = in_array('high_impact_action', $signalTypes, true);
        $hasMissingEntity = count(array_intersect(
            $signalTypes,
            ['missing_entity_post_iona', 'entity_resolver_pending'],
        )) > 0;
        $forceEntityConfirm = $hasHighImpact && $hasMissingEntity;

        $strong = $risk >= 0.6 || $forceEntityConfirm;
        $confirm = $strong || $risk >= 0.3 || $truth < 0.5 || $forceEntityConfirm;

        $ruleCodes = [];
        if ($risk >= 0.6) {
            $ruleCodes[] = 'risk_ge_0_6';
        } elseif ($risk >= 0.3) {
            $ruleCodes[] = 'risk_ge_0_3';
        }
        if ($forceEntityConfirm) {
            $ruleCodes[] = 'high_impact_and_missing_entity';
        }
        if ($truth < 0.5) {
            $ruleCodes[] = 'truth_lt_0_5';
        }

        $outcome = $confirm ? self::INTERVENTION_CONFIRM : self::INTERVENTION_ALLOW;
        $reason = $confirm
            ? ('intervention_confirm:'.implode(',', array_values(array_unique($ruleCodes))))
            : 'intervention_allow';

        return [
            'outcome' => $outcome,
            'strong_confirm' => $strong,
            'reason' => $reason,
            'rule_codes' => array_values(array_unique($ruleCodes)),
            'risk_score' => $risk,
            'truth_score' => $truth,
            'execution_verified' => $this->verifier->resolveExecutionVerifiedForFinalize($b, $trace, $response),
            'signal_types' => $signalTypes,
        ];
    }

    /**
     * @param  array{type: string, text: string, data: array<string, mixed>, actions: array<int, array<string, mixed>>}  $response
     * @param  array{intent:string,entity:string,entity_id:int|null,payload:array<string,mixed>,confidence:float}  $legacyIntent
     * @return array{type: string, text: string, data: array<string, mixed>, actions: array<int, array<string, mixed>>}
     */
    public function applyLastMileIntervention(FlowCrewTrace $trace, array $response, array $legacyIntent): array
    {
        unset($legacyIntent);
        if (! $this->core->isEnabled() || ! (bool) config('flowaegis.last_mile_enforcement', true)) {
            return $response;
        }

        $decision = $this->decideOutcome($trace, $response);
        $this->recordInterventionDecision($trace, $decision);

        if ($decision['outcome'] !== self::INTERVENTION_CONFIRM) {
            return $response;
        }

        if (($response['type'] ?? '') === 'error') {
            return $response;
        }

        $textReason = $decision['strong_confirm']
            ? self::AEGIS_STRONG_CONFIRMATION_REASON
            : self::AEGIS_CONFIRMATION_REASON;

        $b = $this->core->ensureBuffer($trace);
        $b->anomalies[] = 'aegis_last_mile_advisory';
        $b->anomalies = array_values(array_unique($b->anomalies));

        $oldData = isset($response['data']) && is_array($response['data']) ? $response['data'] : [];
        $advisory = [
            'recommend_confirmation' => true,
            'reason' => $textReason,
            'strong' => $decision['strong_confirm'],
            'rule_codes' => $decision['rule_codes'],
            'risk_score' => $decision['risk_score'],
            'truth_score' => $decision['truth_score'],
        ];
        $response['data'] = array_merge($oldData, [
            'flow_aegis_last_mile_advisory' => $advisory,
        ]);

        $trace->steps[] = [
            'step' => 'flow_aegis_last_mile',
            'detail' => [
                'intervention' => $decision,
                'advisory_only' => true,
            ],
        ];

        return $response;
    }

    /**
     * @param  array<string, mixed>  $decision  {@see decideOutcome()}
     */
    private function recordInterventionDecision(FlowCrewTrace $trace, array $decision): void
    {
        $trace->flowAegisPhases['intervention_decision'] = $decision;
        $trace->recordFlowAegisTrace('intervention_decision', $decision);
    }

    /**
     * @param  array{intent:string,entity:string,entity_id:int|null,payload:array<string,mixed>,confidence:float}  $legacyIntent
     */
    private function isFlowCrewConfirmationReplayIntent(array $legacyIntent): bool
    {
        $payload = $legacyIntent['payload'] ?? null;
        if (! is_array($payload)) {
            return false;
        }
        $replay = $payload['_flowcrew_confirmation_replay'] ?? null;
        $via = is_array($replay) ? (string) ($replay['via'] ?? '') : '';

        return is_array($replay)
            && ($via === 'confirm_token' || $via === 'flowchat_confirm_cache')
            && is_string($replay['consumed_at'] ?? null)
            && trim((string) $replay['consumed_at']) !== '';
    }
}
