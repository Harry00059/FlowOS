<?php

declare(strict_types=1);

namespace App\Services\IONA;

final class IONAService
{
    public function __construct(
        private readonly IntentRecoveryEngine $recovery,
        private readonly ContextBuilder $context,
        private readonly DecisionEngine $decision,
        private readonly IonFlowCalcAdvisor $flowCalcAdvisor,
        private readonly IonCustomerJobSlotExtractor $customerJobSlots,
    ) {}

    /**
     * @param  array<string, mixed>  $conductorNormalized
     * @param  array<string, mixed>  $conductorResult
     * @param  array<string, mixed>  $options  e.g. expected_invoice_total
     * @return array<string, mixed>
     */
    public function process(
        array $conductorNormalized,
        array $conductorResult,
        string $rawMessage,
        string $flowTraceId,
        string $mode = 'recovery',
        array $options = [],
    ): array {
        $detectedMode = $this->detectExecutionModeKeyword($rawMessage);

        if ($mode === 'enrichment') {
            $merged = $this->customerJobSlots->enrich($conductorNormalized, $rawMessage);
            $advisor = $this->flowCalcAdvisor->analyze($merged, mb_strtolower($rawMessage), $options);
            $row = $this->decision->decideEnrichment();
            $intent = (string) ($conductorResult['intent'] ?? '');

            return $this->finalize($row, $intent, $merged, $flowTraceId, $advisor, $detectedMode);
        }

        $recovery = $this->recovery->recover($rawMessage, $conductorNormalized);
        $merged = $this->mergeFromRecovery($conductorNormalized, $recovery);
        $merged = $this->customerJobSlots->enrich($merged, $rawMessage);

        $ctx = $this->context->build($merged, (bool) ($recovery['has_negation_raw'] ?? false), $rawMessage);
        $ctx['execution_mode'] = $detectedMode;

        $row = $this->decision->decideRecovery($ctx, $recovery, $merged, true);

        $rcEarly = (string) ($row['reason_code'] ?? '');
        if (in_array($rcEarly, ['negation_detected', 'hedge_detected'], true)) {
            $intent = (string) ($merged['intent'] ?? ($conductorNormalized['intent'] ?? ''));
            $emptyAdvisor = ['financial' => null, 'predictions' => [], 'messages' => [], 'payment_tier' => null];

            return $this->finalize($row, $intent, $merged, $flowTraceId, $emptyAdvisor, $detectedMode);
        }

        if (! empty($row['force_intent']) && is_string($row['force_intent'])) {
            $merged['intent'] = $row['force_intent'];
        }

        if (($row['decision'] ?? '') === 'execute_override' && isset($row['boosted_confidence_cap'])) {
            $merged['confidence'] = (float) $row['boosted_confidence_cap'];
        }

        $advisor = $this->flowCalcAdvisor->analyze($merged, mb_strtolower($rawMessage), $options);

        $intent = (string) ($merged['intent'] ?? ($conductorNormalized['intent'] ?? ''));

        return $this->finalize($row, $intent, $merged, $flowTraceId, $advisor, $detectedMode);
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<string, mixed>  $mergedNormalized
     * @param  array{
     *     financial: ?array<string, mixed>,
     *     predictions: list<string>,
     *     messages: list<string>,
     *     payment_tier: ?string
     * }  $advisor
     */
    private function finalize(
        array $row,
        string $intent,
        array $mergedNormalized,
        string $flowTraceId,
        array $advisor,
        string $detectedExecutionMode,
    ): array {
        $entities = is_array($mergedNormalized['entities'] ?? null) ? $mergedNormalized['entities'] : [];
        $payment = is_array($mergedNormalized['payment'] ?? null) ? $mergedNormalized['payment'] : [];
        $amount = $entities['amount'] ?? $payment['amount'] ?? null;
        $customer = $entities['customer'] ?? null;

        $decision = (string) ($row['decision'] ?? 'suggest');
        $reasonCode = $row['reason_code'] ?? null;
        if ($reasonCode === null || $reasonCode === '') {
            $reasonCode = match ($decision) {
                'execute_override' => 'execute_override',
                'enrichment' => 'enrichment',
                default => 'low_confidence',
            };
        }

        $rowMsg = (string) ($row['message'] ?? '');
        $messages = $rowMsg !== ''
            ? array_values(array_unique(array_merge([$rowMsg], $advisor['messages'])))
            : array_values(array_filter($advisor['messages'], static fn (string $s): bool => $s !== ''));

        $predictions = array_values(array_unique($advisor['predictions']));

        $loss = in_array('Loss-making invoice', $predictions, true);
        $over = in_array('Payment exceeds invoice amount', $predictions, true);
        $lowM = in_array('Low margin', $predictions, true);
        $finWarn = $loss || $over || $lowM;

        if ($finWarn && in_array($decision, ['execute_override', 'enrichment'], true)) {
            $decision = 'warn';
            if ($loss) {
                $reasonCode = 'loss_making_invoice';
            } elseif ($over) {
                $reasonCode = 'overpayment';
            } elseif ($lowM) {
                $reasonCode = 'low_margin';
            }
        }

        $rowMode = (string) ($row['execution_mode'] ?? 'safe');
        if ($rowMode === 'safe_execute') {
            $rowMode = 'safe';
        }
        $executionMode = in_array($detectedExecutionMode, ['fast', 'confirm_required'], true)
            ? $detectedExecutionMode
            : $rowMode;

        $data = [
            'execution_mode' => $executionMode,
            'merged_normalized' => $mergedNormalized,
            'customer' => is_string($customer) ? $customer : null,
            'amount' => is_numeric($amount) ? (float) $amount : null,
            'payment_tier' => $advisor['payment_tier'] ?? null,
        ];

        if (($advisor['financial'] ?? null) !== null) {
            $data['financial'] = $advisor['financial'];
        }

        return [
            'status' => 'ok',
            'decision' => $decision,
            'reason_code' => (string) $reasonCode,
            'messages' => $messages,
            'predictions' => $predictions,
            'data' => $data,
            'flow_trace_id' => $flowTraceId,
            'intent' => $intent,
            'confidence_override' => (bool) ($row['confidence_override'] ?? false),
            'intent_source' => (string) ($row['intent_source'] ?? 'normalized'),
            'recovery_confidence' => $row['recovery_confidence'] ?? null,
            'merged_normalized' => $mergedNormalized,
        ];
    }

    private function detectExecutionModeKeyword(string $raw): string
    {
        $l = mb_strtolower($raw);
        if (preg_match('/\bfast\b/u', $l)) {
            return 'fast';
        }
        if (preg_match('/\bconfirm\b/u', $l)) {
            return 'confirm_required';
        }

        return 'safe';
    }

    /**
     * @param  array<string, mixed>  $recovery
     * @return array<string, mixed>
     */
    private function mergeFromRecovery(array $base, array $recovery): array
    {
        $out = $base;
        if (($recovery['has_negation_raw'] ?? false) || ($recovery['has_conflict'] ?? false)) {
            return $out;
        }

        $ri = $recovery['recovered_intent'] ?? null;
        if (! is_string($ri) || $ri === '') {
            return $out;
        }

        $out['intent'] = $ri;
        $customer = $recovery['customer'] ?? null;
        if (is_string($customer) && trim($customer) !== '') {
            $entities = is_array($out['entities'] ?? null) ? $out['entities'] : [];
            $entities['customer'] = trim($customer);
            $out['entities'] = $entities;
        }

        $amt = $recovery['recovered_amount'] ?? null;
        if (is_numeric($amt) && (float) $amt > 0) {
            $entities = is_array($out['entities'] ?? null) ? $out['entities'] : [];
            $entities['amount'] = round((float) $amt, 2);
            $out['entities'] = $entities;

            if ($ri === 'record_payment') {
                $pay = is_array($out['payment'] ?? null) ? $out['payment'] : [];
                $pay['amount'] = round((float) $amt, 2);
                $pay['status'] = 'paid';
                $out['payment'] = $pay;
            }
        }

        return $out;
    }
}
