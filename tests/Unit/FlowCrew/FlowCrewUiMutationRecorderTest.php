<?php

declare(strict_types=1);

namespace Tests\Unit\FlowCrew;

use App\Models\Employee;
use App\Services\FlowCrew\FlowAegis;
use App\Services\FlowCrew\FlowCrewTrace;
use App\Services\FlowCrew\FlowCrewUiMutationRecorder;
use App\Services\Kairon\Commands\TransitionJobCommand;
use App\Services\Lyra\LyraTruthRecorderContract;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(FlowCrewUiMutationRecorder::class)]
final class FlowCrewUiMutationRecorderTest extends TestCase
{
    public function test_skips_when_record_ui_mutations_disabled(): void
    {
        Config::set('flowcrew.record_ui_mutations', false);

        $lyra = $this->createMock(LyraTruthRecorderContract::class);
        $lyra->expects($this->never())->method('record');

        $recorder = new FlowCrewUiMutationRecorder($this->app->make(FlowAegis::class), $lyra);

        $employee = $this->makeEmployee();
        $request = Request::create('/employee/jobs/cp/1', 'POST');
        $request->setUserResolver(static fn (): Employee => $employee);

        $legacy = FlowCrewUiMutationRecorder::legacyIntentFromTransitionJob(
            TransitionJobCommand::cpJobView('add_timeline', 99, 1),
        );

        $recorder->recordSuccessfulUiMutation($employee, $request, $legacy, 'ok', []);
    }

    public function test_records_trace_without_aeron_invocation(): void
    {
        Config::set('flowcrew.record_ui_mutations', true);
        Config::set('flowcrew.aegis_post_ui_verify', false);

        $captured = null;
        $lyra = $this->createMock(LyraTruthRecorderContract::class);
        $lyra->expects($this->once())->method('record')->willReturnCallback(function (FlowCrewTrace $trace) use (&$captured): void {
            $captured = $trace;
        });

        $recorder = new FlowCrewUiMutationRecorder($this->app->make(FlowAegis::class), $lyra);

        $employee = $this->makeEmployee();
        $request = Request::create('/employee/jobs/cp/1', 'POST');
        $request->setUserResolver(static fn (): Employee => $employee);

        $legacy = FlowCrewUiMutationRecorder::legacyIntentFromTransitionJob(
            TransitionJobCommand::cpJobView('add_proof', 42, 7),
        );

        $recorder->recordSuccessfulUiMutation($employee, $request, $legacy, 'CP job sheet updated', ['cp_operation' => 'add_proof']);

        $this->assertInstanceOf(FlowCrewTrace::class, $captured);
        $this->assertTrue($captured->domMutationViaUi);
        $this->assertFalse($captured->aeronInvoked);
        $this->assertSame('executed', $captured->executionStatus);
        $this->assertSame('UI_JOB_TRANSITION', $captured->traceOriginalIntent);
    }

    public function test_legacy_intent_helpers_shape(): void
    {
        $t = TransitionJobCommand::generalJobView('save_meta', 3, 2, null);
        $l = FlowCrewUiMutationRecorder::legacyIntentFromTransitionJob($t);
        $this->assertSame('UI_JOB_TRANSITION', $l['intent']);
        $this->assertSame('job', $l['entity']);
        $this->assertSame(3, $l['entity_id']);
        $this->assertSame('save_meta', $l['payload']['operation']);
    }

    public function test_legacy_intent_invoice_soft_delete_shape(): void
    {
        $l = FlowCrewUiMutationRecorder::legacyIntentForInvoiceSoftDelete(5, 101);
        $this->assertSame('UI_INVOICE_SOFT_DELETE', $l['intent']);
        $this->assertSame('invoice', $l['entity']);
        $this->assertSame(101, $l['entity_id']);
        $this->assertSame(5, $l['payload']['actor_employee_id']);
    }

    private function makeEmployee(): Employee
    {
        $e = new Employee;
        $e->forceFill([
            'id' => 7,
            'name' => 'Recorder Test',
            'username' => 'rec_test',
            'role' => 'employee',
            'status' => 'active',
        ]);

        return $e;
    }
}
