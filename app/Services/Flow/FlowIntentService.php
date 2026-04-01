<?php

declare(strict_types=1);

namespace App\Services\Flow;

use App\DTOs\Flow\FlowIntentResult;
use App\Services\FlowLogos\FlowLogosParser;
use App\Services\FlowLogos\FlowLogosService;
use App\Support\Flow\StatusIntentNormalizer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

final class FlowIntentService
{
    public function __construct(
        private readonly FlowLogosParser $parser,
        private readonly FlowLogosService $flowLogos,
        private readonly CommandNormalizer $commandNormalizer,
        private readonly FlowCalcService $flowCalc,
    ) {}

    /**
     * Single parse pass that also returns the integration contract (parser raw is unchanged; normalized is additive).
     *
     * @param  array{thread_id?: int, job_id?: int|null, user_id: int}  $context
     * @return array{
     *     flow_intent: FlowIntentResult,
     *     parser_raw: array<string, mixed>,
     *     normalized: array<string, mixed>
     * }
     */
    public function processWithNormalizedContract(string $message, array $context): array
    {
        $pack = $this->commandNormalizer->buildPack($message, $context, $this);
        $pack = $this->alignMutatingStatusesWithNormalizedContract($pack);

        return $this->scrubParserRawUnknownWhenStatusContractResolves($pack);
    }

    /**
     * Pull numeric amounts from parser raw for {@see FlowCalcService} (parsing stays in FlowLogos; FlowCalc stays pure).
     *
     * @param  array<string, mixed>  $parserRaw
     * @return array{
     *     payment_amount: float|null,
     *     quantities: list<float>,
     *     camera_tokens: list<string>
     * }
     */
    public function extractFlowCalcNumerics(array $parserRaw): array
    {
        $payment = isset($parserRaw['payment']) && is_array($parserRaw['payment'])
            ? $parserRaw['payment']
            : [];
        $amount = $payment['amount'] ?? null;
        if (is_string($amount) && is_numeric($amount)) {
            $amount = str_contains($amount, '.') ? (float) $amount : (int) $amount;
        }
        $paymentAmount = is_numeric($amount) ? (float) $amount : null;

        /** @var list<string> $object */
        $object = isset($parserRaw['object']) && is_array($parserRaw['object'])
            ? array_values(array_map(static fn ($t): string => (string) $t, $parserRaw['object']))
            : [];

        $quantities = [];
        foreach ($object as $tok) {
            if (preg_match('/(?:^|[^\d])(\d+(?:\.\d+)?)\s*(?:pcs?|units?|qty|nos?|ea|cam(?:era)?s?)\b/i', $tok, $m)) {
                $quantities[] = (float) $m[1];
            }
        }

        $cameraTokens = array_values(array_filter(
            $object,
            static fn (string $t): bool => stripos($t, 'camera') !== false
        ));

        return [
            'payment_amount' => $paymentAmount,
            'quantities' => $quantities,
            'camera_tokens' => $cameraTokens,
        ];
    }

    /**
     * Compare user-stated payment from parser to a FlowCalc invoice total (callers supply quote lines).
     *
     * @param  list<array{name?: string, qty?: float|int, cost?: float|int, vendor_price?: float|int, min_price?: float|int|null, max_price?: float|int|null}>  $lineItems
     * @return array{
     *     extracted: array{payment_amount: float|null, quantities: list<float>, camera_tokens: list<string>},
     *     expected_total: float|null,
     *     provided_total: float|null,
     *     difference: float|null,
     *     invoice: array<string, mixed>|null
     * }
     */
    public function buildFlowCalcReconciliation(
        array $parserRaw,
        array $lineItems,
        float $profitPercent,
        ?int $cameraCount = null,
        string $marginMode = 'simple'
    ): array {
        $extracted = $this->extractFlowCalcNumerics($parserRaw);
        if ($lineItems === []) {
            return [
                'extracted' => $extracted,
                'expected_total' => null,
                'provided_total' => $extracted['payment_amount'],
                'difference' => null,
                'invoice' => null,
            ];
        }

        $invoice = $this->flowCalc->calculateInvoice($lineItems, $profitPercent, $cameraCount, $marginMode);
        $expected = (float) $invoice['final_total'];
        $provided = $extracted['payment_amount'];

        if ($provided === null) {
            return [
                'extracted' => $extracted,
                'expected_total' => $expected,
                'provided_total' => null,
                'difference' => null,
                'invoice' => $invoice,
            ];
        }

        return [
            'extracted' => $extracted,
            'expected_total' => $expected,
            'provided_total' => $provided,
            'difference' => round($expected - $provided, 2),
            'invoice' => $invoice,
        ];
    }

    /**
     * @param  array{thread_id?: int, job_id?: int|null, user_id: int}  $context
     */
    public function processMessage(string $message, array $context): FlowIntentResult
    {
        $message = trim($message);
        if ($message === '') {
            return new FlowIntentResult([], 0.0, [], 'parser');
        }

        $meta = [
            'session_id' => (string) ($context['thread_id'] ?? 0),
            'sender_id' => (string) $context['user_id'],
            'job_id' => $context['job_id'] ?? null,
        ];

        try {
            $raw = $this->parser->parse($message, $meta);
            $intents = $this->decomposeFromParser($raw, $context);
            if ($intents !== []) {
                $baseBand = $this->parserConfidenceBand($raw);
                $base = $this->deriveOverallConfidence($raw);
                $intents = $this->applyPerIntentConfidence($intents, $base);
                $intents = $this->resolveConflicts($intents, $raw);
                $intents = $this->enrichWithThreadHistory($intents, (int) ($context['thread_id'] ?? 0), $context);
                $adjusted = [];
                foreach ($intents as $intent) {
                    $adjusted[] = $this->adjustConfidence($intent, $context, $raw);
                }
                $intents = $this->deduplicateIntents($adjusted);
                $intents = $this->applyConfidenceCeilings($intents, $baseBand === 'low');
                $intents = $this->sortIntentsForExecution($intents);
                $minOverall = $this->minIntentConfidence($intents);

                return new FlowIntentResult($intents, $minOverall, $raw, 'parser');
            }
        } catch (\Throwable $e) {
            Log::warning('flow_intent.parser_exception', [
                'error' => $e->getMessage(),
                'thread_id' => $context['thread_id'] ?? null,
            ]);
        }

        Log::info('flow_intent.parser_fallback', [
            'thread_id' => $context['thread_id'] ?? null,
            'reason' => 'empty_decomposition_or_exception',
        ]);

        return $this->fromLegacyFlowChatCommand($message, $context);
    }

    /**
     * @param  array<string, mixed>  $raw
     * @param  array{thread_id?: int, job_id?: int|null, user_id: int}  $context
     * @return list<array{type: string, data: array<string, mixed>, confidence: float}>
     */
    private function decomposeFromParser(array $raw, array $context): array
    {
        $intents = [];
        $jid = (int) ($context['job_id'] ?? 0);

        $allowedStatus = $this->mapParserStatusToAllowed(isset($raw['status']) ? (string) $raw['status'] : null);
        if ($allowedStatus !== null) {
            $intents[] = [
                'type' => 'UPDATE_STATUS',
                'data' => [
                    'status' => $allowedStatus,
                    'entity_id' => $jid,
                ],
                'confidence' => 0.0,
            ];
        }

        $payment = isset($raw['payment']) && is_array($raw['payment']) ? $raw['payment'] : [];
        $payStatus = isset($payment['status']) && $payment['status'] !== null && $payment['status'] !== '' ? (string) $payment['status'] : null;
        $payMode = isset($payment['mode']) && $payment['mode'] !== null && $payment['mode'] !== '' ? (string) $payment['mode'] : null;
        $payAmount = $payment['amount'] ?? null;
        if ($payStatus !== null || $payMode !== null || $payAmount !== null) {
            $intents[] = [
                'type' => 'PAYMENT_UPDATE',
                'data' => [
                    'payment_status' => $payStatus,
                    'mode' => $payMode,
                    'amount' => $payAmount,
                    'entity_id' => $jid,
                ],
                'confidence' => 0.0,
            ];
        }

        return $intents;
    }

    private function mapParserStatusToAllowed(?string $token): ?string
    {
        return StatusIntentNormalizer::mapParserTokenToSystemStatus($token);
    }

    /**
     * FlowChat pass-through requires parser_raw.intent ≠ UNKNOWN when mutating rows are synthesized from the contract.
     *
     * @param  array<string, mixed>  $pack
     * @return array<string, mixed>
     */
    private function scrubParserRawUnknownWhenStatusContractResolves(array $pack): array
    {
        $norm = $pack['normalized'] ?? [];
        if (! is_array($norm) || ($norm['intent'] ?? '') !== 'update_status') {
            return $pack;
        }
        $st = isset($norm['status']) ? trim((string) $norm['status']) : '';
        $jid = isset($norm['entities']['job_id']) ? trim((string) $norm['entities']['job_id']) : '';
        if ($st === '' || $jid === '') {
            return $pack;
        }

        $raw = $pack['parser_raw'] ?? [];
        if (! is_array($raw)) {
            return $pack;
        }
        if (isset($raw['intent']) && strtoupper(trim((string) $raw['intent'])) === 'UNKNOWN') {
            $raw['intent'] = 'UPDATE_STATUS';
            $pack['parser_raw'] = $raw;
        }

        $flow = $pack['flow_intent'] ?? null;
        if ($flow instanceof FlowIntentResult) {
            $pack['flow_intent'] = new FlowIntentResult($flow->intents, $flow->overallConfidence, $raw, $flow->source);
        }

        return $pack;
    }

    /**
     * Drop parser placeholders that would incorrectly pair with an injected UPDATE_STATUS (multi-intent confirm).
     *
     * @param  list<array{type: string, data?: array<string, mixed>, confidence?: float}>  $intents
     * @return list<array{type: string, data?: array<string, mixed>, confidence?: float}>
     */
    private function stripHollowPaymentIntents(array $intents): array
    {
        $out = [];
        foreach ($intents as $intent) {
            if (($intent['type'] ?? '') !== 'PAYMENT_UPDATE') {
                $out[] = $intent;

                continue;
            }
            $d = isset($intent['data']) && is_array($intent['data']) ? $intent['data'] : [];
            $amt = $d['amount'] ?? null;
            $ps = isset($d['payment_status']) ? trim((string) $d['payment_status']) : '';
            $hasAmt = is_numeric($amt) && (float) $amt > 0;
            if ($hasAmt || $ps !== '') {
                $out[] = $intent;
            }
        }

        return $out;
    }

    /**
     * When the integration contract is a pure status update, parser-emitted payment rows are noise.
     *
     * @param  array<string, mixed>  $norm
     * @param  list<array{type: string, data?: array<string, mixed>, confidence?: float}>  $intents
     * @return list<array{type: string, data?: array<string, mixed>, confidence?: float}>
     */
    private function stripPaymentIntentsWhenContractIsStatusOnly(array $norm, array $intents): array
    {
        if (($norm['intent'] ?? '') !== 'update_status') {
            return $intents;
        }

        $pay = isset($norm['payment']) && is_array($norm['payment']) ? $norm['payment'] : [];
        $amt = $pay['amount'] ?? null;
        $hasPayAmt = is_numeric($amt) && (float) $amt > 0;
        $pst = isset($pay['status']) ? trim((string) $pay['status']) : '';
        if ($hasPayAmt || $pst !== '') {
            return $intents;
        }

        return array_values(array_filter(
            $intents,
            static fn (array $i): bool => ($i['type'] ?? '') !== 'PAYMENT_UPDATE'
        ));
    }

    /**
     * Keep FlowLogos intent rows aligned with the integration contract so legacy execution matches conductor/Kairon.
     *
     * @param  array{
     *     flow_intent: FlowIntentResult,
     *     parser_raw: array<string, mixed>,
     *     normalized: array<string, mixed>,
     *     normalized_commands?: list<array<string, mixed>>
     * }  $pack
     * @return array<string, mixed>
     */
    private function alignMutatingStatusesWithNormalizedContract(array $pack): array
    {
        $norm = $pack['normalized'] ?? [];
        if (! is_array($norm) || ($norm['intent'] ?? '') !== 'update_status') {
            return $pack;
        }

        $systemStatus = isset($norm['status']) ? trim((string) $norm['status']) : '';
        if ($systemStatus === '') {
            return $pack;
        }

        $jobIdStr = isset($norm['entities']['job_id']) ? trim((string) $norm['entities']['job_id']) : '';
        $jid = $jobIdStr !== '' ? (int) $jobIdStr : 0;
        if ($jid <= 0) {
            return $pack;
        }

        $flow = $pack['flow_intent'] ?? null;
        if (! $flow instanceof FlowIntentResult) {
            return $pack;
        }

        $normConf = (float) ($norm['confidence'] ?? 0.72);
        $hasUpdateStatus = false;
        foreach ($flow->intents as $intent) {
            if (($intent['type'] ?? '') === 'UPDATE_STATUS') {
                $hasUpdateStatus = true;
                break;
            }
        }

        if (! $hasUpdateStatus) {
            $injectConf = max(0.88, min(0.9, max($normConf, 0.88)));
            $newIntent = [
                'type' => 'UPDATE_STATUS',
                'data' => ['status' => $systemStatus, 'entity_id' => $jid],
                'confidence' => $injectConf,
            ];
            $baseIntents = $this->stripPaymentIntentsWhenContractIsStatusOnly(
                $norm,
                $this->stripHollowPaymentIntents($flow->intents),
            );
            $hasPaymentIntent = false;
            foreach ($baseIntents as $intent) {
                if (($intent['type'] ?? '') === 'PAYMENT_UPDATE') {
                    $hasPaymentIntent = true;
                    break;
                }
            }
            $merged = $baseIntents === [] ? [$newIntent] : array_merge($baseIntents, [$newIntent]);
            $merged = $this->collapseDuplicateUpdateStatusIntents($merged, $jid, $systemStatus);
            $minOverall = $this->minIntentConfidence($merged);
            if ($minOverall < 0.6 && $normConf >= 0.6 && ! $hasPaymentIntent) {
                $merged = [$newIntent];
                $minOverall = $injectConf;
            }
            $pack['flow_intent'] = new FlowIntentResult($merged, $minOverall, $flow->raw, $flow->source);

            return $pack;
        }

        $intents = $this->stripPaymentIntentsWhenContractIsStatusOnly($norm, $flow->intents);
        foreach ($intents as $i => $intent) {
            if (($intent['type'] ?? '') !== 'UPDATE_STATUS') {
                continue;
            }
            $cur = (string) ($intent['data']['status'] ?? '');
            if ($cur !== $systemStatus) {
                $intents[$i]['data'] = array_merge($intent['data'] ?? [], ['status' => $systemStatus]);
            }
        }

        $intents = $this->deduplicateIntents($intents);
        $intents = $this->collapseDuplicateUpdateStatusIntents($intents, $jid, $systemStatus);
        $minOverall = $this->minIntentConfidence($intents);
        $pack['flow_intent'] = new FlowIntentResult($intents, $minOverall, $flow->raw, $flow->source);

        return $pack;
    }

    /**
     * Parser churn often emits multiple UPDATE_STATUS rows (entity_id 0 vs real id) that should be one command.
     *
     * @param  list<array{type: string, data?: array<string, mixed>, confidence?: float}>  $intents
     * @return list<array{type: string, data?: array<string, mixed>, confidence?: float}>
     */
    private function collapseDuplicateUpdateStatusIntents(array $intents, int $jobId, string $systemStatus): array
    {
        if ($jobId <= 0) {
            return $intents;
        }

        $rows = [];
        $rest = [];
        foreach ($intents as $intent) {
            if (($intent['type'] ?? '') === 'UPDATE_STATUS') {
                $rows[] = $intent;
            } else {
                $rest[] = $intent;
            }
        }
        if (count($rows) <= 1) {
            return $intents;
        }
        $maxConf = 0.0;
        foreach ($rows as $r) {
            $maxConf = max($maxConf, (float) ($r['confidence'] ?? 0.0));
        }

        $merged = [
            'type' => 'UPDATE_STATUS',
            'data' => ['status' => $systemStatus, 'entity_id' => $jobId],
            'confidence' => max(0.88, $maxConf),
        ];

        return array_merge($rest, [$merged]);
    }

    /**
     * @param  array<string, mixed>  $raw
     */
    private function parserConfidenceBand(array $raw): string
    {
        return match ((string) ($raw['confidence'] ?? 'low')) {
            'high' => 'high',
            'medium' => 'medium',
            default => 'low',
        };
    }

    /**
     * @param  array<string, mixed>  $raw
     */
    private function deriveOverallConfidence(array $raw): float
    {
        $band = match ((string) ($raw['confidence'] ?? 'low')) {
            'high' => 0.9,
            'medium' => 0.7,
            default => 0.5,
        };
        $c = $band;
        $unknown = isset($raw['unknown_tokens']) && is_array($raw['unknown_tokens']) ? $raw['unknown_tokens'] : [];
        if ($unknown !== []) {
            $c -= 0.1;
        }
        $flags = isset($raw['flags']) && is_array($raw['flags']) ? $raw['flags'] : [];
        if (in_array('no_anchor', $flags, true)) {
            $c = min($c, 0.6);
        }

        return max(0.0, min(1.0, $c));
    }

    /**
     * @param  list<array{type: string, data: array<string, mixed>, confidence: float}>  $intents
     * @return list<array{type: string, data: array<string, mixed>, confidence: float}>
     */
    private function applyPerIntentConfidence(array $intents, float $overall): array
    {
        $out = [];
        foreach ($intents as $intent) {
            $intent['confidence'] = $overall;
            $out[] = $intent;
        }

        return $out;
    }

    /**
     * @param  list<array{type: string, data: array<string, mixed>, confidence: float}>  $intents
     */
    private function minIntentConfidence(array $intents): float
    {
        if ($intents === []) {
            return 0.0;
        }
        $min = 1.0;
        foreach ($intents as $intent) {
            $min = min($min, (float) ($intent['confidence'] ?? 0.0));
        }

        return $min;
    }

    /**
     * @param  array{thread_id?: int, job_id?: int|null, user_id: int}  $context
     */
    private function fromLegacyFlowChatCommand(string $message, array $context): FlowIntentResult
    {
        $legacy = $this->flowLogos->parseFlowChatCommand($message);
        $intentKey = (string) ($legacy['intent'] ?? 'UNKNOWN');
        $conf = (float) ($legacy['confidence'] ?? 0.35);

        if ($intentKey === 'UNKNOWN') {
            return new FlowIntentResult([], $conf, $legacy, 'fallback');
        }

        $type = match ($intentKey) {
            'GET_ORDERS' => 'GET_ORDERS',
            'GET_PENDING' => 'GET_PENDING',
            'GET_INVOICES' => 'GET_INVOICES',
            'UPDATE_STATUS' => 'UPDATE_STATUS',
            'CREATE_CUSTOMER' => 'CREATE_CUSTOMER',
            'CREATE_JOB' => 'CREATE_JOB',
            default => 'UNKNOWN',
        };

        if ($type === 'UNKNOWN') {
            return new FlowIntentResult([], $conf, $legacy, 'fallback');
        }

        $payload = isset($legacy['payload']) && is_array($legacy['payload']) ? $legacy['payload'] : [];
        $data = match ($type) {
            'UPDATE_STATUS' => [
                'status' => (string) ($payload['status'] ?? ''),
                'entity_id' => (int) ($legacy['entity_id'] ?? 0),
            ],
            'CREATE_CUSTOMER' => [
                'name' => (string) ($payload['name'] ?? ''),
                'phone' => (string) ($payload['phone'] ?? ''),
                'address' => (string) ($payload['address'] ?? ''),
            ],
            'CREATE_JOB' => array_filter([
                'customer_id' => isset($payload['customer_id']) ? (int) $payload['customer_id'] : null,
                'customer_name' => (string) ($payload['customer_name'] ?? ''),
                'job_type' => (string) ($payload['job_type'] ?? ''),
                'event_date' => (string) ($payload['event_date'] ?? ''),
            ], static fn (mixed $v): bool => $v !== null && $v !== ''),
            default => [],
        };

        $rawForAdjust = $legacy + ['unknown_tokens' => [], 'flags' => []];
        $legacyLowBand = $conf < 0.65;
        $intents = [['type' => $type, 'data' => $data, 'confidence' => $conf]];
        $intents = $this->resolveConflicts($intents, $rawForAdjust);
        $intents = $this->enrichWithThreadHistory($intents, (int) ($context['thread_id'] ?? 0), $context);
        $adjusted = [];
        foreach ($intents as $intent) {
            $adjusted[] = $this->adjustConfidence($intent, $context, $rawForAdjust);
        }
        $intents = $this->deduplicateIntents($adjusted);
        $intents = $this->applyConfidenceCeilings($intents, $legacyLowBand);
        $intents = $this->sortIntentsForExecution($intents);
        $minOverall = $this->minIntentConfidence($intents);

        return new FlowIntentResult(
            $intents,
            $minOverall,
            $legacy,
            'fallback'
        );
    }

    /**
     * @param  array{type: string, data?: array<string, mixed>, confidence?: float}  $intent
     * @param  array{thread_id?: int, job_id?: int|null, user_id: int}  $context
     * @return array{intent: string, entity: string, entity_id: int|null, payload: array<string, mixed>, confidence: float}|null
     */
    public function intentRowToLegacy(array $intent, array $context): ?array
    {
        $type = (string) ($intent['type'] ?? '');
        $jobId = (int) ($context['job_id'] ?? 0);
        $data = isset($intent['data']) && is_array($intent['data']) ? $intent['data'] : [];

        return match ($type) {
            'GET_ORDERS' => [
                'intent' => 'GET_ORDERS',
                'entity' => 'order',
                'entity_id' => null,
                'payload' => [],
                'confidence' => (float) ($intent['confidence'] ?? 0.0),
            ],
            'GET_PENDING' => [
                'intent' => 'GET_PENDING',
                'entity' => 'order',
                'entity_id' => null,
                'payload' => [],
                'confidence' => (float) ($intent['confidence'] ?? 0.0),
            ],
            'GET_INVOICES' => [
                'intent' => 'GET_INVOICES',
                'entity' => 'invoice',
                'entity_id' => null,
                'payload' => [],
                'confidence' => (float) ($intent['confidence'] ?? 0.0),
            ],
            'UPDATE_STATUS' => [
                'intent' => 'UPDATE_STATUS',
                'entity' => 'order',
                'entity_id' => (int) ($data['entity_id'] ?? 0) > 0 ? (int) $data['entity_id'] : ($jobId > 0 ? $jobId : null),
                'payload' => ['status' => (string) ($data['status'] ?? '')],
                'confidence' => (float) ($intent['confidence'] ?? 0.0),
            ],
            'PAYMENT_UPDATE' => [
                'intent' => 'PAYMENT_UPDATE',
                'entity' => 'order',
                'entity_id' => (int) ($data['entity_id'] ?? 0) > 0 ? (int) $data['entity_id'] : ($jobId > 0 ? $jobId : null),
                'payload' => [
                    'payment_status' => (string) ($data['payment_status'] ?? ''),
                    'mode' => $data['mode'] ?? null,
                    'amount' => $data['amount'] ?? null,
                ],
                'confidence' => (float) ($intent['confidence'] ?? 0.0),
            ],
            'CREATE_CUSTOMER' => [
                'intent' => 'CREATE_CUSTOMER',
                'entity' => 'customer',
                'entity_id' => null,
                'payload' => array_filter([
                    'name' => (string) ($data['name'] ?? ''),
                    'phone' => (string) ($data['phone'] ?? ''),
                    'address' => (string) ($data['address'] ?? ''),
                ], static fn (string $v): bool => trim($v) !== ''),
                'confidence' => (float) ($intent['confidence'] ?? 0.0),
            ],
            'CREATE_JOB' => [
                'intent' => 'CREATE_JOB',
                'entity' => 'job',
                'entity_id' => (int) ($data['customer_id'] ?? 0) > 0 ? (int) $data['customer_id'] : null,
                'payload' => array_filter([
                    'customer_id' => (int) ($data['customer_id'] ?? 0) > 0 ? (int) $data['customer_id'] : null,
                    'customer_name' => (string) ($data['customer_name'] ?? ''),
                    'job_type' => (string) ($data['job_type'] ?? ''),
                    'event_date' => (string) ($data['event_date'] ?? ''),
                ], static fn (mixed $v): bool => $v !== null && $v !== ''),
                'confidence' => (float) ($intent['confidence'] ?? 0.0),
            ],
            default => null,
        };
    }

    /**
     * @param  array{thread_id?: int, job_id?: int|null, user_id: int}  $context
     * @return array{intent: string, entity: string, entity_id: int|null, payload: array<string, mixed>, confidence: float}|null
     */
    public function firstIntentToLegacy(FlowIntentResult $result, array $context): ?array
    {
        if ($result->intents === []) {
            return null;
        }

        return $this->intentRowToLegacy($result->intents[0], $context);
    }

    /**
     * @param  list<array{type: string, data: array<string, mixed>, confidence: float}>  $intents
     * @return list<array{type: string, data: array<string, mixed>, confidence: float}>
     */
    public function enrichIntentsWithContext(array $intents, array $context): array
    {
        $jid = (int) ($context['job_id'] ?? 0);
        $out = [];
        foreach ($intents as $intent) {
            if (in_array($intent['type'], ['UPDATE_STATUS', 'PAYMENT_UPDATE'], true) && $jid > 0) {
                $intent['data'] ??= [];
                if ((int) ($intent['data']['entity_id'] ?? 0) <= 0) {
                    $intent['data']['entity_id'] = $jid;
                }
            }
            $out[] = $intent;
        }

        return $out;
    }

    /**
     * @param  list<array{type: string, data: array<string, mixed>, confidence: float}>  $intents
     * @param  array<string, mixed>  $raw  Parser output (flags, unknown_tokens) or legacy-shaped array
     * @return list<array{type: string, data: array<string, mixed>, confidence: float}>
     */
    public function resolveConflicts(array $intents, array $raw = []): array
    {
        if ($intents === []) {
            return $intents;
        }

        $status = null;
        $pay = null;
        foreach ($intents as $intent) {
            if (($intent['type'] ?? '') === 'UPDATE_STATUS') {
                $status = (string) ($intent['data']['status'] ?? '');
            }
            if (($intent['type'] ?? '') === 'PAYMENT_UPDATE') {
                $pay = isset($intent['data']['payment_status']) && $intent['data']['payment_status'] !== null && $intent['data']['payment_status'] !== ''
                    ? (string) $intent['data']['payment_status']
                    : null;
            }
        }

        $penalize = false;
        if ($status !== null && $status !== '' && $pay !== null && $pay !== '') {
            if ($this->isCompletedPaymentValidPair($status, $pay)) {
                $penalize = false;
            } elseif ($status === 'Cancelled' && in_array($pay, ['paid', 'advance_paid'], true)) {
                $penalize = true;
            }
        }

        $flags = isset($raw['flags']) && is_array($raw['flags']) ? $raw['flags'] : [];
        if (in_array('conflict', $flags, true)) {
            if (! $this->isCompletedPaymentValidPair($status, $pay)) {
                $penalize = true;
            }
        }

        if (! $penalize) {
            return $intents;
        }

        $out = [];
        foreach ($intents as $intent) {
            $intent['confidence'] = max(0.0, (float) ($intent['confidence'] ?? 0.0) - 0.1);
            $out[] = $intent;
        }

        return $out;
    }

    private function isCompletedPaymentValidPair(?string $status, ?string $paymentStatus): bool
    {
        if (($status ?? '') !== 'Completed') {
            return false;
        }
        if ($paymentStatus === null || $paymentStatus === '') {
            return true;
        }

        return in_array($paymentStatus, ['unpaid', 'paid', 'advance_paid'], true);
    }

    /**
     * @param  list<array{type: string, data: array<string, mixed>, confidence: float}>  $intents
     * @param  array{thread_id?: int, job_id?: int|null, user_id: int}  $context
     * @return list<array{type: string, data: array<string, mixed>, confidence: float}>
     */
    public function enrichWithThreadHistory(array $intents, int $threadId, array $context): array
    {
        if ($threadId <= 0 || $intents === []) {
            return $intents;
        }

        $jobId = (int) ($context['job_id'] ?? 0);
        if ($jobId <= 0 || ! Schema::hasTable('jobs') || ! Schema::hasColumn('jobs', 'status')) {
            return $intents;
        }

        $currentStatus = DB::table('jobs')->where('id', $jobId)->value('status');
        if ($currentStatus === null || $currentStatus === '') {
            return $intents;
        }

        $workflow = sst_job_status_workflow();
        $idxCurrent = array_search((string) $currentStatus, $workflow, true);

        $out = [];
        foreach ($intents as $intent) {
            if (($intent['type'] ?? '') !== 'UPDATE_STATUS') {
                $out[] = $intent;

                continue;
            }

            $newStatus = (string) ($intent['data']['status'] ?? '');
            $idxNew = array_search($newStatus, $workflow, true);
            if ($idxCurrent !== false && $idxNew !== false && $idxNew > $idxCurrent) {
                $intent['confidence'] = min(1.0, (float) ($intent['confidence'] ?? 0.0) + 0.05);
            }
            $out[] = $intent;
        }

        return $out;
    }

    /**
     * @param  array{type: string, data?: array<string, mixed>, confidence?: float}  $intent
     * @param  array{thread_id?: int, job_id?: int|null, user_id: int}  $context
     * @param  array<string, mixed>  $raw
     * @return array{type: string, data: array<string, mixed>, confidence: float}
     */
    public function adjustConfidence(array $intent, array $context, array $raw): array
    {
        $c = (float) ($intent['confidence'] ?? 0.0);
        if ((int) ($context['job_id'] ?? 0) > 0) {
            $c += 0.05;
        }
        $unknown = isset($raw['unknown_tokens']) && is_array($raw['unknown_tokens']) ? $raw['unknown_tokens'] : [];
        if ($unknown === []) {
            $c += 0.05;
        }
        $flags = isset($raw['flags']) && is_array($raw['flags']) ? $raw['flags'] : [];
        if (in_array('ambiguous', $flags, true)) {
            $c -= 0.1;
        }
        $intent['confidence'] = max(0.0, min(1.0, $c));
        $intent['data'] = isset($intent['data']) && is_array($intent['data']) ? $intent['data'] : [];

        return $intent;
    }

    /**
     * Same type + same data → single row with highest confidence.
     *
     * @param  list<array{type: string, data: array<string, mixed>, confidence: float}>  $intents
     * @return list<array{type: string, data: array<string, mixed>, confidence: float}>
     */
    public function deduplicateIntents(array $intents): array
    {
        if ($intents === []) {
            return $intents;
        }

        /** @var array<string, array{type: string, data: array<string, mixed>, confidence: float}> $best */
        $best = [];
        foreach ($intents as $intent) {
            $type = (string) ($intent['type'] ?? '');
            $data = isset($intent['data']) && is_array($intent['data']) ? $intent['data'] : [];
            ksort($data);
            try {
                $encodedData = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            } catch (\JsonException) {
                $encodedData = serialize($data);
            }
            $key = $type.'|'.$encodedData;
            $conf = (float) ($intent['confidence'] ?? 0.0);
            if (! isset($best[$key]) || $conf > (float) ($best[$key]['confidence'] ?? 0.0)) {
                $intent['data'] = $data;
                $intent['confidence'] = $conf;
                $best[$key] = $intent;
            }
        }

        return array_values($best);
    }

    /**
     * Production caps: global max 0.9; low parser band max 0.75 per intent.
     *
     * @param  list<array{type: string, data: array<string, mixed>, confidence: float}>  $intents
     * @return list<array{type: string, data: array<string, mixed>, confidence: float}>
     */
    private function applyConfidenceCeilings(array $intents, bool $baseBandIsLow): array
    {
        $out = [];
        foreach ($intents as $intent) {
            $c = (float) ($intent['confidence'] ?? 0.0);
            $c = min($c, 0.9);
            if ($baseBandIsLow) {
                $c = min($c, 0.75);
            }
            $intent['confidence'] = max(0.0, $c);
            $out[] = $intent;
        }

        return $out;
    }

    /**
     * Default: status before payment. When both exist, payment runs first (dependency).
     *
     * @param  list<array{type: string, data: array<string, mixed>, confidence: float}>  $intents
     * @return list<array{type: string, data: array<string, mixed>, confidence: float}>
     */
    public function sortIntentsForExecution(array $intents): array
    {
        $hasStatus = false;
        $hasPayment = false;
        foreach ($intents as $intent) {
            if (($intent['type'] ?? '') === 'UPDATE_STATUS') {
                $hasStatus = true;
            }
            if (($intent['type'] ?? '') === 'PAYMENT_UPDATE') {
                $hasPayment = true;
            }
        }

        if ($hasStatus && $hasPayment) {
            $payments = array_values(array_filter(
                $intents,
                static fn (array $i): bool => ($i['type'] ?? '') === 'PAYMENT_UPDATE'
            ));
            $statuses = array_values(array_filter(
                $intents,
                static fn (array $i): bool => ($i['type'] ?? '') === 'UPDATE_STATUS'
            ));
            $rest = array_values(array_filter(
                $intents,
                static fn (array $i): bool => ! in_array(($i['type'] ?? ''), ['PAYMENT_UPDATE', 'UPDATE_STATUS'], true)
            ));
            $restSorted = $this->sortIntentsByPriority($rest);

            return array_merge($payments, $statuses, $restSorted);
        }

        return $this->sortIntentsByPriority($intents);
    }

    public function intentTypePriority(string $type): int
    {
        return match ($type) {
            'UPDATE_STATUS' => 1,
            'PAYMENT_UPDATE' => 2,
            default => 50,
        };
    }

    /**
     * @param  list<array{type: string, data: array<string, mixed>, confidence: float}>  $intents
     * @return list<array{type: string, data: array<string, mixed>, confidence: float}>
     */
    public function sortIntentsByPriority(array $intents): array
    {
        $copy = $intents;
        usort($copy, function (array $a, array $b): int {
            $pa = $this->intentTypePriority((string) ($a['type'] ?? ''));
            $pb = $this->intentTypePriority((string) ($b['type'] ?? ''));

            return $pa <=> $pb;
        });

        return $copy;
    }

    /**
     * Stable bundle for hashing / cache storage.
     *
     * @param  list<array{type: string, data: array<string, mixed>, confidence: float}>  $intents
     * @param  array<string, mixed>  $context
     * @return array{intents: list<array<string, mixed>>, context: array<string, mixed>}
     */
    public function normalizeBundle(array $intents, array $context): array
    {
        $sorted = $this->sortIntentsForExecution($intents);

        $normIntents = [];
        foreach ($sorted as $intent) {
            $data = $intent['data'] ?? [];
            ksort($data);
            $normIntents[] = [
                'type' => (string) ($intent['type'] ?? ''),
                'confidence' => round((float) ($intent['confidence'] ?? 0.0), 4),
                'data' => $data,
            ];
        }
        ksort($context);

        return [
            'intents' => $normIntents,
            'context' => $context,
        ];
    }
}
