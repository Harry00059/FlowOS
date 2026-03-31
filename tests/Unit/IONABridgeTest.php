<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Flow\FlowConductor;
use App\Services\Flow\FlowConductorIonBridge;
use App\Services\Flow\FlowIntentService;
use Tests\TestCase;

final class IONABridgeTest extends TestCase
{
    /** @var array{thread_id: int, job_id: int, user_id: int} */
    private const CTX = ['thread_id' => 0, 'job_id' => 102, 'user_id' => 1];

    private function bridge(): FlowConductorIonBridge
    {
        return app(FlowConductorIonBridge::class);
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
     * @param  array<string, mixed>  $ionaContext
     * @return array<string, mixed>
     */
    private function bridgePack(array $pack, string $message, array $ionaContext = []): array
    {
        $payload = $this->conductorPayloadFromPack($pack);
        $payload['raw'] = $message;
        if ($ionaContext !== []) {
            $payload['iona_context'] = $ionaContext;
        }

        return $this->bridge()->handle($payload);
    }

    /**
     * @param  array<string, mixed>  $pack
     * @return array<string, mixed>
     */
    private function conductorPayloadFromPack(array $pack): array
    {
        if (isset($pack['normalized_commands']) && is_array($pack['normalized_commands'])) {
            return ['commands' => $pack['normalized_commands']];
        }

        return $pack['normalized'];
    }

    public function test_bill_ravi_3k_executes_via_iona(): void
    {
        $m = 'bill Ravi 3k';
        $r = $this->bridgePack($this->pack($m), $m);
        $this->assertSame('execute', $r['type']);
        $this->assertSame('create_invoice', $r['intent']);
        $this->assertSame('Ravi', (string) ($r['data']['normalized']['entities']['customer'] ?? ''));
        $this->assertSame(3000, (int) ($r['data']['normalized']['entities']['amount'] ?? 0));
        $steps = $r['data']['execution']['steps'] ?? [];
        $this->assertNotEmpty($steps);
        $this->assertSame('IONA', (string) ($steps[0]['engine'] ?? ''));
    }

    public function test_got_2k_from_ravi_executes(): void
    {
        $m = 'got 2k from Ravi';
        $r = $this->bridgePack($this->pack($m), $m);
        $this->assertSame('execute', $r['type']);
        $this->assertSame('record_payment', $r['intent']);
        $this->assertSame(2000, (int) ($r['data']['normalized']['payment']['amount'] ?? 0));
    }

    public function test_invoice_5000_suggests_missing_customer(): void
    {
        $m = 'invoice 5000';
        $r = $this->bridgePack($this->pack($m), $m);
        $this->assertSame('suggest', $r['type']);
        $this->assertStringContainsStringIgnoringCase('customer', (string) ($r['data']['reason'] ?? ''));
        $this->assertSame('missing_customer', (string) ($r['data']['reason_code'] ?? ''));
    }

    public function test_ravi_payment_suggests_missing_amount(): void
    {
        $m = 'Ravi payment';
        $r = $this->bridgePack($this->pack($m), $m);
        $this->assertSame('suggest', $r['type']);
        $this->assertStringContainsString('amount', strtolower((string) ($r['data']['reason'] ?? '')));
        $this->assertSame('missing_amount', (string) ($r['data']['reason_code'] ?? ''));
    }

    public function test_received_from_ravi_suggests_missing_amount(): void
    {
        $m = 'received from Ravi';
        $r = $this->bridgePack($this->pack($m), $m);
        $this->assertSame('suggest', $r['type']);
        $this->assertSame('missing_amount', (string) ($r['data']['reason_code'] ?? ''));
    }

    public function test_not_received_2000_stays_non_execute_suggest(): void
    {
        $m = 'not received 2000';
        $p = $this->pack($m);
        $conductor = app(FlowConductor::class)->handle($p['normalized']);
        $this->assertSame('suggest', $conductor['type']);

        $r = $this->bridgePack($p, $m);
        $this->assertSame('suggest', $r['type']);
        $this->assertNotSame('execute', $r['type']);
    }

    public function test_not_got_from_ravi_does_not_execute_payment(): void
    {
        $m = 'not got 3k from Ravi';
        $r = $this->bridgePack($this->pack($m), $m);
        $this->assertSame('suggest', $r['type']);
        $this->assertNotSame('execute', $r['type']);
        $this->assertSame('negation_detected', (string) ($r['data']['reason_code'] ?? ''));
    }

    public function test_maybe_got_does_not_execute_override(): void
    {
        $m = 'maybe got 2000 from Ravi';
        $r = $this->bridgePack($this->pack($m), $m);
        $this->assertSame('suggest', $r['type']);
        $this->assertNotSame('execute', $r['type']);
        $this->assertSame('hedge_detected', (string) ($r['data']['reason_code'] ?? ''));
    }

    public function test_high_confidence_execute_unchanged_type_with_enrichment(): void
    {
        $m = 'create invoice for Ravi 5000';
        $p = $this->pack($m);
        $conductor = app(FlowConductor::class)->handle($p['normalized']);
        $this->assertSame('execute', $conductor['type']);

        $bridge = $this->bridgePack($p, $m);
        $this->assertSame('execute', $bridge['type']);
        $this->assertArrayHasKey('iona', $bridge['data']);
    }

    public function test_confirm_path_unchanged(): void
    {
        $norm = [
            'intent' => 'update_status',
            'entities' => [],
            'payment' => ['status' => null, 'amount' => null, 'mode' => null],
            'flags' => [],
            'unknown_tokens' => [],
            'confidence' => 0.55,
            'status' => 'completed',
        ];
        $conductor = app(FlowConductor::class)->handle($norm);
        $this->assertSame('confirm', $conductor['type']);

        $r = $this->bridge()->handle(array_merge($norm, ['raw' => 'mark completed']));
        $this->assertSame('confirm', $r['type']);
    }

    public function test_multi_intent_per_command_recovery_and_shared_trace(): void
    {
        $m = 'bill Ravi 2000 and mark job 102 completed';
        $p = $this->pack($m);
        $this->assertArrayHasKey('normalized_commands', $p);

        $r = $this->bridgePack($p, $m);
        $this->assertSame('execute', $r['type']);
        $this->assertArrayHasKey('results', $r['data']);
        $this->assertCount(2, $r['data']['results'] ?? []);
        $this->assertSame('sequential', (string) ($r['data']['iona']['strategy'] ?? ''));
        $tid = (string) ($r['flow_trace_id'] ?? '');
        $this->assertNotSame('', $tid);
        foreach ($r['data']['results'] ?? [] as $row) {
            $this->assertSame($tid, (string) ($row['flow_trace_id'] ?? ''));
        }
        $this->assertSame('create_invoice', (string) (($r['data']['results'][0]['data']['normalized']['intent'] ?? '')));
        $this->assertSame(2000, (int) (($r['data']['results'][0]['data']['normalized']['entities']['amount'] ?? 0)));
        $this->assertSame('update_status', (string) (($r['data']['results'][1]['data']['normalized']['intent'] ?? '')));
        $this->assertSame('Completed', (string) (($r['data']['results'][1]['data']['normalized']['status'] ?? '')));
    }

    public function test_paid_invoice_phrase_reports_conflict_intent(): void
    {
        $m = 'paid invoice 5000';
        $r = $this->bridgePack($this->pack($m), $m);
        $this->assertSame('suggest', $r['type']);
        $this->assertSame('conflict_intent', (string) ($r['data']['reason_code'] ?? ''));
    }

    public function test_partial_payment_includes_remaining_message_via_iona_context(): void
    {
        $m = 'got 5000 from Ravi';
        $r = $this->bridgePack($this->pack($m), $m, ['expected_invoice_total' => 8000]);
        $this->assertSame('execute', $r['type']);
        $ionaData = $r['data']['iona']['data'] ?? [];
        $this->assertSame('partial', (string) ($ionaData['payment_tier'] ?? ''));
        $this->assertStringContainsString('remaining', implode(' ', $r['data']['iona']['messages'] ?? []));
    }
}
