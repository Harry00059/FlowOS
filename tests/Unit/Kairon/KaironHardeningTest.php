<?php

declare(strict_types=1);

namespace Tests\Unit\Kairon;

use App\Services\Flow\FlowConductorEngineInvoker;
use App\Services\Kairon\Commands\ConductorNormalizedGateCommand;
use App\Services\Kairon\Commands\ConversationExecuteCommand;
use App\Services\Kairon\Commands\TransitionJobCommand;
use App\Services\Kairon\DefaultKaironGate;
use App\Services\Kairon\KaironBypassException;
use App\Services\Kairon\KaironDecision;
use App\Services\Kairon\KaironDecisionLogger;
use App\Services\Kairon\KaironDriftSnapshot;
use App\Services\Kairon\KaironExecutionSeal;
use App\Services\Kairon\KaironIdempotencyService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class KaironHardeningTest extends TestCase
{
    private function makeGate(): DefaultKaironGate
    {
        return new DefaultKaironGate(new KaironDecisionLogger);
    }

    public function test_execution_seal_bypass_throws_in_strict_mode(): void
    {
        Config::set('kairon.strict_mode', true);
        $seal = new KaironExecutionSeal;

        $this->expectException(KaironBypassException::class);
        $seal->assertAuthorizedExecution();
    }

    public function test_seal_run_and_is_armed(): void
    {
        Config::set('kairon.strict_mode', true);
        $seal = new KaironExecutionSeal;
        $out = $seal->runAuthorized(static fn (): string => $seal->isArmed() ? 'armed' : 'not');
        $this->assertSame('armed', $out);
        $this->assertFalse($seal->isArmed());
    }

    public function test_iona_warn_overpayment_maps_to_confirm(): void
    {
        Config::set('kairon.warn_policy.overpayment', 'confirm');
        $bridge = [
            'type' => 'execute',
            'data' => [
                'iona' => [
                    'decision' => 'warn',
                    'reason_code' => 'overpayment',
                    'messages' => ['Payment exceeds expected.'],
                ],
            ],
        ];
        $cmd = new ConversationExecuteCommand($bridge, ['intent' => 'UPDATE_STATUS'], 'test');
        $d = $this->makeGate()->decide($cmd);
        $this->assertSame(KaironDecision::STATUS_REQUIRES_CONFIRMATION, $d->status);
    }

    public function test_probe_scale_job_id_blocks_before_normalized_soft_confirm(): void
    {
        $bridge = [
            'type' => 'execute',
            'data' => [
                'normalized' => [
                    'intent' => 'update_status',
                    'requires_confirmation' => true,
                    'confidence' => 0.92,
                    'status' => 'Diagnosing',
                    'entities' => ['job_id' => '999999999'],
                    'payment' => ['status' => null, 'amount' => null, 'mode' => null],
                    'flags' => [],
                    'unknown_tokens' => [],
                ],
                'iona' => [
                    'decision' => 'ok',
                    'reason_code' => 'enrichment',
                    'messages' => [],
                ],
            ],
        ];
        $legacy = [
            'intent' => 'UPDATE_STATUS',
            'entity' => 'order',
            'entity_id' => 999999999,
            'payload' => [],
            'confidence' => 0.92,
        ];
        $cmd = new ConversationExecuteCommand($bridge, $legacy, 'Mark job 999999999 as Diagnosing', null);
        $d = $this->makeGate()->decide($cmd);
        $this->assertSame(KaironDecision::STATUS_BLOCKED, $d->status);
    }

    public function test_iona_warn_low_margin_allowed(): void
    {
        Config::set('kairon.warn_policy.low_margin', 'allow');
        $bridge = [
            'type' => 'execute',
            'data' => [
                'iona' => [
                    'decision' => 'warn',
                    'reason_code' => 'low_margin',
                    'messages' => ['Thin margin.'],
                ],
            ],
        ];
        $cmd = new ConversationExecuteCommand($bridge, ['intent' => 'UPDATE_STATUS'], 'test');
        $d = $this->makeGate()->decide($cmd);
        $this->assertTrue($d->isApproved());
    }

    public function test_conversation_negation_blocks_before_bridge_suggest_rule(): void
    {
        $bridge = [
            'type' => 'suggest',
            'data' => [
                'iona' => [
                    'reason_code' => 'negation_detected',
                ],
            ],
        ];
        $cmd = new ConversationExecuteCommand($bridge, ['intent' => 'UPDATE_STATUS'], 'test');
        $d = $this->makeGate()->decide($cmd);
        $this->assertSame(KaironDecision::STATUS_BLOCKED, $d->status);
        $this->assertSame('NEGATION_INTENT_DETECTED', $d->reason);
    }

    public function test_conversation_blocks_when_normalized_negation_detected_on_update_status(): void
    {
        $bridge = [
            'type' => 'execute',
            'data' => [
                'normalized' => [
                    'intent' => 'update_status',
                    'negation_detected' => true,
                    'confidence' => 0.8,
                    'status' => 'Completed',
                    'entities' => ['job_id' => '301'],
                    'payment' => ['status' => null, 'amount' => null, 'mode' => null],
                    'flags' => [],
                    'unknown_tokens' => [],
                ],
                'iona' => [
                    'decision' => 'ok',
                    'reason_code' => 'enrichment',
                    'messages' => [],
                    'predictions' => [],
                ],
            ],
        ];
        $cmd = new ConversationExecuteCommand($bridge, ['intent' => 'UPDATE_STATUS', 'confidence' => 0.8], 'test');
        $d = $this->makeGate()->decide($cmd);
        $this->assertSame(KaironDecision::STATUS_BLOCKED, $d->status);
        $this->assertSame('NEGATION_INTENT_DETECTED', $d->reason);
    }

    public function test_conductor_normalized_gate_blocks_negation_on_update_status(): void
    {
        $norm = [
            'intent' => 'update_status',
            'negation_detected' => true,
            'confidence' => 0.85,
            'status' => 'Completed',
            'entities' => ['job_id' => '301'],
            'payment' => ['status' => null, 'amount' => null, 'mode' => null],
            'flags' => [],
            'unknown_tokens' => [],
        ];
        $cmd = new ConductorNormalizedGateCommand('update_status', $norm, 'trace_t', null);
        $d = $this->makeGate()->decide($cmd);
        $this->assertSame(KaironDecision::STATUS_BLOCKED, $d->status);
        $this->assertSame('NEGATION_INTENT_DETECTED', $d->reason);
    }

    public function test_flow_conductor_engine_invoker_kairon_ok_for_record_payment(): void
    {
        $gate = $this->makeGate();
        $invoker = new FlowConductorEngineInvoker([], $gate);
        $norm = [
            'intent' => 'record_payment',
            'entities' => ['customer' => 'Ravi'],
            'payment' => ['status' => null, 'amount' => 100.0, 'mode' => null],
            'flags' => [],
            'unknown_tokens' => [],
            'confidence' => 0.9,
        ];
        $out = $invoker->invoke('Kairon', 'record_payment', $norm, 'trace_x');
        $this->assertSame('ok', $out['status']);
    }

    public function test_assert_no_drift_detects_job_status_change(): void
    {
        if (! extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('pdo_sqlite required for drift test.');
        }

        Config::set('database.default', 'sqlite');
        Config::set('database.connections.sqlite.database', ':memory:');
        DB::purge('sqlite');

        Schema::create('jobs', function (Blueprint $table): void {
            $table->id();
            $table->string('status')->default('Pending');
        });
        DB::table('jobs')->insert(['id' => 55, 'status' => 'Pending']);

        $gate = $this->makeGate();
        $cmd = TransitionJobCommand::employeeSheet(
            'update_status',
            55,
            1,
            'In Progress',
            KaironDriftSnapshot::jobStatus(55, 'Pending'),
        );

        $this->assertTrue($gate->approve($cmd)->isApproved());

        DB::table('jobs')->where('id', 55)->update(['status' => 'Diagnosing']);

        $this->expectException(KaironBypassException::class);
        $gate->assertNoDrift($cmd);
    }

    public function test_kairon_idempotency_race_and_retry_lifecycle(): void
    {
        if (! extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('pdo_sqlite required for idempotency test.');
        }

        Config::set('database.default', 'sqlite');
        Config::set('database.connections.sqlite.database', ':memory:');
        DB::purge('sqlite');

        Schema::create('kairon_idempotency', function (Blueprint $table): void {
            $table->string('key', 190)->primary();
            $table->string('status', 32);
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->nullable();
        });

        $svc = new KaironIdempotencyService;
        $key = 'pay:test:race:1';

        $this->assertSame('proceed', $svc->begin($key));
        $this->assertSame('inflight_block', $svc->begin($key));
        $svc->markCompleted($key);
        $this->assertSame('duplicate_block', $svc->begin($key));

        $svc2 = new KaironIdempotencyService;
        $k2 = 'pay:retry:key';
        $this->assertSame('proceed', $svc2->begin($k2));
        $svc2->markFailed($k2);
        $this->assertSame('proceed', $svc2->begin($k2));
        $svc2->markCompleted($k2);
        $this->assertSame('duplicate_block', $svc2->begin($k2));
    }
}
