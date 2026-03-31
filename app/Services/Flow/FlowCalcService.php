<?php

declare(strict_types=1);

namespace App\Services\Flow;

use InvalidArgumentException;

/**
 * Pure calculation layer for margins and CCTV service add-ons (no DB / no I/O).
 *
 * "simple" margin mode matches vendor-weighted distribution (legacy aligner behaviour).
 * CCTV install/config formulas match {@see CctvQuotationController} (250 / camera, 800 + 250 / camera).
 */
final class FlowCalcService
{
    public const CCTV_INSTALL_PER_CAMERA = 250.0;

    public const CCTV_CONFIG_BASE = 800.0;

    /**
     * @param  list<array{name?: string, qty?: float|int, cost?: float|int, vendor_price?: float|int, min_price?: float|int|null, max_price?: float|int|null}>  $items
     * @return array{
     *     items: list<array<string, mixed>>,
     *     vendor_total: float,
     *     final_total: float,
     *     profit_amount: float,
     *     achieved_pct: float,
     *     constrained_residual?: float
     * }
     */
    public function distributeMargin(array $items, float $profitPercent, string $mode = 'simple'): array
    {
        $profitPercent = max(0.0, min(100.0, $profitPercent));
        $normalized = $this->normalizeMarginItems($items);
        if ($normalized === []) {
            throw new InvalidArgumentException('Vendor total must be positive.');
        }

        $vendorTotal = 0.0;
        foreach ($normalized as $it) {
            $vendorTotal += $it['line_vendor'];
        }
        if ($vendorTotal <= 0) {
            throw new InvalidArgumentException('Vendor total must be positive.');
        }

        $totalProfit = round($vendorTotal * ($profitPercent / 100), 2);
        $targetFinal = round($vendorTotal + $totalProfit, 2);

        $outItems = [];
        foreach ($normalized as $it) {
            $qty = $it['qty'];
            $vpu = $it['vendor_price'];
            $lineVendor = $it['line_vendor'];
            $weight = $lineVendor / $vendorTotal;
            $itemProfit = $totalProfit * $weight;
            $lineSell = round($lineVendor + $itemProfit, 2);
            $sellPerUnit = $qty > 0 ? round($lineSell / $qty, 4) : 0.0;
            $lineMarginPct = $lineVendor > 0
                ? round((($lineSell - $lineVendor) / $lineVendor) * 100, 2)
                : 0.0;

            $row = [
                'name' => $it['name'],
                'qty' => $qty,
                'vendor_price' => $vpu,
                'selling_price' => $sellPerUnit,
                'line_total' => $lineSell,
                'margin_pct' => $lineMarginPct,
            ];
            if (array_key_exists('min_price', $it)) {
                $row['min_price'] = $it['min_price'];
            }
            if (array_key_exists('max_price', $it)) {
                $row['max_price'] = $it['max_price'];
            }
            $outItems[] = $row;
        }

        $this->applyLastLineRoundingFix($outItems, $targetFinal);

        if ($mode === 'constrained') {
            $outItems = $this->applyConstrainedSellingBounds($outItems, $vendorTotal, $targetFinal);
            $this->applyLastLineRoundingFix($outItems, $targetFinal);
        }

        $finalTotal = array_sum(array_column($outItems, 'line_total'));
        $profitAmount = round($finalTotal - $vendorTotal, 2);
        $achievedPct = $vendorTotal > 0
            ? round(($profitAmount / $vendorTotal) * 100, 2)
            : 0.0;

        foreach ($outItems as &$row) {
            $lv = (float) $row['qty'] * (float) $row['vendor_price'];
            $lt = (float) $row['line_total'];
            $row['margin_pct'] = $lv > 0 ? round((($lt - $lv) / $lv) * 100, 2) : 0.0;
            $q = (float) $row['qty'];
            $row['selling_price'] = $q > 0 ? round($lt / $q, 4) : 0.0;
        }
        unset($row);

        $out = [
            'items' => array_values($outItems),
            'vendor_total' => round($vendorTotal, 2),
            'final_total' => round($finalTotal, 2),
            'profit_amount' => $profitAmount,
            'achieved_pct' => $achievedPct,
        ];

        if ($mode === 'constrained') {
            $residual = round($targetFinal - $finalTotal, 2);
            if (abs($residual) >= 0.01) {
                $out['constrained_residual'] = $residual;
            }
        }

        return $out;
    }

    /**
     * @param  list<array<string, mixed>>  $items  Lines with cost/selling totals (e.g. MarginEngine rows).
     * @return array{
     *     camera_count: float,
     *     installation: float,
     *     configuration: float,
     *     hardware_total: float,
     *     service_total: float,
     *     grand_total: float
     * }
     */
    public function calculateCCTVQuote(array $items, ?int $cameraCount = null): array
    {
        $cameraCountFloat = $cameraCount !== null
            ? max(0.0, (float) $cameraCount)
            : $this->deriveCameraCountFromItems($items);
        $hardwareTotal = $this->sumItemTotals($items);

        if ($cameraCountFloat <= 0) {
            return [
                'camera_count' => 0.0,
                'installation' => 0.0,
                'configuration' => 0.0,
                'hardware_total' => round($hardwareTotal, 2),
                'service_total' => 0.0,
                'grand_total' => round($hardwareTotal, 2),
            ];
        }

        $installation = round($cameraCountFloat * self::CCTV_INSTALL_PER_CAMERA, 2);
        $configuration = round(self::CCTV_CONFIG_BASE + ($cameraCountFloat * self::CCTV_INSTALL_PER_CAMERA), 2);
        $serviceTotal = round($installation + $configuration, 2);
        $grandTotal = round($hardwareTotal + $serviceTotal, 2);

        return [
            'camera_count' => $cameraCountFloat,
            'installation' => $installation,
            'configuration' => $configuration,
            'hardware_total' => round($hardwareTotal, 2),
            'service_total' => $serviceTotal,
            'grand_total' => $grandTotal,
        ];
    }

    /**
     * Full pure quote: vendor-weighted margin on lines, then CCTV service add-ons when cameras present.
     *
     * @param  list<array{name?: string, qty?: float|int, cost?: float|int, vendor_price?: float|int, min_price?: float|int|null, max_price?: float|int|null}>  $items
     * @return array{
     *     items: list<array<string, mixed>>,
     *     vendor_total: float,
     *     final_total: float,
     *     profit_amount: float,
     *     achieved_pct: float,
     *     cctv: array<string, mixed>|null,
     *     constrained_residual?: float
     * }
     */
    public function calculateInvoice(array $items, float $profitPercent, ?int $cameraCount = null, string $mode = 'simple'): array
    {
        $margin = $this->distributeMargin($items, $profitPercent, $mode);
        $cctv = $this->calculateCCTVQuote($margin['items'], $cameraCount);
        if ($cctv['camera_count'] <= 0) {
            $out = $margin;
            $out['cctv'] = null;

            return $out;
        }

        [$installLine, $configLine] = $this->buildCctvAddonRows($cctv);
        $mergedItems = array_merge($margin['items'], [$installLine, $configLine]);
        $addonSum = $cctv['installation'] + $cctv['configuration'];

        $vendorTotal = (float) $margin['vendor_total'];
        $finalTotal = round((float) $margin['final_total'] + $addonSum, 2);
        $profitAmount = round((float) $margin['profit_amount'] + $addonSum, 2);
        $achievedPct = $vendorTotal > 0
            ? round((($finalTotal - $vendorTotal) / $vendorTotal) * 100, 2)
            : 0.0;

        $out = [
            'items' => $mergedItems,
            'vendor_total' => $margin['vendor_total'],
            'final_total' => $finalTotal,
            'profit_amount' => $profitAmount,
            'achieved_pct' => $achievedPct,
            'cctv' => [
                'camera_count' => $cctv['camera_count'],
                'install' => $cctv['installation'],
                'config' => $cctv['configuration'],
                'hardware_total' => $cctv['hardware_total'],
                'service_total' => $cctv['service_total'],
            ],
        ];
        if (isset($margin['constrained_residual'])) {
            $out['constrained_residual'] = $margin['constrained_residual'];
        }

        return $out;
    }

    /**
     * Apply CCTV install/config lines to an existing margin result (e.g. {@see MarginEngine::distribute()}).
     *
     * @param  array<string, mixed>  $marginResult  Must contain items, vendor_total, final_total, profit_amount, achieved_pct
     * @return array{result: array<string, mixed>, addon: array{install: float, config: float, camera_count: float}|null}
     */
    public function mergeMarginEngineResultWithCctv(array $marginResult, ?int $cameraCount = null): array
    {
        $items = isset($marginResult['items']) && is_array($marginResult['items']) ? $marginResult['items'] : [];
        $cctv = $this->calculateCCTVQuote($items, $cameraCount);
        if ($cctv['camera_count'] <= 0) {
            return ['result' => $marginResult, 'addon' => null];
        }

        [$installLine, $configLine] = $this->buildCctvAddonRows($cctv);
        $addonSum = $cctv['installation'] + $cctv['configuration'];

        $result = $marginResult;
        $result['items'] = array_merge($items, [$installLine, $configLine]);
        $result['final_total'] = round((float) ($marginResult['final_total'] ?? 0) + $addonSum, 2);
        $result['profit_amount'] = round((float) ($marginResult['profit_amount'] ?? 0) + $addonSum, 2);

        return [
            'result' => $result,
            'addon' => [
                'install' => $cctv['installation'],
                'config' => $cctv['configuration'],
                'camera_count' => $cctv['camera_count'],
            ],
        ];
    }

    /**
     * @param  list<array{name?: string, qty?: float|int, cost?: float|int, vendor_price?: float|int, min_price?: float|int|null, max_price?: float|int|null}>  $items
     * @return list<array{name: string, qty: float, vendor_price: float, line_vendor: float, min_price?: float, max_price?: float}>
     */
    private function normalizeMarginItems(array $items): array
    {
        $out = [];
        foreach ($items as $row) {
            $name = trim((string) ($row['name'] ?? ''));
            $qty = (float) ($row['qty'] ?? 0);
            $cost = $row['cost'] ?? $row['vendor_price'] ?? null;
            $vpu = is_numeric($cost) ? (float) $cost : 0.0;
            if ($name === '' || $qty <= 0 || $vpu <= 0) {
                continue;
            }
            $rec = [
                'name' => $name,
                'qty' => $qty,
                'vendor_price' => $vpu,
                'line_vendor' => round($qty * $vpu, 2),
            ];
            if (array_key_exists('min_price', $row) && $row['min_price'] !== null && is_numeric($row['min_price'])) {
                $rec['min_price'] = (float) $row['min_price'];
            }
            if (array_key_exists('max_price', $row) && $row['max_price'] !== null && is_numeric($row['max_price'])) {
                $rec['max_price'] = (float) $row['max_price'];
            }
            $out[] = $rec;
        }

        return $out;
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    private function applyLastLineRoundingFix(array &$outItems, float $targetFinal): void
    {
        $sumLines = array_sum(array_column($outItems, 'line_total'));
        $drift = round($targetFinal - $sumLines, 2);
        if ($drift === 0.0 || $outItems === []) {
            return;
        }

        $last = count($outItems) - 1;
        $outItems[$last]['line_total'] = round((float) $outItems[$last]['line_total'] + $drift, 2);
        $q = (float) $outItems[$last]['qty'];
        if ($q > 0) {
            $lv = $q * (float) $outItems[$last]['vendor_price'];
            $outItems[$last]['selling_price'] = round((float) $outItems[$last]['line_total'] / $q, 4);
            $outItems[$last]['margin_pct'] = $lv > 0
                ? round((((float) $outItems[$last]['line_total'] - $lv) / $lv) * 100, 2)
                : 0.0;
        }
    }

    /**
     * @param  list<array<string, mixed>>  $outItems
     * @return list<array<string, mixed>>
     */
    private function applyConstrainedSellingBounds(array $outItems, float $vendorTotal, float $targetFinal): array
    {
        foreach ($outItems as &$it) {
            $spu = (float) $it['selling_price'];
            if (array_key_exists('min_price', $it) && $it['min_price'] !== null && is_numeric($it['min_price'])) {
                $spu = max($spu, (float) $it['min_price']);
            }
            if (array_key_exists('max_price', $it) && $it['max_price'] !== null && is_numeric($it['max_price'])) {
                $spu = min($spu, (float) $it['max_price']);
            }
            $it['selling_price'] = round($spu, 4);
            $it['line_total'] = round($it['selling_price'] * (float) $it['qty'], 2);
        }
        unset($it);

        $drift = round($targetFinal - array_sum(array_column($outItems, 'line_total')), 2);
        for ($pass = 0; $pass < 50 && abs($drift) >= 0.01; $pass++) {
            $absorbed = false;
            for ($i = count($outItems) - 1; $i >= 0; $i--) {
                $qty = (float) $outItems[$i]['qty'];
                if ($qty <= 0) {
                    continue;
                }
                $deltaS = $drift / $qty;
                $newS = (float) $outItems[$i]['selling_price'] + $deltaS;
                if (array_key_exists('min_price', $outItems[$i]) && $outItems[$i]['min_price'] !== null && is_numeric($outItems[$i]['min_price'])) {
                    $newS = max($newS, (float) $outItems[$i]['min_price']);
                }
                if (array_key_exists('max_price', $outItems[$i]) && $outItems[$i]['max_price'] !== null && is_numeric($outItems[$i]['max_price'])) {
                    $newS = min($newS, (float) $outItems[$i]['max_price']);
                }
                $actualDelta = ($newS - (float) $outItems[$i]['selling_price']) * $qty;
                if (abs($actualDelta) < 0.00001) {
                    continue;
                }
                $outItems[$i]['selling_price'] = round($newS, 4);
                $outItems[$i]['line_total'] = round($outItems[$i]['selling_price'] * $qty, 2);
                $drift = round($targetFinal - array_sum(array_column($outItems, 'line_total')), 2);
                $absorbed = true;
                break;
            }
            if (! $absorbed) {
                break;
            }
        }

        return $outItems;
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    private function deriveCameraCountFromItems(array $items): float
    {
        $cameraCount = 0.0;
        foreach ($items as $item) {
            if (stripos((string) ($item['name'] ?? ''), 'camera') !== false) {
                $cameraCount += (float) ($item['qty'] ?? 0);
            }
        }

        return $cameraCount;
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    private function sumItemTotals(array $items): float
    {
        $sum = 0.0;
        foreach ($items as $item) {
            if (isset($item['line_total']) && is_numeric($item['line_total'])) {
                $sum += (float) $item['line_total'];

                continue;
            }
            $qty = (float) ($item['qty'] ?? 0);
            if (isset($item['selling_price']) && is_numeric($item['selling_price'])) {
                $sum += round((float) $item['selling_price'] * $qty, 2);

                continue;
            }
            $cost = $item['cost'] ?? $item['vendor_price'] ?? 0;
            $sum += round((float) $cost * $qty, 2);
        }

        return $sum;
    }

    /**
     * @param  array<string, mixed>  $cctv  Output shape from {@see calculateCCTVQuote()}
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    private function buildCctvAddonRows(array $cctv): array
    {
        $installPrice = (float) $cctv['installation'];
        $configPrice = (float) $cctv['configuration'];

        $installLine = [
            'name' => 'Camera Installation',
            'qty' => 1,
            'vendor_price' => 0.0,
            'selling_price' => $installPrice,
            'line_total' => $installPrice,
            'margin_pct' => 0.0,
            'market_price' => null,
            'hist_avg' => null,
            'price_source' => 'fixed',
        ];
        $configLine = [
            'name' => 'Configuration, Orientation and Testing',
            'qty' => 1,
            'vendor_price' => 0.0,
            'selling_price' => $configPrice,
            'line_total' => $configPrice,
            'margin_pct' => 0.0,
            'market_price' => null,
            'hist_avg' => null,
            'price_source' => 'fixed',
        ];

        return [$installLine, $configLine];
    }
}
