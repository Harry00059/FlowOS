<?php

declare(strict_types=1);

namespace Tests\Unit\FlowCrew;

use App\Models\Employee;
use App\Services\FlowCrew\Execution\Expected\FlowAegisExpectedOutcomeRegistry;
use App\Services\FlowCrew\Execution\FlowAegisVerifierRegistry;
use App\Services\FlowCrew\FlowAegis;
use App\Services\FlowCrew\FlowAegis\Db\FlowAegisDbGuardSupport;
use App\Services\FlowCrew\FlowAegis\FlowAegisDetectorRegistry;
use App\Services\FlowCrew\FlowCrewContext;
use App\Services\FlowCrew\FlowCrewTrace;
use App\Services\Kairon\KaironDecision;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

final class FlowAegisTest extends TestCase
{
    protected function tearDown(): void
    {
        config(['flowaegis.mode' => 'observe']);
        parent::tearDown();
    }

    private function aegisNoVerifiersNoDetectors(): FlowAegis
    {
        return new FlowAegis(
            new FlowAegisVerifierRegistry([]),
            new FlowAegisDetectorRegistry([]),
            new FlowAegisDbGuardSupport,
            new FlowAegisExpectedOutcomeRegistry([]),
        );
    }

    /**
     * @param  array{intent:string,entity:string,entity_id:int|null,payload:array<string,mixed>,confidence:float}  $legacy
     */
    private function attachCrewContext(FlowCrewTrace $trace, array $legacy, string $rawMessage, array $pack = []): void
    {
        $employee = new Employee;
        $employee->forceFill([
            'id' => 1,
            'name' => 'Tester',
            'username' => 'tester',
            'role' => 'employee',
            'status' => 'active',
        ]);
        $request = Request::create('/flowchat', 'POST', []);
        $trace->crewContext = new FlowCrewContext($employee, $request, $pack, $legacy, $rawMessage, []);
    }

    public function test_high_risk_language_observe_mode_emits_kairon_oversight_advisory_without_overriding_gate(): void
    {
        config(['flowaegis.mode' => 'observe']);

        $aegis = app(FlowAegis::class);
        $trace = new FlowCrewTrace;
        $aegis->beginAssessment($trace);

        $legacy = [
            'intent' => 'UPDATE_STATUS',
            'entity' => 'job',
            'entity_id' => 5,
            'payload' => [],
            'confidence' => 0.9,
        ];
        $pack = [];
        $raw = 'delete all pending orders';
        $this->attachCrewContext($trace, $legacy, $raw, $pack);

        $aegis->preIntent($trace, $raw, $legacy, $pack);

        $gateApproved = KaironDecision::approved('ok');
        $effective = $aegis->applyKaironOversight($trace, $gateApproved, $pack, $raw, $legacy);

        self::assertTrue($effective->isApproved());
        self::assertSame(KaironDecision::STATUS_APPROVED, $effective->status);
        $stepTypes = array_column($trace->steps, 'step');
        self::assertContains('flow_aegis:kairon_oversight_advisory', $stepTypes);
        self::assertArrayHasKey('kairon_oversight_advisory', $trace->flowAegisPhases);
    }

    public function test_high_risk_language_soft_mode_returns_requires_confirmation(): void
    {
        config(['flowaegis.mode' => 'soft']);

        $aegis = app(FlowAegis::class);
        $trace = new FlowCrewTrace;
        $aegis->beginAssessment($trace);

        $legacy = [
            'intent' => 'UPDATE_STATUS',
            'entity' => 'job',
            'entity_id' => 5,
            'payload' => [],
            'confidence' => 0.9,
        ];
        $pack = [];
        $raw = 'delete all pending orders';
        $this->attachCrewContext($trace, $legacy, $raw, $pack);

        $aegis->preIntent($trace, $raw, $legacy, $pack);

        $gateApproved = KaironDecision::approved('ok');
        $effective = $aegis->applyKaironOversight($trace, $gateApproved, $pack, $raw, $legacy);

        self::assertTrue($effective->needsConfirmation());
        self::assertSame(KaironDecision::STATUS_REQUIRES_CONFIRMATION, $effective->status);
        self::assertSame('aegis', $effective->meta['source'] ?? null);
        self::assertArrayHasKey('intervention', $trace->flowAegisPhases);
        self::assertTrue((bool) ($trace->flowAegisPhases['intervention_flag'] ?? false));
        self::assertSame(KaironDecision::STATUS_REQUIRES_CONFIRMATION, $trace->flowAegisPhases['kairon_effective']['status'] ?? '');
        $stepTypes = array_column($trace->steps, 'step');
        self::assertContains('flow_aegis:intervention', $stepTypes);
    }

    public function test_post_execution_flags_entity_mismatch_without_verifier_registry(): void
    {
        $aegis = $this->aegisNoVerifiersNoDetectors();
        $trace = new FlowCrewTrace;
        $aegis->beginAssessment($trace);

        $legacy = [
            'intent' => 'UPDATE_STATUS',
            'entity' => 'job',
            'entity_id' => 101,
            'payload' => [],
            'confidence' => 0.9,
        ];

        $response = [
            'type' => 'message',
            'text' => 'ok',
            'data' => ['job_id' => 999],
            'actions' => [],
        ];

        $aegis->postExecution($trace, $response, $legacy);
        $result = $aegis->finalize($trace, $response, $legacy);

        self::assertFalse($result->executionVerified);
        self::assertContains('execution_entity_mismatch', $result->anomalies);
    }

    public function test_per_trace_buffer_avoids_cross_request_state(): void
    {
        $aegis = app(FlowAegis::class);
        $t1 = new FlowCrewTrace;
        $t2 = new FlowCrewTrace;

        $aegis->beginAssessment($t1);
        $legacy1 = [
            'intent' => 'UPDATE_STATUS',
            'entity' => 'job',
            'entity_id' => 1,
            'payload' => [],
            'confidence' => 0.9,
        ];
        $this->attachCrewContext($t1, $legacy1, 'never mind cancel that', []);
        $aegis->preIntent($t1, 'never mind cancel that', $legacy1, []);

        $aegis->beginAssessment($t2);
        $legacy2 = [
            'intent' => 'UPDATE_STATUS',
            'entity' => 'job',
            'entity_id' => 1,
            'payload' => [],
            'confidence' => 0.9,
        ];
        $this->attachCrewContext($t2, $legacy2, 'clear simple message', []);
        $aegis->preIntent($t2, 'clear simple message', $legacy2, []);

        self::assertNotEmpty($t1->flowAegisBuffer?->signals ?? []);
        self::assertEmpty($t2->flowAegisBuffer?->signals ?? []);
    }

    public function test_lazy_buffer_logs_warning_and_still_records_pre_intent(): void
    {
        Log::spy();
        $aegis = app(FlowAegis::class);
        $trace = new FlowCrewTrace;
        $lazyLegacy = [
            'intent' => 'UPDATE_STATUS',
            'entity' => 'job',
            'entity_id' => 1,
            'payload' => [],
            'confidence' => 0.9,
        ];
        $this->attachCrewContext($trace, $lazyLegacy, 'test', []);

        $aegis->preIntent($trace, 'test', $lazyLegacy, []);

        Log::shouldHaveReceived('warning');
        self::assertNotNull($trace->flowAegisBuffer);
    }
}
