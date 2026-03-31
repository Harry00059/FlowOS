<?php

declare(strict_types=1);

namespace App\Services\IONA;

/**
 * Deterministic recovery from raw text + existing normalized hints (does not call FlowLogos).
 */
final class IntentRecoveryEngine
{
    /** Synonyms → create_invoice */
    private const CREATE_KEYWORDS = ['bill', 'invoice'];

    /** Synonyms → record_payment */
    private const PAYMENT_KEYWORDS = ['got', 'received', 'paid', 'payment', 'give'];

    /**
     * @param  array<string, mixed>  $normalizedFromConductor
     * @return array{
     *     recovered_intent: ?string,
     *     recovered_amount: ?float,
     *     customer: ?string,
     *     intent_source: string,
     *     recovery_confidence: ?string,
     *     signal_strength: int,
     *     has_conflict: bool,
     *     has_negation_raw: bool,
     *     has_invoice_keyword: bool,
     *     has_payment_keyword: bool
     * }
     */
    public function recover(string $raw, array $normalizedFromConductor): array
    {
        $rawTrim = trim($raw);
        $lower = mb_strtolower($rawTrim);

        $hasInvoiceKeyword = $this->hasInvoiceKeyword($lower);
        $hasPaymentKeyword = $this->hasPaymentKeyword($lower);

        $baseMeta = [
            'has_invoice_keyword' => $hasInvoiceKeyword,
            'has_payment_keyword' => $hasPaymentKeyword,
        ];

        $hasNegationRaw = IonLinguisticGuards::detectNegation($rawTrim);
        if ($hasNegationRaw) {
            return array_merge([
                'recovered_intent' => null,
                'recovered_amount' => null,
                'customer' => null,
                'intent_source' => 'normalized',
                'recovery_confidence' => null,
                'signal_strength' => 0,
                'has_conflict' => false,
                'has_negation_raw' => true,
            ], $baseMeta);
        }

        if ($hasInvoiceKeyword && $hasPaymentKeyword) {
            return array_merge([
                'recovered_intent' => null,
                'recovered_amount' => null,
                'customer' => null,
                'intent_source' => 'normalized',
                'recovery_confidence' => null,
                'signal_strength' => 0,
                'has_conflict' => true,
                'has_negation_raw' => false,
            ], $baseMeta);
        }

        $amount = $this->extractAmount($rawTrim, $normalizedFromConductor);
        $customer = $this->extractCustomer($rawTrim, $normalizedFromConductor);

        $recoveredIntent = null;
        if ($hasInvoiceKeyword && ! $hasPaymentKeyword) {
            $recoveredIntent = 'create_invoice';
        } elseif ($hasPaymentKeyword && ! $hasInvoiceKeyword) {
            $recoveredIntent = 'record_payment';
        }

        $hasKnownKeyword = $recoveredIntent !== null;
        $hasAmount = $amount !== null && $amount > 0;
        $hasCustomer = $customer !== null && trim((string) $customer) !== '';

        $signalStrength = 0;
        if ($hasCustomer) {
            $signalStrength++;
        }
        if ($hasAmount) {
            $signalStrength++;
        }
        if ($hasKnownKeyword) {
            $signalStrength++;
        }

        if ($signalStrength < 2 || $recoveredIntent === null) {
            return array_merge([
                'recovered_intent' => null,
                'recovered_amount' => null,
                'customer' => $customer,
                'intent_source' => 'normalized',
                'recovery_confidence' => null,
                'signal_strength' => $signalStrength,
                'has_conflict' => false,
                'has_negation_raw' => false,
            ], $baseMeta);
        }

        return array_merge([
            'recovered_intent' => $recoveredIntent,
            'recovered_amount' => $amount,
            'customer' => $customer,
            'intent_source' => 'recovered',
            'recovery_confidence' => 'high',
            'signal_strength' => $signalStrength,
            'has_conflict' => false,
            'has_negation_raw' => false,
        ], $baseMeta);
    }

    private function hasInvoiceKeyword(string $lower): bool
    {
        foreach (self::CREATE_KEYWORDS as $w) {
            if (preg_match('/\b'.preg_quote($w, '/').'\b/u', $lower)) {
                return true;
            }
        }

        return false;
    }

    private function hasPaymentKeyword(string $lower): bool
    {
        if (preg_match('/\bunpaid\b/u', $lower)) {
            return false;
        }

        foreach (self::PAYMENT_KEYWORDS as $w) {
            if (preg_match('/\b'.preg_quote($w, '/').'\b/u', $lower)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $normalized
     */
    private function extractAmount(string $raw, array $normalized): ?float
    {
        $entities = $normalized['entities'] ?? [];
        $payment = $normalized['payment'] ?? [];

        foreach ([$entities['amount'] ?? null, $payment['amount'] ?? null] as $v) {
            if (is_numeric($v) && (float) $v > 0) {
                return round((float) $v, 2);
            }
        }

        if (preg_match('/(\d+(?:\.\d+)?)\s*k\b/iu', $raw, $m)) {
            return round((float) $m[1] * 1000, 2);
        }

        if (preg_match('/(?:^|\s)(\d+(?:\.\d+)?)(?:\s|$)/u', $raw, $m)) {
            $n = (float) $m[1];
            if ($n > 0) {
                return round($n, 2);
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $normalized
     */
    private function extractCustomer(string $raw, array $normalized): ?string
    {
        $entities = $normalized['entities'] ?? [];
        if (isset($entities['customer']) && is_string($entities['customer']) && trim($entities['customer']) !== '') {
            return trim($entities['customer']);
        }

        if (preg_match('/\b(?:bill|from|to|give)\s+([A-Za-z][A-Za-z\'-]{1,48})\b/u', $raw, $m)) {
            return trim($m[1]);
        }

        if (preg_match('/^([A-Za-z][A-Za-z\'-]{1,48})\s+payment\b/u', trim($raw), $m)) {
            return trim($m[1]);
        }

        return null;
    }
}
