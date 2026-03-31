<?php

declare(strict_types=1);

namespace Tests\Unit\Flow;

use App\Services\Flow\FlowConductor;
use App\Services\Flow\FlowConductorEngineInvoker;
use Tests\TestCase;

final class FlowConductorTest extends TestCase
{
    private function baseNormalized(string $intent, float $confidence, array $extra = []): array
    {
        return array_merge([
            'intent' => $intent,
            'entities' => [],
            'payment' => ['status' => null, 'amount' => null, 'mode' => null],
            'flags' => [],
            'unknown_tokens' => [],
            'confidence' => $confidence,
        ], $extra);
    }

    public function test_invalid_payload_returns_error_type(): void
    {
        $c = new FlowConductor(new FlowConductorEngineInvoker);

        $r = $c->handle(['intent' => '']);

        $this->assertSame('error', $r['type']);
        $this->assertArrayHasKey('flow_trace_id', $r);
        $this->assertSame('', $r['intent']);
        $this->assertSame('Invalid normalized contract', $r['data']['reason'] ?? null);
        $this->assertSame('normalized', $r['data']['source_of_truth'] ?? null);
        $this->assertMatchesRegularExpression('/^flow_\d+_[0-9a-f]{4}$/', (string) $r['flow_trace_id']);
    }

    public function test_low_confidence_is_suggest_before_route(): void
    {
        $c = new FlowConductor(new FlowConductorEngineInvoker);

        $r = $c->handle($this->baseNormalized('update_status', 0.35, [
            'status' => 'completed',
        ]));

        $this->assertSame('suggest', $r['type']);
        $this->assertSame('Low confidence', $r['data']['reason'] ?? null);
        $this->assertSame('normalized', $r['data']['source_of_truth'] ?? null);
    }

    public function test_mid_confidence_is_confirm_when_valid(): void
    {
        $c = new FlowConductor(new FlowConductorEngineInvoker);

        $r = $c->handle($this->baseNormalized('update_status', 0.55, [
            'status' => 'completed',
        ]));

        $this->assertSame('confirm', $r['type']);
    }

    public function test_mid_confidence_pre_validation_failure_is_suggest(): void
    {
        $c = new FlowConductor(new FlowConductorEngineInvoker);

        $r = $c->handle($this->baseNormalized('update_status', 0.75, [
            'entities' => [],
        ]));

        $this->assertSame('suggest', $r['type']);
        $this->assertSame('Missing status or job reference', $r['data']['reason'] ?? null);
    }

    public function test_high_confidence_runs_pipeline_in_map_order(): void
    {
        $c = new FlowConductor(new FlowConductorEngineInvoker);

        $r = $c->handle($this->baseNormalized('record_payment', 0.85, [
            'payment' => ['amount' => 5000, 'status' => null, 'mode' => null],
        ]));

        $this->assertSame('execute', $r['type']);
        $steps = $r['data']['execution']['steps'] ?? [];
        $this->assertCount(3, $steps);
        $this->assertSame(['Kairon', 'Aeron', 'FlowApex'], array_column($steps, 'engine'));
        foreach ($steps as $step) {
            $this->assertArrayHasKey('engine', $step);
            $this->assertArrayHasKey('status', $step);
            $this->assertArrayHasKey('input', $step);
            $this->assertArrayHasKey('output', $step);
            $this->assertArrayHasKey('duration_ms', $step);
        }
    }

    public function test_kairon_blocked_returns_blocked_type(): void
    {
        $c = new FlowConductor(new FlowConductorEngineInvoker(['Kairon']));

        $r = $c->handle($this->baseNormalized('update_status', 0.9, [
            'status' => 'completed',
        ]));

        $this->assertSame('blocked', $r['type']);
        $this->assertStringContainsString('Kairon', (string) ($r['data']['reason'] ?? ''));
    }

    public function test_commands_array_processes_sequentially_and_aggregates(): void
    {
        $c = new FlowConductor(new FlowConductorEngineInvoker);

        $r = $c->handle([
            'commands' => [
                $this->baseNormalized('update_status', 0.9, ['status' => 'completed']),
                $this->baseNormalized('record_payment', 0.9, [
                    'payment' => ['amount' => 100, 'status' => null, 'mode' => null],
                ]),
            ],
        ]);

        $this->assertSame('execute', $r['type']);
        $this->assertArrayHasKey('results', $r['data']);
        $this->assertCount(2, $r['data']['results']);
        $tid = (string) $r['flow_trace_id'];
        foreach ($r['data']['results'] as $sub) {
            $this->assertSame($tid, $sub['flow_trace_id'] ?? null);
        }
        $this->assertSame('normalized', $r['data']['source_of_truth'] ?? null);
    }

    public function test_composite_intent_splits_into_multiple_flows(): void
    {
        $c = new FlowConductor(new FlowConductorEngineInvoker);

        $r = $c->handle($this->baseNormalized('update_status+record_payment', 0.9, [
            'status' => 'completed',
            'payment' => ['amount' => 200, 'status' => null, 'mode' => null],
        ]));

        $this->assertSame('execute', $r['type']);
        $this->assertArrayHasKey('results', $r['data']);
        $this->assertCount(2, $r['data']['results']);
        $tid = (string) $r['flow_trace_id'];
        foreach ($r['data']['results'] as $sub) {
            $this->assertSame($tid, $sub['flow_trace_id'] ?? null);
        }
    }

    public function test_low_confidence_create_invoice_without_customer_reason(): void
    {
        $c = new FlowConductor(new FlowConductorEngineInvoker);

        $r = $c->handle($this->baseNormalized('create_invoice', 0.35, [
            'entities' => [],
        ]));

        $this->assertSame('suggest', $r['type']);
        $this->assertSame('Missing customer', $r['data']['reason'] ?? null);
    }

    public function test_record_payment_negation_blocks_execute(): void
    {
        $c = new FlowConductor(new FlowConductorEngineInvoker);

        $r = $c->handle($this->baseNormalized('record_payment', 0.85, [
            'payment' => ['status' => 'unpaid', 'amount' => null, 'mode' => null],
            'entities' => ['customer' => 'Ravi'],
        ]));

        $this->assertSame('suggest', $r['type']);
        $this->assertStringContainsString('negation', strtolower((string) ($r['data']['reason'] ?? '')));
    }

    public function test_record_payment_paid_without_amount_suggests(): void
    {
        $c = new FlowConductor(new FlowConductorEngineInvoker);

        $r = $c->handle($this->baseNormalized('record_payment', 0.85, [
            'payment' => ['status' => 'paid', 'amount' => null, 'mode' => null],
            'entities' => [],
        ]));

        $this->assertSame('suggest', $r['type']);
        $this->assertSame('Missing payment amount', $r['data']['reason'] ?? null);
    }
}

