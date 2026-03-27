<?php

namespace App\Services;

use InvalidArgumentException;

/**
 * Smart profit distribution for CCTV / GC: iterative solver between InvoiceBalancer floor/ceiling.
 */
final class MarginEngine
{
    /** @var list<string> */
    private const SERVICE_KEYWORDS = [
        'installation', 'install', 'config', 'configuration',
        'orientation', 'testing', 'service', 'labour', 'labor',
        'support', 'maintenance', 'warranty', 'amc',
    ];

    public function __construct(
        private readonly InvoiceBalancer $balancer
    ) {}

    /**
     * @param  list<array{name?: string, qty?: float|int, vendor_price?: float|int}>  $items
     * @return array{
     *     items: list<array<string, mixed>>,
     *     vendor_total: float,
     *     final_total: float,
     *     profit_amount: float,
     *     achieved_pct: float,
     *     iterations: int
     * }
     */
    public function distribute(array $items, float $targetProfitPct): array
    {
        $targetProfitPct = max(0.0, min(100.0, $targetProfitPct));

        $items = array_values(array_filter($items, static function (array $r): bool {
            $name = trim((string) ($r['name'] ?? ''));

            return $name !== '' && (float) ($r['vendor_price'] ?? 0) > 0;
        }));

        if ($items === []) {
            throw new InvalidArgumentException('Vendor total must be positive.');
        }

        $enriched = $this->enrich($items);

        return $this->solve($enriched, $targetProfitPct);
    }

    /**
     * @param  list<array{name: string, qty: float, vendor_price: float}>  $items
     * @return list<array<string, mixed>>
     */
    private function enrich(array $items): array
    {
        $enriched = [];
        foreach ($items as $item) {
            $vendor = (float) $item['vendor_price'];
            $qty = max(0.1, (float) $item['qty']);
            $name = trim((string) $item['name']);

            $intel = $this->balancer->enrichItem($name, $vendor);

            $enriched[] = [
                'name' => $name,
                'qty' => $qty,
                'vendor_price' => $vendor,
                'is_service' => $this->isService($name),
                'floor' => $intel['floor'],
                'ceiling' => $intel['ceiling'],
                'market_price' => $intel['market_price'],
                'hist_avg' => $intel['hist_avg'],
                'hist_count' => $intel['hist_count'],
                'price_source' => $intel['price_source'],
                'selling_price' => $intel['floor'],
                'constrained' => false,
            ];
        }

        return $enriched;
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return array{
     *     items: list<array<string, mixed>>,
     *     vendor_total: float,
     *     final_total: float,
     *     profit_amount: float,
     *     achieved_pct: float,
     *     iterations: int
     * }
     */
    private function solve(array $items, float $targetPct): array
    {
        $vendorTotal = array_sum(array_map(
            static fn (array $r): float => (float) $r['vendor_price'] * (float) $r['qty'],
            $items
        ));
        $targetProfit = $vendorTotal * ($targetPct / 100);

        foreach ($items as &$item) {
            $item['selling_price'] = $item['floor'];
        }
        unset($item);

        $iterations = 0;
        for ($pass = 0; $pass < 25; $pass++) {
            $iterations++;
            $currentProfit = $this->calcProfit($items);
            $gap = $targetProfit - $currentProfit;

            if (abs($gap) < 0.01) {
                break;
            }

            $freeIndices = array_keys(array_filter($items, static fn (array $r): bool => ! $r['constrained']));
            if ($freeIndices === []) {
                break;
            }

            $totalWeight = 0.0;
            foreach ($freeIndices as $i) {
                $room = max(0.0, (float) $items[$i]['ceiling'] - (float) $items[$i]['selling_price']);
                $totalWeight += $room * (float) $items[$i]['qty'];
            }
            if ($totalWeight < 0.001) {
                break;
            }

            foreach ($freeIndices as $i) {
                $room = max(0.0, (float) $items[$i]['ceiling'] - (float) $items[$i]['selling_price']);
                $weight = ($room * (float) $items[$i]['qty']) / $totalWeight;
                $add = ($gap * $weight) / (float) $items[$i]['qty'];

                $newPrice = (float) $items[$i]['selling_price'] + $add;

                if ($newPrice >= (float) $items[$i]['ceiling'] - 0.001) {
                    $items[$i]['selling_price'] = $items[$i]['ceiling'];
                    $items[$i]['constrained'] = true;
                } elseif ($newPrice < (float) $items[$i]['floor']) {
                    $items[$i]['selling_price'] = $items[$i]['floor'];
                } else {
                    $items[$i]['selling_price'] = $newPrice;
                }
            }
        }

        $this->fixResidual($items, $targetProfit);

        foreach ($items as &$item) {
            $v = (float) $item['vendor_price'];
            $item['margin_pct'] = $v > 0
                ? round(((float) $item['selling_price'] - $v) / $v * 100, 2)
                : 0.0;
            $item['line_total'] = round((float) $item['selling_price'] * (float) $item['qty'], 2);
            $item['selling_price'] = round((float) $item['selling_price'], 2);
        }
        unset($item);

        $finalTotal = array_sum(array_map(static fn (array $r): float => (float) $r['line_total'], $items));
        $profitAmount = $finalTotal - $vendorTotal;
        $achievedPct = $vendorTotal > 0
            ? round(($profitAmount / $vendorTotal) * 100, 2)
            : 0.0;

        return [
            'items' => $items,
            'vendor_total' => round($vendorTotal, 2),
            'final_total' => round($finalTotal, 2),
            'profit_amount' => round($profitAmount, 2),
            'achieved_pct' => $achievedPct,
            'iterations' => $iterations,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    private function fixResidual(array &$items, float $target): void
    {
        $gap = $target - $this->calcProfit($items);
        if (abs($gap) < 0.01) {
            return;
        }

        $bestI = null;
        $bestRoom = 0.0;
        foreach ($items as $i => $item) {
            if ($item['constrained']) {
                continue;
            }
            $room = ((float) $item['ceiling'] - (float) $item['selling_price']) * (float) $item['qty'];
            if ($room > $bestRoom) {
                $bestRoom = $room;
                $bestI = $i;
            }
        }
        if ($bestI === null) {
            return;
        }

        $add = $gap / (float) $items[$bestI]['qty'];
        $items[$bestI]['selling_price'] = min(
            (float) $items[$bestI]['selling_price'] + $add,
            (float) $items[$bestI]['ceiling']
        );
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    private function calcProfit(array $items): float
    {
        return array_sum(array_map(
            static fn (array $r): float => ((float) $r['selling_price'] - (float) $r['vendor_price']) * (float) $r['qty'],
            $items
        ));
    }

    private function isService(string $name): bool
    {
        $lower = strtolower($name);
        foreach (self::SERVICE_KEYWORDS as $kw) {
            if (str_contains($lower, $kw)) {
                return true;
            }
        }

        return false;
    }
}
