<?php

namespace App\Services;

use InvalidArgumentException;

/**
 * Distributes selling prices across line items so overall profit matches a target % of vendor cost.
 * Mirrors legacy MarginEngine behaviour used for GC CCTV quotations.
 */
final class MarginAlignerEngine
{
    /**
     * @param  list<array{name: string, qty: float|int, vendor_price: float|int}>  $items
     * @return array{
     *     items: list<array<string, mixed>>,
     *     vendor_total: float,
     *     final_total: float,
     *     profit_amount: float,
     *     achieved_pct: float
     * }
     */
    public function distribute(array $items, float $targetProfitPct): array
    {
        $targetProfitPct = max(0.0, min(100.0, $targetProfitPct));

        $vendorTotal = 0.0;
        foreach ($items as $it) {
            $vendorTotal += (float) $it['qty'] * (float) $it['vendor_price'];
        }

        if ($vendorTotal <= 0) {
            throw new InvalidArgumentException('Vendor total must be positive.');
        }

        $profitAmount = round($vendorTotal * ($targetProfitPct / 100), 2);
        $finalTotal = round($vendorTotal + $profitAmount, 2);
        $achievedPct = round(($profitAmount / $vendorTotal) * 100, 2);

        $outItems = [];
        foreach ($items as $it) {
            $qty = (float) $it['qty'];
            $vpu = (float) $it['vendor_price'];
            $lineVendor = $qty * $vpu;
            $share = $lineVendor / $vendorTotal;
            $lineSell = round($share * $finalTotal, 2);
            $sellPerUnit = $qty > 0 ? round($lineSell / $qty, 4) : 0.0;
            $lineMarginPct = $lineVendor > 0 ? round((($lineSell - $lineVendor) / $lineVendor) * 100, 2) : 0.0;

            $outItems[] = [
                'name' => (string) $it['name'],
                'qty' => $qty,
                'vendor_price' => $vpu,
                'selling_price' => $sellPerUnit,
                'line_total' => $lineSell,
                'margin_pct' => $lineMarginPct,
                'market_price' => null,
                'hist_avg' => null,
                'price_source' => 'distributed',
            ];
        }

        $sumLines = array_sum(array_column($outItems, 'line_total'));
        $drift = round($finalTotal - $sumLines, 2);
        if ($drift !== 0.0 && $outItems !== []) {
            $last = count($outItems) - 1;
            $outItems[$last]['line_total'] = round($outItems[$last]['line_total'] + $drift, 2);
            $q = $outItems[$last]['qty'];
            if ($q > 0) {
                $lv = $q * $outItems[$last]['vendor_price'];
                $outItems[$last]['selling_price'] = round($outItems[$last]['line_total'] / $q, 4);
                $outItems[$last]['margin_pct'] = $lv > 0
                    ? round((($outItems[$last]['line_total'] - $lv) / $lv) * 100, 2)
                    : 0.0;
            }
        }

        return [
            'items' => $outItems,
            'vendor_total' => round($vendorTotal, 2),
            'final_total' => $finalTotal,
            'profit_amount' => $profitAmount,
            'achieved_pct' => $achievedPct,
        ];
    }
}
