<?php

declare(strict_types=1);

namespace Tests\Unit\Flow;

use App\Services\Flow\FlowConductor;
use App\Services\Flow\FlowIntentService;
use Tests\TestCase;

/**
 * Regression locks: FlowIntent → CommandNormalizer → FlowConductor (full pack).
 */
final class FlowConductorLockTest extends TestCase
{
    /** @var array{thread_id: int, job_id: int, user_id: int} */
    private const CTX = ['thread_id' => 0, 'job_id' => 102, 'user_id' => 1];

    private function conductor(): FlowConductor
    {
        return app(FlowConductor::class);
    }

    /**
     * @return array{flow_intent: mixed, parser_raw: mixed, normalized: array<string, mixed>, normalized_commands?: list<array<string, mixed>>}
     */
    private function pack(string $message): array
    {
        return app(FlowIntentService::class)->processWithNormalizedContract($message, self::CTX);
    }

    /**
     * @param  array<string, mixed>  $pack
     * @return array<string, mixed>
     */
    private function handlePack(array $pack): array
    {
        if (isset($pack['normalized_commands']) && is_array($pack['normalized_commands'])) {
            return $this->conductor()->handle(['commands' => $pack['normalized_commands']]);
        }

        return $this->conductor()->handle($pack['normalized']);
    }

    public function test_create_invoice_ravi_5000_executes(): void
    {
        $r = $this->handlePack($this->pack('create invoice for Ravi 5000'));
        $this->assertSame('execute', $r['type']);
        $this->assertSame('create_invoice', $r['intent']);
        $this->assertGreaterThanOrEqual(0.6, (float) ($r['data']['normalized']['confidence'] ?? 0));
        $this->assertSame(5000, (int) ($r['data']['normalized']['entities']['amount'] ?? 0));
        $this->assertSame('normalized', $r['data']['source_of_truth'] ?? null);
        $this->assertMatchesRegularExpression('/^flow_\d+_[0-9a-f]{4}$/', (string) $r['flow_trace_id']);
    }

    public function test_create_invoice_for_named_customer_without_amount_is_routable(): void
    {
        $r = $this->handlePack($this->pack('create invoice for Raja'));
        $this->assertContains($r['type'] ?? null, ['execute', 'confirm'], 'Invoice + customer must stay on conductor rails.');
        $this->assertSame('create_invoice', $r['intent']);
        $this->assertSame('Raja', (string) ($r['data']['normalized']['entities']['customer'] ?? ''));
        $this->assertGreaterThanOrEqual(0.5, (float) ($r['data']['normalized']['confidence'] ?? 0));
    }

    public function test_received_partial_payment_executes(): void
    {
        $r = $this->handlePack($this->pack('received 2000 from Ravi'));
        $this->assertSame('execute', $r['type']);
        $this->assertSame('record_payment', $r['intent']);
        $this->assertGreaterThanOrEqual(0.6, (float) ($r['data']['normalized']['confidence'] ?? 0));
    }

    public function test_payment_negation_suggests(): void
    {
        $r = $this->handlePack($this->pack('payment not yet received from Ravi'));
        $this->assertSame('suggest', $r['type']);
        $this->assertSame('unpaid', (string) ($r['data']['normalized']['payment']['status'] ?? ''));
    }

    public function test_create_invoice_without_customer_suggests_missing_customer(): void
    {
        $r = $this->handlePack($this->pack('create invoice'));
        $this->assertSame('suggest', $r['type']);
        $this->assertSame('Missing customer', $r['data']['reason'] ?? null);
        $this->assertSame('create_invoice', $r['data']['normalized']['intent'] ?? null);
    }

    public function test_do_it_low_confidence_suggests(): void
    {
        $r = $this->handlePack($this->pack('do it'));
        $this->assertSame('suggest', $r['type']);
        $this->assertSame('Low confidence', $r['data']['reason'] ?? null);
    }

    public function test_job_printing_executes(): void
    {
        $r = $this->handlePack($this->pack('job 102 printing'));
        $this->assertSame('execute', $r['type']);
        $this->assertSame('update_status', $r['intent']);
        $this->assertGreaterThanOrEqual(0.6, (float) ($r['data']['normalized']['confidence'] ?? 0));
    }

    public function test_multi_intent_both_execute_shared_trace(): void
    {
        $p = $this->pack('create invoice for Ravi 2000 and mark job 102 completed');
        $this->assertArrayHasKey('normalized_commands', $p);
        $this->assertCount(2, $p['normalized_commands'] ?? []);

        $r = $this->handlePack($p);
        $this->assertSame('execute', $r['type']);
        $this->assertArrayHasKey('results', $r['data']);
        $this->assertCount(2, $r['data']['results']);
        $tid = (string) $r['flow_trace_id'];
        foreach ($r['data']['results'] as $row) {
            $this->assertSame('execute', $row['type'] ?? null);
            $this->assertSame($tid, $row['flow_trace_id'] ?? null);
        }
    }
}
