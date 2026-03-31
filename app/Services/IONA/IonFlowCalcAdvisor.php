<?php

declare(strict_types=1);

namespace App\Services\IONA;

use App\Services\Flow\FlowCalcService;

/**
 * Deterministic financial + payment tiering using only public FlowCalc APIs.
 */
final class IonFlowCalcAdvisor
{
    public function __construct(
        private readonly FlowCalcService $flowCalc,
    ) {}

    /**
     * @param  array<string, mixed>  $mergedNormalized
     * @param  array<string, mixed>  $options  e.g. expected_invoice_total
     * @return array{
     *     financial: ?array{total: float, profit: float, margin: float, vendor_total: float},
     *     predictions: list<string>,
     *     messages: list<string>,
     *     payment_tier: ?string
     * }
     */
    public function analyze(
        array $mergedNormalized,
        string $rawLower,
        array $options = [],
    ): array {
        $predictions = [];
        $messages = [];
        $financial = null;
        $paymentTier = null;

        $intent = mb_strtolower(trim((string) ($mergedNormalized['intent'] ?? '')));
        $entities = is_array($mergedNormalized['entities'] ?? null) ? $mergedNormalized['entities'] : [];
        $payment = is_array($mergedNormalized['payment'] ?? null) ? $mergedNormalized['payment'] : [];

        $amount = $this->positiveAmount($entities['amount'] ?? null, $payment['amount'] ?? null);
        $profitPct = max(0.0, min(100.0, (float) config('iona.default_profit_percent', 20.0)));
        $marginThreshold = (float) config('iona.low_margin_threshold_pct', 8.0);
        $sym = (string) config('iona.currency_symbol', '₹');

        $expectedInvoice = isset($options['expected_invoice_total']) && is_numeric($options['expected_invoice_total'])
            ? round((float) $options['expected_invoice_total'], 2)
            : null;

        if ($amount !== null && in_array($intent, ['create_invoice', 'invoice'], true)) {
            $financial = $this->syntheticInvoiceFinancials($amount, $profitPct);
            if ($financial !== null) {
                if ($financial['profit'] < 0) {
                    $predictions[] = 'Loss-making invoice';
                    $messages[] = 'Review pricing: this profile shows a negative margin.';
                }
                if ($financial['margin'] < $marginThreshold && $financial['profit'] >= 0) {
                    $predictions[] = 'Low margin';
                    $messages[] = sprintf('Margin is below %s%% target.', (string) $marginThreshold);
                }
            }
        }

        if ($amount !== null && in_array($intent, ['record_payment', 'payment_update', 'payment'], true)) {
            if ($expectedInvoice !== null && $expectedInvoice > 0) {
                $paymentTier = $this->paymentTier($amount, $expectedInvoice, $sym, $predictions, $messages);
            }
        }

        if ($amount !== null && $expectedInvoice === null && str_contains($rawLower, 'payment')
            && ! in_array($intent, ['create_invoice', 'invoice'], true)) {
            $predictions[] = 'ambiguous_payment';
            $messages[] = 'Payment noted; link an invoice total to compare partial or full settlement.';
        }

        return [
            'financial' => $financial,
            'predictions' => $predictions,
            'messages' => $messages,
            'payment_tier' => $paymentTier,
        ];
    }

    /**
     * @return ?array{total: float, profit: float, margin: float, vendor_total: float}
     */
    private function syntheticInvoiceFinancials(float $statedTotal, float $profitPct): ?array
    {
        if ($statedTotal <= 0) {
            return null;
        }

        $vendorBase = round($statedTotal / (1 + $profitPct / 100), 2);
        if ($vendorBase <= 0) {
            return null;
        }

        try {
            $dist = $this->flowCalc->distributeMargin([
                ['name' => 'IONA line', 'qty' => 1, 'vendor_price' => $vendorBase],
            ], $profitPct);
        } catch (\Throwable) {
            return null;
        }

        return [
            'total' => (float) $dist['final_total'],
            'profit' => (float) $dist['profit_amount'],
            'margin' => (float) $dist['achieved_pct'],
            'vendor_total' => (float) $dist['vendor_total'],
        ];
    }

    /**
     * @param  list<string>  $predictions
     * @param  list<string>  $messages
     */
    private function paymentTier(float $paid, float $expected, string $sym, array &$predictions, array &$messages): string
    {
        $eps = 0.01;
        if ($paid + $eps < $expected) {
            $remaining = round($expected - $paid, 2);
            $messages[] = sprintf('%s%s remaining', $sym, $this->fmt($remaining));

            return 'partial';
        }
        if (abs($paid - $expected) <= $eps) {
            $messages[] = 'Invoice fully paid';

            return 'full';
        }
        $predictions[] = 'Payment exceeds invoice amount';
        $messages[] = 'Payment exceeds invoice amount';

        return 'overpayment';
    }

    private function fmt(float $n): string
    {
        return fmod($n, 1.0) === 0.0 ? (string) (int) $n : (string) round($n, 2);
    }

    private function positiveAmount(mixed $a, mixed $b): ?float
    {
        foreach ([$a, $b] as $v) {
            if (is_numeric($v) && (float) $v > 0) {
                return round((float) $v, 2);
            }
        }

        return null;
    }
}
