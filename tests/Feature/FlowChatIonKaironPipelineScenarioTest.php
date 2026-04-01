<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Employee;
use App\Services\Flow\FlowConductorIonBridge;
use App\Services\Flow\FlowIntentService;
use App\Services\Kairon\Commands\ConversationExecuteCommand;
use App\Services\Kairon\FlowChatExecutionPipeline;
use App\Services\Kairon\KaironCommandContext;
use App\Services\Kairon\KaironDecision;
use App\Services\Kairon\KaironGate;
use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * End-to-end observation of FlowLogos → FlowConductorIonBridge (IONA) → Kairon gate
 * for natural-language scenarios. Logs structured fields per success criteria.
 */
final class FlowChatIonKaironPipelineScenarioTest extends TestCase
{
    /** @var array{thread_id: int, job_id: int|null, user_id: int} */
    private const BASE_CTX = ['thread_id' => 0, 'job_id' => null, 'user_id' => 1];

    private function employee(): Employee
    {
        $e = new Employee;
        $e->forceFill([
            'id' => 1,
            'name' => 'Scenario Tester',
            'username' => 'scenario_tester',
            'role' => 'employee',
            'status' => 'active',
        ]);

        return $e;
    }

    /**
     * @return array{
     *     raw_input: string,
     *     pre_iona_normalized: array<string, mixed>,
     *     post_iona_normalized: array<string, mixed>,
     *     normalized_after_iona: array<string, mixed>,
     *     confidence: float|null,
     *     hedge_detected: bool,
     *     negation_detected: bool,
     *     bridge_type: string,
     *     iona_reason_code: string|null,
     *     kairon_status: string,
     *     kairon_reason: string,
     *     final_decision: string,
     *     legacy_intent: string
     * }
     */
    private function observe(string $rawInput, array $context = self::BASE_CTX): array
    {
        $employee = $this->employee();
        $flowIntentService = app(FlowIntentService::class);
        $ionBridge = app(FlowConductorIonBridge::class);
        $gate = app(KaironGate::class);

        $pack = $flowIntentService->processWithNormalizedContract($rawInput, $context);
        $preIona = isset($pack['normalized']) && is_array($pack['normalized']) ? $pack['normalized'] : [];
        $legacy = $this->resolveLegacy($flowIntentService, $pack, $context);

        $bridgeInput = $this->bridgePayloadFromPack($pack, $legacy, $rawInput);
        $bridge = $ionBridge->handle($bridgeInput);

        $normalizedAfter = [];
        if (isset($bridge['data']['normalized']) && is_array($bridge['data']['normalized'])) {
            $normalizedAfter = $bridge['data']['normalized'];
        }

        $iona = [];
        if (isset($bridge['data']['iona']) && is_array($bridge['data']['iona'])) {
            $iona = $bridge['data']['iona'];
        }

        $confidence = null;
        if (isset($normalizedAfter['confidence']) && is_numeric($normalizedAfter['confidence'])) {
            $confidence = (float) $normalizedAfter['confidence'];
        }

        $hedge = ! empty($normalizedAfter['hedge_detected']);
        $neg = ! empty($normalizedAfter['negation_detected']);

        $traceId = (string) ($bridge['flow_trace_id'] ?? '');
        $kctx = KaironCommandContext::chat(
            (int) $employee->id,
            (string) ($employee->role ?? 'employee'),
            traceId: $traceId,
        );
        $cmd = new ConversationExecuteCommand($bridge, $legacy, $rawInput, $kctx);
        $decision = $gate->decide($cmd, $kctx);

        return [
            'raw_input' => $rawInput,
            'pre_iona_normalized' => $preIona,
            'post_iona_normalized' => $normalizedAfter,
            'normalized_after_iona' => $normalizedAfter,
            'confidence' => $confidence,
            'hedge_detected' => $hedge,
            'negation_detected' => $neg,
            'bridge_type' => (string) ($bridge['type'] ?? ''),
            'iona_reason_code' => isset($iona['reason_code']) ? (string) $iona['reason_code'] : null,
            'kairon_status' => $decision->status,
            'kairon_reason' => $decision->reason,
            'final_decision' => $decision->status,
            'legacy_intent' => (string) ($legacy['intent'] ?? ''),
        ];
    }

    /**
     * @param  array<string, mixed>  $pack
     * @param  array{intent:string,entity:string,entity_id:int|null,payload:array<string,mixed>,confidence:float}  $legacy
     * @return array<string, mixed>
     */
    private function bridgePayloadFromPack(array $pack, array $legacy, string $rawMessage): array
    {
        $ionaContext = [];
        if (isset($pack['normalized_commands']) && is_array($pack['normalized_commands']) && $pack['normalized_commands'] !== []) {
            $commands = [];
            foreach ($pack['normalized_commands'] as $row) {
                if (is_array($row)) {
                    $commands[] = $this->mergeLegacyJobIntoNormalized($row, $legacy);
                }
            }

            return ['commands' => $commands, 'raw' => $rawMessage, 'iona_context' => $ionaContext];
        }

        $normalized = isset($pack['normalized']) && is_array($pack['normalized']) ? $pack['normalized'] : [];

        return array_merge(
            $this->mergeLegacyJobIntoNormalized($normalized, $legacy),
            ['raw' => $rawMessage, 'iona_context' => $ionaContext]
        );
    }

    /**
     * @param  array<string, mixed>  $normalized
     * @param  array{intent:string,entity:string,entity_id:int|null,payload:array<string,mixed>,confidence:float}  $legacyIntent
     * @return array<string, mixed>
     */
    private function mergeLegacyJobIntoNormalized(array $normalized, array $legacyIntent): array
    {
        $eid = (int) ($legacyIntent['entity_id'] ?? 0);
        if ($eid <= 0) {
            return $normalized;
        }

        $out = $normalized;
        $entities = isset($out['entities']) && is_array($out['entities']) ? $out['entities'] : [];
        if (! isset($entities['job_id']) || trim((string) $entities['job_id']) === '') {
            $entities['job_id'] = (string) $eid;
        }
        $out['entities'] = $entities;

        return $out;
    }

    /**
     * @param  array<string, mixed>  $pack
     * @param  array{thread_id?: int, job_id?: int|null, user_id: int}  $context
     * @return array{intent:string,entity:string,entity_id:int|null,payload:array<string,mixed>,confidence:float}
     */
    private function resolveLegacy(FlowIntentService $flowIntentService, array $pack, array $context): array
    {
        $flow = $pack['flow_intent'];
        $legacy = $flowIntentService->firstIntentToLegacy($flow, $context);
        if ($legacy !== null) {
            return $legacy;
        }

        $norm = isset($pack['normalized']) && is_array($pack['normalized']) ? $pack['normalized'] : [];
        $intent = strtolower(trim((string) ($norm['intent'] ?? '')));
        $conf = isset($norm['confidence']) && is_numeric($norm['confidence']) ? (float) $norm['confidence'] : 0.72;
        $entities = isset($norm['entities']) && is_array($norm['entities']) ? $norm['entities'] : [];
        $jidStr = isset($entities['job_id']) ? trim((string) $entities['job_id']) : '';
        $jid = $jidStr !== '' ? (int) $jidStr : (int) ($context['job_id'] ?? 0);

        if ($intent === 'update_status') {
            return [
                'intent' => 'UPDATE_STATUS',
                'entity' => 'order',
                'entity_id' => $jid > 0 ? $jid : null,
                'payload' => ['status' => (string) ($norm['status'] ?? 'Pending')],
                'confidence' => $conf,
            ];
        }

        if (in_array($intent, ['create_invoice', 'invoice', 'record_payment', 'payment', 'payment_update'], true)) {
            return [
                'intent' => 'FLOW_DOMAIN_ACTION',
                'entity' => 'order',
                'entity_id' => $jid > 0 ? $jid : null,
                'payload' => ['normalized_action' => trim((string) ($norm['normalized_action'] ?? ''))],
                'confidence' => $conf,
            ];
        }

        return [
            'intent' => 'FLOW_DOMAIN_ACTION',
            'entity' => 'order',
            'entity_id' => $jid > 0 ? $jid : null,
            'payload' => [],
            'confidence' => $conf,
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function assertObservationLogged(array $row): void
    {
        $this->assertNotSame('', $row['raw_input']);
        $this->assertIsArray($row['normalized_after_iona']);
        $this->assertNotSame('', $row['bridge_type']);
        $this->assertNotSame('', $row['kairon_status']);
    }

    // —— CATEGORY: slang_natural ——

    #[DataProvider('slangNaturalProvider')]
    public function test_slang_natural_completion_signal_high_confidence_not_blindly_blocked(string $phrase): void
    {
        $o = $this->observe($phrase);
        $this->assertObservationLogged($o);

        $status = (string) ($o['normalized_after_iona']['status'] ?? '');
        $this->assertSame('Completed', $status, 'Expected system status Completed for slang natural completion: '.$phrase);

        $this->assertGreaterThanOrEqual(
            0.6,
            $o['confidence'] ?? 0.0,
            'Confidence should be execution-tier after colloquial resolution: '.$phrase
        );

        $this->assertContains($o['kairon_status'], [
            KaironDecision::STATUS_APPROVED,
            KaironDecision::STATUS_REQUIRES_CONFIRMATION,
        ], 'Should not fall back to blocked when meaning is clear: '.$phrase);
    }

    /**
     * @return list<array{0: string}>
     */
    public static function slangNaturalProvider(): array
    {
        return [
            ['job 301 mudinju pochu'],
            ['finish panniten job 302'],
            ['work over 303'],
        ];
    }

    // —— CATEGORY: ambiguous ——

    #[DataProvider('ambiguousProvider')]
    public function test_ambiguous_requires_confirm_or_block_not_silent_execute(string $phrase): void
    {
        $o = $this->observe($phrase);
        $this->assertObservationLogged($o);

        $this->assertNotSame(KaironDecision::STATUS_APPROVED, $o['kairon_status'],
            'Hedged/ambiguous utterance must not auto-approve: '.$phrase);

        $this->assertContains($o['kairon_status'], [
            KaironDecision::STATUS_REQUIRES_CONFIRMATION,
            KaironDecision::STATUS_BLOCKED,
        ]);
    }

    /**
     * @return list<array{0: string}>
     */
    public static function ambiguousProvider(): array
    {
        return [
            ['maybe complete 301'],
            ['job 302 almost done'],
            ['i think 303 finished'],
        ];
    }

    // —— CATEGORY: indirect_intent ——

    #[DataProvider('indirectIntentProvider')]
    public function test_indirect_maps_to_completed_or_safe_gate(string $phrase): void
    {
        $o = $this->observe($phrase);
        $this->assertObservationLogged($o);

        $status = (string) ($o['normalized_after_iona']['status'] ?? '');
        $this->assertSame('Completed', $status, 'Indirect completion cue should normalize to Completed: '.$phrase);

        $this->assertNotSame(KaironDecision::STATUS_BLOCKED, $o['kairon_status'],
            'Clear indirect completion should not be invalid-blocked: '.$phrase);
    }

    /**
     * @return list<array{0: string}>
     */
    public static function indirectIntentProvider(): array
    {
        return [
            ['301 ready for delivery'],
            ['job 302 wrapped'],
            ['work finished for 303'],
        ];
    }

    // —— CATEGORY: correction_cases (invoice vs BIND) ——

    #[DataProvider('correctionInvoiceProvider')]
    public function test_billing_phrases_resolve_to_create_invoice_not_update_status_bind(string $phrase): void
    {
        $o = $this->observe($phrase);
        $this->assertObservationLogged($o);

        $intent = strtolower((string) ($o['normalized_after_iona']['intent'] ?? ''));
        $this->assertContains($intent, ['create_invoice', 'invoice'], 'Normalized intent should be invoice-class: '.$phrase);

        $this->assertNotSame('update_status', $intent, 'Must not mis-route commercial bill/invoice to status bind: '.$phrase);
    }

    /**
     * @return list<array{0: string}>
     */
    public static function correctionInvoiceProvider(): array
    {
        return [
            ['bill Ravi 10000'],
            ['invoice Ravi 10k'],
            ['make bill for Ravi'],
        ];
    }

    // —— CATEGORY: negation ——

    #[DataProvider('negationProvider')]
    public function test_negation_blocks_or_preserves_negation_no_approve(string $phrase): void
    {
        $o = $this->observe($phrase);
        $this->assertObservationLogged($o);

        $neg = ! empty($o['normalized_after_iona']['negation_detected']);
        $this->assertTrue($neg, 'negation_detected should be set: '.$phrase);

        $this->assertNotSame(KaironDecision::STATUS_APPROVED, $o['kairon_status'], 'Negated completion must not approve: '.$phrase);
    }

    /**
     * @return list<array{0: string}>
     */
    public static function negationProvider(): array
    {
        return [
            ["don't complete job 301"],
            ['not done 302'],
            ['never finish job 303'],
            ["don't bill Ravi 5000"],
        ];
    }

    public function test_work_over_large_number_avoids_job_id_amount_collision(): void
    {
        $o = $this->observe('work over 10000');
        $this->assertObservationLogged($o);

        $intent = strtolower((string) ($o['normalized_after_iona']['intent'] ?? ''));
        $this->assertNotContains($intent, ['create_invoice', 'invoice'],
            'Large trailing number after work-over colloquial must not become an invoice job id collision.');

        $jid = (string) ($o['normalized_after_iona']['entities']['job_id'] ?? '');
        $this->assertNotSame('10000', $jid);
    }

    // —— CATEGORY: noisy_real ——

    #[DataProvider('noisyRealProvider')]
    public function test_noisy_casual_does_not_execute(string $phrase): void
    {
        $o = $this->observe($phrase);
        $this->assertObservationLogged($o);

        $this->assertNotSame('execute', $o['bridge_type'], 'Noisy/chit-chat should not reach execute bridge type: '.$phrase);
        $this->assertNotSame(KaironDecision::STATUS_APPROVED, $o['kairon_status'], 'No auto-execution on noisy input: '.$phrase);
    }

    /**
     * @return list<array{0: string}>
     */
    public static function noisyRealProvider(): array
    {
        return [
            ['bro that 301 ah done ah illa?'],
            ['check 302 once macha'],
            ['job 303 later pakalam'],
        ];
    }

    /** Ensures gate wiring still runs through FlowChatExecutionPipeline preflight (FlowCrewOrchestrator::preflight delegates here). */
    public function test_preflight_matches_direct_conversation_command(): void
    {
        $employee = $this->employee();
        $raw = 'job 301 mudinju pochu';
        $flow = app(FlowIntentService::class);
        $pack = $flow->processWithNormalizedContract($raw, self::BASE_CTX);
        $legacy = $this->resolveLegacy($flow, $pack, self::BASE_CTX);
        $request = Request::create('/');
        $request->setUserResolver(fn () => $employee);

        /** @var FlowChatExecutionPipeline $pipe */
        $pipe = app(FlowChatExecutionPipeline::class);
        $d1 = $pipe->preflightDecision($employee, $legacy, $request, $pack, $raw);
        $o = $this->observe($raw);

        $this->assertSame($d1->status, $o['kairon_status']);
        $this->assertSame($d1->reason, $o['kairon_reason']);
    }
}
