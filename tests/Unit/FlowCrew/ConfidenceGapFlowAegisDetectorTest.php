<?php

declare(strict_types=1);

namespace Tests\Unit\FlowCrew;

use App\Models\Employee;
use App\Services\FlowCrew\FlowAegis\Detectors\ConfidenceGapFlowAegisDetector;
use App\Services\FlowCrew\FlowAegis\FlowAegisSignal;
use App\Services\FlowCrew\FlowAegisBuffer;
use App\Services\FlowCrew\FlowCrewContext;
use App\Services\FlowCrew\FlowCrewTrace;
use Illuminate\Http\Request;
use Tests\TestCase;

final class ConfidenceGapFlowAegisDetectorTest extends TestCase
{
    public function test_asymmetric_low_legacy_emits_confidence_gap_at_threshold(): void
    {
        $detector = new ConfidenceGapFlowAegisDetector;
        $trace = new FlowCrewTrace;
        $trace->normalizedPostIona = ['confidence' => 0.35, 'entities' => []];

        $legacy = [
            'intent' => 'UNKNOWN',
            'entity' => '',
            'entity_id' => null,
            'payload' => [],
            'confidence' => 0.0,
        ];
        $ctx = $this->makeContext($legacy, 'do something about the order thing');

        $s = $detector->analyze($ctx, $trace);
        self::assertNotNull($s);
        self::assertSame('confidence_gap_large', $s->type);
        self::assertSame('asymmetric_low_legacy', $s->meta['subtype'] ?? null);
    }

    public function test_symmetric_large_gap_still_emits_when_legacy_not_low(): void
    {
        $detector = new ConfidenceGapFlowAegisDetector;
        $trace = new FlowCrewTrace;
        $trace->normalizedPostIona = ['confidence' => 0.4, 'entities' => []];

        $legacy = [
            'intent' => 'UNKNOWN',
            'entity' => '',
            'entity_id' => null,
            'payload' => [],
            'confidence' => 0.85,
        ];
        $ctx = $this->makeContext($legacy, 'clear message');

        $s = $detector->analyze($ctx, $trace);
        self::assertNotNull($s);
        self::assertSame('confidence_gap_large', $s->type);
        self::assertSame('symmetric', $s->meta['subtype'] ?? null);
    }

    public function test_vague_mutation_fallback_when_numeric_gaps_do_not_fire(): void
    {
        $detector = new ConfidenceGapFlowAegisDetector;
        $trace = new FlowCrewTrace;
        $trace->normalizedPostIona = ['confidence' => 0.55, 'entities' => []];

        $trace->flowAegisBuffer = new FlowAegisBuffer;
        $trace->flowAegisBuffer->addSignals([
            new FlowAegisSignal('ambiguous_entity', FlowAegisSignal::SEVERITY_MEDIUM, 0.55, 'pre', 'pre_intent'),
        ]);

        $legacy = [
            'intent' => 'UPDATE_STATUS',
            'entity' => 'order',
            'entity_id' => null,
            'payload' => [],
            'confidence' => 0.55,
        ];
        $ctx = $this->makeContext($legacy, 'do something about the order thing');

        $s = $detector->analyze($ctx, $trace);
        self::assertNotNull($s);
        self::assertSame('confidence_gap_large', $s->type);
        self::assertEqualsWithDelta(0.3, $s->confidence, 1e-9);
        self::assertSame('vague_mutation_fallback', $s->meta['subtype'] ?? null);
    }

    public function test_buffer_dedupes_second_confidence_gap_large(): void
    {
        $b = new FlowAegisBuffer;
        $b->addSignals([
            new FlowAegisSignal('confidence_gap_large', FlowAegisSignal::SEVERITY_HIGH, 0.5, 'a', 'post_iona'),
            new FlowAegisSignal('confidence_gap_large', FlowAegisSignal::SEVERITY_MEDIUM, 0.3, 'b', 'post_iona'),
        ]);
        self::assertCount(1, $b->signals);
    }

    /**
     * @param  array{intent:string,entity:string,entity_id:int|null,payload:array<string,mixed>,confidence:float}  $legacy
     */
    private function makeContext(array $legacy, string $message): FlowCrewContext
    {
        $user = new Employee;
        $req = Request::create('/flow-chat', 'POST', []);

        return new FlowCrewContext($user, $req, [], $legacy, $message, []);
    }
}
