<?php

declare(strict_types=1);

namespace App\Services\IONA;

/**
 * @phpstan-type ContextShape array{
 *     has_customer: bool,
 *     has_amount: bool,
 *     intent_type: 'invoice'|'payment'|'unknown',
 *     is_negation: bool,
 *     is_complete: bool,
 *     execution_mode: string,
 *     has_negation: bool,
 *     has_hedge: bool,
 *     completeness: 'complete'|'partial',
 *     is_invoice: bool,
 *     is_payment: bool
 * }
 */
final class ContextBuilder
{
    /**
     * @param  array<string, mixed>  $normalized
     * @return ContextShape
     */
    public function build(array $normalized, bool $hasNegationFromRecovery, string $raw = ''): array
    {
        $entities = $normalized['entities'] ?? [];
        $payment = $normalized['payment'] ?? [];

        $customer = $entities['customer'] ?? null;
        $hasCustomer = is_string($customer) && trim($customer) !== '';

        $hasAmount = $this->firstPositiveAmount($entities['amount'] ?? null, $payment['amount'] ?? null) !== null;

        $intent = mb_strtolower((string) ($normalized['intent'] ?? ''));

        $isInvoice = in_array($intent, ['create_invoice', 'invoice'], true);
        $isPayment = in_array($intent, ['record_payment', 'payment_update', 'payment'], true);

        $intentType = 'unknown';
        if ($isInvoice) {
            $intentType = 'invoice';
        } elseif ($isPayment) {
            $intentType = 'payment';
        }

        $hasNegationLinguistic = IonLinguisticGuards::detectNegation($raw);
        $hasHedge = IonLinguisticGuards::detectHedge($raw);

        $isNegation = $hasNegationLinguistic
            || $hasNegationFromRecovery
            || in_array('negation_unknown', $normalized['flags'] ?? [], true)
            || in_array(mb_strtolower((string) ($payment['status'] ?? '')), ['unpaid', 'pending'], true);

        $isComplete = false;
        if ($isInvoice || ($intent === 'unknown')) {
            $isComplete = $hasCustomer && $hasAmount;
        }
        if ($isPayment) {
            $isComplete = $hasAmount;
        }

        return [
            'has_customer' => $hasCustomer,
            'has_amount' => $hasAmount,
            'intent_type' => $intentType,
            'is_negation' => $isNegation,
            'is_complete' => $isComplete,
            'execution_mode' => 'safe',
            'has_negation' => $isNegation,
            'has_hedge' => $hasHedge,
            'completeness' => $isComplete ? 'complete' : 'partial',
            'is_invoice' => $isInvoice,
            'is_payment' => $isPayment,
        ];
    }

    /**
     * @param  array<string, mixed>  $mergedNormalized
     * @return ContextShape
     */
    public function buildForRecovered(array $mergedNormalized, string $recoveredIntent, bool $hasNegationRaw, string $raw = ''): array
    {
        $clone = $mergedNormalized;
        $clone['intent'] = $recoveredIntent;

        return $this->build($clone, $hasNegationRaw, $raw);
    }

    private function firstPositiveAmount(mixed $a, mixed $b): ?float
    {
        foreach ([$a, $b] as $v) {
            if (is_numeric($v) && (float) $v > 0) {
                return round((float) $v, 2);
            }
        }

        return null;
    }
}
