<?php

declare(strict_types=1);

namespace Tests\Unit\FlowCrew;

use App\Services\FlowCrew\FlowAegis;
use App\Services\FlowCrew\FlowAegis\FlowAegisSignal;
use App\Services\FlowCrew\FlowAegisBuffer;
use App\Services\FlowCrew\FlowAegisResult;
use App\Services\FlowCrew\FlowCrewTrace;
use Tests\TestCase;

final class FlowAegisInterventionContractTest extends TestCase
{
    public function test_decide_outcome_confirm_when_risk_ge_0_3(): void
    {
        $aegis = app(FlowAegis::class);
        $trace = new FlowCrewTrace;
        $trace->flowAegisBuffer = new FlowAegisBuffer;
        $trace->flowAegisBuffer->addSignals([
            new FlowAegisSignal('vague_reference', FlowAegisSignal::SEVERITY_HIGH, 1.0, 'v', 'pre_intent'),
        ]);

        $d = $aegis->decideOutcome($trace, ['type' => 'selection', 'text' => 'x', 'data' => [], 'actions' => []]);
        self::assertSame(FlowAegis::INTERVENTION_CONFIRM, $d['outcome']);
        self::assertGreaterThanOrEqual(0.3, $d['risk_score']);
    }

    public function test_decide_outcome_strong_when_risk_ge_0_6(): void
    {
        $aegis = app(FlowAegis::class);
        $trace = new FlowCrewTrace;
        $trace->flowAegisBuffer = new FlowAegisBuffer;
        $trace->flowAegisBuffer->addSignals([
            new FlowAegisSignal('high_impact_action', FlowAegisSignal::SEVERITY_HIGH, 1.0, 'h', 'pre_intent'),
            new FlowAegisSignal('high_impact_action', FlowAegisSignal::SEVERITY_HIGH, 1.0, 'h2', 'kairon'),
        ]);

        $d = $aegis->decideOutcome($trace, ['type' => 'selection', 'text' => 'x', 'data' => [], 'actions' => []]);
        self::assertTrue($d['strong_confirm']);
        self::assertGreaterThanOrEqual(0.6, $d['risk_score']);
    }

    public function test_decide_outcome_force_entity_combo(): void
    {
        $aegis = app(FlowAegis::class);
        $trace = new FlowCrewTrace;
        $trace->flowAegisBuffer = new FlowAegisBuffer;
        $trace->flowAegisBuffer->addSignals([
            new FlowAegisSignal('high_impact_action', FlowAegisSignal::SEVERITY_HIGH, 1.0, 'h', 'pre_intent'),
            new FlowAegisSignal('entity_resolver_pending', FlowAegisSignal::SEVERITY_HIGH, 1.0, 'e', 'pre_intent'),
        ]);

        $d = $aegis->decideOutcome($trace, ['type' => 'selection', 'text' => 'x', 'data' => [], 'actions' => []]);
        self::assertSame(FlowAegis::INTERVENTION_CONFIRM, $d['outcome']);
        self::assertTrue($d['strong_confirm']);
        self::assertContains('high_impact_and_missing_entity', $d['rule_codes']);
    }

    public function test_apply_last_mile_attaches_advisory_without_overriding_response_type(): void
    {
        $aegis = app(FlowAegis::class);
        $trace = new FlowCrewTrace;
        $trace->flowAegisBuffer = new FlowAegisBuffer;
        $trace->flowAegisBuffer->addSignals([
            new FlowAegisSignal('high_impact_action', FlowAegisSignal::SEVERITY_HIGH, 1.0, 'h', 'pre_intent'),
            new FlowAegisSignal('high_impact_action', FlowAegisSignal::SEVERITY_HIGH, 1.0, 'h2', 'kairon'),
        ]);
        $trace->flowAegisResult = new FlowAegisResult(
            FlowAegisResult::TRUTH_ALIGNED,
            FlowAegisResult::RISK_HIGH,
            FlowAegisResult::OVERRIDE_NONE,
            [],
            false,
            0.0,
            0.0,
            null,
            1.0,
            1.0,
            ['db_verified' => 1, 'execution_verified' => 0, 'outcome_aligned' => 1],
        );
        $trace->flowAegisSummary = [
            'final_scores' => [
                'risk_score' => 1.0,
                'truth_score' => 1.0,
                'decision_override' => FlowAegisResult::OVERRIDE_NONE,
            ],
        ];

        $legacy = [
            'intent' => 'UPDATE_STATUS',
            'entity' => 'job',
            'entity_id' => 0,
            'payload' => [],
            'confidence' => 0.9,
        ];
        $response = [
            'type' => 'selection',
            'text' => 'Pick one',
            'data' => ['options' => []],
            'actions' => [],
        ];
        $out = $aegis->applyLastMileIntervention($trace, $response, $legacy);
        self::assertSame('selection', $out['type']);
        self::assertArrayHasKey('flow_aegis_last_mile_advisory', $out['data']);
        self::assertTrue($out['data']['flow_aegis_last_mile_advisory']['recommend_confirmation'] ?? false);
        self::assertSame(FlowAegisResult::OVERRIDE_NONE, $trace->flowAegisResult?->decisionOverride);
    }
}
