<?php

declare(strict_types=1);

namespace Tests\Unit\FlowCrew;

use App\Services\FlowCrew\FlowAegis\FlowAegisScoringEngine;
use App\Services\FlowCrew\FlowAegis\FlowAegisSignal;
use App\Services\FlowCrew\FlowAegisBuffer;
use Tests\TestCase;

final class FlowAegisScoringEngineTest extends TestCase
{
    public function test_delete_all_style_dual_high_impact_reaches_high_risk_band(): void
    {
        $signals = [
            new FlowAegisSignal('high_impact_action', FlowAegisSignal::SEVERITY_HIGH, 0.9, 'pre', 'pre_intent'),
            new FlowAegisSignal('high_impact_action', FlowAegisSignal::SEVERITY_HIGH, 0.92, 'k', 'kairon'),
        ];
        $agg = FlowAegisScoringEngine::aggregate($signals);
        self::assertGreaterThanOrEqual(0.7, $agg['risk_score']);
        self::assertLessThanOrEqual(1.0, $agg['risk_score']);
    }

    public function test_vague_reference_dual_bucket_metas_ambiguous_bar_and_intervenes(): void
    {
        $signals = [
            new FlowAegisSignal('vague_reference', FlowAegisSignal::SEVERITY_HIGH, 0.75, 'v', 'pre_intent'),
        ];
        $agg = FlowAegisScoringEngine::aggregate($signals);
        self::assertSame(0.3, $agg['risk_score']);
        self::assertSame(0.3, $agg['ambiguity_score']);
        self::assertGreaterThanOrEqual(
            0.4,
            $agg['risk_score'] + $agg['ambiguity_score'],
            'stacked exposure crosses ambiguous band (0.3+0.3)',
        );
        self::assertTrue(
            FlowAegisScoringEngine::shouldDowngrade($agg['risk_score'], $agg['ambiguity_score']),
        );
    }

    public function test_calibrated_weights_sum_before_global_cap(): void
    {
        $signals = [
            new FlowAegisSignal('high_impact_action', FlowAegisSignal::SEVERITY_HIGH, 1.0, 'a', 'pre_intent'),
            new FlowAegisSignal('confidence_gap_large', FlowAegisSignal::SEVERITY_HIGH, 0.5, 'b', 'post_iona'),
            new FlowAegisSignal('missing_entity_post_iona', FlowAegisSignal::SEVERITY_HIGH, 0.7, 'c', 'post_iona'),
        ];
        $agg = FlowAegisScoringEngine::aggregate($signals);
        self::assertSame(1.0, $agg['risk_score']);
        self::assertGreaterThanOrEqual(0.4, $agg['ambiguity_score']);
    }

    public function test_entity_resolver_pending_stacked_downgrade(): void
    {
        $signals = [
            new FlowAegisSignal('entity_resolver_pending', FlowAegisSignal::SEVERITY_HIGH, 0.8, 'p', 'pre_intent'),
        ];
        $agg = FlowAegisScoringEngine::aggregate($signals);
        self::assertSame(0.3, $agg['risk_score']);
        self::assertSame(0.3, $agg['ambiguity_score']);
        self::assertTrue(
            FlowAegisScoringEngine::shouldDowngrade($agg['risk_score'], $agg['ambiguity_score']),
        );
    }

    public function test_truth_score_applies_confidence_gap_penalty_once(): void
    {
        $b = new FlowAegisBuffer;
        $b->addSignals([
            new FlowAegisSignal('confidence_gap_large', FlowAegisSignal::SEVERITY_HIGH, 0.4, 'a', 'post_iona'),
            new FlowAegisSignal('confidence_gap_large', FlowAegisSignal::SEVERITY_HIGH, 0.5, 'b', 'post_iona'),
        ]);
        $t = FlowAegisScoringEngine::truthScoreFromSignals($b);
        self::assertEqualsWithDelta(0.8, $t['truth_score'], 1e-9);
    }

    public function test_truth_score_confidence_gap_combines_with_ambiguity_penalty(): void
    {
        $b = new FlowAegisBuffer;
        $b->addSignals([
            new FlowAegisSignal('ambiguous_entity', FlowAegisSignal::SEVERITY_MEDIUM, 0.5, 'a', 'pre_intent'),
            new FlowAegisSignal('confidence_gap_large', FlowAegisSignal::SEVERITY_HIGH, 0.35, 'b', 'post_iona'),
        ]);
        $t = FlowAegisScoringEngine::truthScoreFromSignals($b);
        self::assertEqualsWithDelta(0.6, $t['truth_score'], 1e-9);
    }
}
