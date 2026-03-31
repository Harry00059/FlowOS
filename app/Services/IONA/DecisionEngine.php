<?php

declare(strict_types=1);

namespace App\Services\IONA;

final class DecisionEngine
{
    /**
     * @param  array<string, mixed>  $context  from ContextBuilder::build
     * @param  array<string, mixed>  $recovery  from IntentRecoveryEngine::recover
     * @param  array<string, mixed>  $mergedNormalized
     */
    public function decideRecovery(
        array $context,
        array $recovery,
        array $mergedNormalized,
        bool $allowOverride,
    ): array {
        if ($context['has_negation'] ?? false) {
            return $this->row('suggest', 'Payment marked as unpaid', 'negation_detected', 'confirm_required');
        }

        if ($context['has_hedge'] ?? false) {
            return $this->row('suggest', 'Uncertain input, please confirm', 'hedge_detected', 'confirm_required');
        }

        if (($recovery['has_conflict'] ?? false) === true) {
            return $this->row(
                'suggest',
                'Billing and payment actions were mixed in one phrase. Prefer a single clear action.',
                'conflict_intent',
                'confirm_required'
            );
        }

        $intent = mb_strtolower(trim((string) ($mergedNormalized['intent'] ?? '')));

        $hpk = (bool) ($recovery['has_payment_keyword'] ?? false);
        $hik = (bool) ($recovery['has_invoice_keyword'] ?? false);
        if (($context['has_customer'] ?? false) && $hpk && ! $hik && ! ($context['has_amount'] ?? false)) {
            if (in_array($intent, ['unknown', 'record_payment', 'payment_update', 'payment', ''], true) || $intent === '') {
                return array_merge(
                    $this->row('ask_missing', 'Payment amount missing', 'missing_amount', 'confirm_required'),
                    ['force_intent' => 'record_payment']
                );
            }
        }

        if ($intent === '' || $intent === 'unknown') {
            return $this->row('suggest', '', 'low_confidence', 'confirm_required');
        }

        if (in_array($intent, ['create_invoice', 'invoice'], true) && ! ($context['has_customer'] ?? false)) {
            return $this->row('ask_missing', 'Customer missing for invoice', 'missing_customer', 'confirm_required');
        }

        if (in_array($intent, ['record_payment', 'payment_update', 'payment'], true) && ! ($context['has_amount'] ?? false)) {
            return $this->row('ask_missing', 'Payment amount missing', 'missing_amount', 'confirm_required');
        }

        $isComplete = (bool) ($context['is_complete'] ?? false);
        if (
            $allowOverride
            && ($recovery['signal_strength'] ?? 0) >= 2
            && $isComplete
            && ($recovery['recovery_confidence'] ?? null) === 'high'
            && ($recovery['intent_source'] ?? '') === 'recovered'
        ) {
            $base = (float) ($mergedNormalized['confidence'] ?? 0);
            $boosted = min(0.85, $base + 0.15);

            return array_merge(
                $this->row('execute_override', '', 'execute_override', 'safe_execute'),
                [
                    'confidence_override' => true,
                    'intent_source' => 'recovered',
                    'recovery_confidence' => 'high',
                    'boosted_confidence_cap' => round($boosted, 2),
                ]
            );
        }

        return $this->row('suggest', '', 'low_confidence', 'confirm_required');
    }

    public function decideEnrichment(): array
    {
        return $this->row('enrichment', '', 'enrichment', 'safe_execute');
    }

    /**
     * @return array<string, mixed>
     */
    private function row(string $decision, string $message, ?string $reasonCode, string $executionMode): array
    {
        return [
            'status' => 'ok',
            'decision' => $decision,
            'message' => $message,
            'confidence_override' => false,
            'intent_source' => 'normalized',
            'recovery_confidence' => null,
            'reason_code' => $reasonCode,
            'execution_mode' => $executionMode,
        ];
    }
}
