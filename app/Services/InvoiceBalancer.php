<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Price intelligence for margin alignment (CCTV / GC): per-item floor, ceiling, market.
 *
 * Floor = max(historical_avg, vendor_price). Ceiling = max(market, floor) + buffer.
 */
final class InvoiceBalancer
{
    /** @var array<string, float> */
    public const CATEGORY_MULTIPLIERS = [
        'camera' => 1.40,
        'cctv' => 1.40,
        'dvr' => 1.35,
        'nvr' => 1.35,
        'recorder' => 1.35,
        'router' => 1.35,
        'switch' => 1.30,
        'access point' => 1.35,
        'wifi' => 1.35,
        'cable' => 1.25,
        'patch' => 1.25,
        'ups' => 1.30,
        'inverter' => 1.30,
        'battery' => 1.25,
        'poe' => 1.30,
        'server' => 1.30,
        'hard disk' => 1.25,
        'hdd' => 1.25,
        'ssd' => 1.25,
        'ram' => 1.25,
        'monitor' => 1.28,
        'installation' => 1.10,
        'install' => 1.10,
        'config' => 1.10,
        'configuration' => 1.10,
        'testing' => 1.10,
        'labour' => 1.10,
        'labor' => 1.10,
        'service' => 1.10,
        'support' => 1.10,
        'amc' => 1.12,
        'maintenance' => 1.12,
    ];

    public const DEFAULT_MULTIPLIER = 1.30;

    public const BUFFER = 200.0;

    /**
     * @return array{
     *     floor: float,
     *     ceiling: float,
     *     market_price: float,
     *     hist_avg: float|null,
     *     hist_count: int,
     *     price_source: string
     * }
     */
    public function enrichItem(string $itemName, float $vendorPrice): array
    {
        $hist = $this->getHistoricalAvg($itemName);
        $histAvg = $hist['avg'];
        $floor = ($histAvg !== null && $histAvg > $vendorPrice)
            ? $histAvg
            : $vendorPrice;

        $marketPrice = round($vendorPrice * $this->getCategoryMultiplier($itemName), 2);
        $ceiling = max($marketPrice, $floor) + self::BUFFER;

        return [
            'floor' => round($floor, 2),
            'ceiling' => round($ceiling, 2),
            'market_price' => $marketPrice,
            'hist_avg' => $histAvg,
            'hist_count' => $hist['count'],
            'price_source' => 'rule_based',
        ];
    }

    /**
     * @return array{avg: float|null, count: int}
     */
    private function getHistoricalAvg(string $itemName): array
    {
        if (! Schema::hasTable('invoice_items') || ! Schema::hasTable('invoices')) {
            return ['avg' => null, 'count' => 0];
        }

        if (! Schema::hasColumn('invoice_items', 'selling_price')
            || ! Schema::hasColumn('invoice_items', 'item_name')
            || ! Schema::hasColumn('invoices', 'created_at')) {
            return ['avg' => null, 'count' => 0];
        }

        try {
            $row = DB::table('invoice_items as ii')
                ->join('invoices as inv', 'inv.id', '=', 'ii.invoice_id')
                ->whereRaw('LOWER(TRIM(ii.item_name)) = LOWER(TRIM(?))', [trim($itemName)])
                ->where('ii.selling_price', '>', 0)
                ->where('inv.created_at', '>=', now()->subMonths(12))
                ->selectRaw('AVG(ii.selling_price) AS avg_price, COUNT(*) AS cnt')
                ->first();
        } catch (\Throwable) {
            return ['avg' => null, 'count' => 0];
        }

        if ($row === null) {
            return ['avg' => null, 'count' => 0];
        }

        $cnt = (int) ($row->cnt ?? 0);
        $avg = $row->avg_price;

        if ($cnt === 0 || $avg === null) {
            return ['avg' => null, 'count' => 0];
        }

        return ['avg' => round((float) $avg, 2), 'count' => $cnt];
    }

    private function getCategoryMultiplier(string $name): float
    {
        $lower = strtolower($name);
        foreach (self::CATEGORY_MULTIPLIERS as $kw => $m) {
            if (str_contains($lower, $kw)) {
                return $m;
            }
        }

        return self::DEFAULT_MULTIPLIER;
    }
}
