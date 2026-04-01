<?php

declare(strict_types=1);

namespace App\Services\FlowAegis;

use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * FlowApex-only guard: input/truth checks without changing calculation outputs.
 */
final class FlowAegisService
{
    public function preCheck(array $data): void
    {
        $items = $data['items'] ?? null;
        if (! is_array($items) || $items === []) {
            Log::warning('flowaegis.precheck.failed', [
                'reason' => 'empty_items',
                'data_keys' => array_keys($data),
            ]);

            return;
        }

        foreach ($items as $index => $row) {
            if (! is_array($row)) {
                Log::warning('flowaegis.precheck.failed', [
                    'reason' => 'item_not_array',
                    'index' => $index,
                ]);

                continue;
            }

            $qty = (float) ($row['quantity'] ?? $row['qty'] ?? 0);
            if ($qty <= 0) {
                Log::warning('flowaegis.precheck.failed', [
                    'reason' => 'qty_not_positive',
                    'index' => $index,
                    'qty' => $qty,
                ]);
            }

            $v = $row['vendor_price'] ?? $row['vendor'] ?? $row['v_price'] ?? $row['cost'] ?? null;
            $vendor = is_numeric($v) ? (float) $v : 0.0;
            if ($vendor < 0) {
                Log::warning('flowaegis.precheck.failed', [
                    'reason' => 'vendor_price_invalid',
                    'index' => $index,
                    'vendor_price' => $v,
                ]);
            }
        }

        $mode = (string) ($data['mode'] ?? 'explicit_lines');
        if ($mode === 'margin_percent') {
            $pp = $data['profit_percent'] ?? $data['profitPercent'] ?? null;
            if ($pp === null || ! is_numeric($pp) || (float) $pp <= 0) {
                Log::warning('flowaegis.precheck.failed', [
                    'reason' => 'margin_percent_requires_profit_percent',
                    'profit_percent' => $pp,
                ]);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $result  FlowApex calculateInvoice result (may include meta.fingerprint)
     */
    public function postCheck(array $result): void
    {
        $totals = $result['totals'] ?? [];
        if (! is_array($totals)) {
            Log::warning('flowaegis.postcheck.mismatch', [
                'reason' => 'missing_totals',
            ]);
            $this->maybeEnforce('postcheck', ['reason' => 'missing_totals']);

            return;
        }

        $tol = (float) config('flowaegis.tolerance', 0.5);
        $subtotal = (float) ($totals['subtotal'] ?? 0);
        $gst = (float) ($totals['gst'] ?? 0);
        $grandTotal = (float) ($totals['grand_total'] ?? 0);
        $profit = (float) ($totals['profit'] ?? 0);

        if ($subtotal < -$tol || $grandTotal < -$tol) {
            Log::warning('flowaegis.postcheck.mismatch', [
                'reason' => 'negative_totals',
                'subtotal' => $subtotal,
                'grand_total' => $grandTotal,
            ]);
            $this->maybeEnforce('postcheck', ['reason' => 'negative_totals']);
        }

        $asAdded = abs($grandTotal - ($subtotal + $gst)) <= $tol;
        $asExGst = abs($grandTotal - $subtotal) <= $tol;
        if (! $asAdded && ! $asExGst) {
            Log::warning('flowaegis.postcheck.mismatch', [
                'reason' => 'grand_total_inconsistent',
                'subtotal' => $subtotal,
                'gst' => $gst,
                'grand_total' => $grandTotal,
                'tolerance' => $tol,
            ]);
            $this->maybeEnforce('postcheck', [
                'reason' => 'grand_total_inconsistent',
                'subtotal' => $subtotal,
                'gst' => $gst,
                'grand_total' => $grandTotal,
            ]);
        }

        $mode = (string) ($result['meta']['mode'] ?? '');
        if ($mode === 'explicit_lines') {
            $vendorTotal = $this->vendorTotalFromResultItems($result['items'] ?? []);
            if ($vendorTotal !== null) {
                $expectedProfit = $subtotal - $vendorTotal;
                if (abs($expectedProfit - $profit) > $tol) {
                    Log::warning('flowaegis.postcheck.mismatch', [
                        'reason' => 'profit_vs_vendor_total',
                        'subtotal' => $subtotal,
                        'vendor_total_derived' => $vendorTotal,
                        'profit_reported' => $profit,
                        'profit_expected' => $expectedProfit,
                        'tolerance' => $tol,
                    ]);
                    $this->maybeEnforce('postcheck', [
                        'reason' => 'profit_vs_vendor_total',
                    ]);
                }
            }
        }
    }

    /**
     * @param  array<string, float>  $primary  e.g. subtotal, gst, grand_total, profit
     * @param  array<string, float>  $mirror
     */
    public function detectDrift(array $primary, array $mirror): void
    {
        $tol = (float) config('flowaegis.tolerance', 0.5);
        $keys = ['subtotal', 'gst', 'grand_total', 'profit'];
        foreach ($keys as $k) {
            $a = (float) ($primary[$k] ?? 0);
            $b = (float) ($mirror[$k] ?? 0);
            if (abs($a - $b) > $tol) {
                Log::error('flowaegis.drift.detected', [
                    'key' => $k,
                    'primary' => $a,
                    'mirror' => $b,
                    'delta' => $a - $b,
                    'tolerance' => $tol,
                ]);
                $this->maybeEnforce('drift', ['key' => $k, 'primary' => $a, 'mirror' => $b]);

                return;
            }
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $result
     */
    public function fingerprint(array $data, array $result): string
    {
        try {
            $payload = [
                'input' => $data,
                'output' => [
                    'subtotal' => $result['totals']['subtotal'] ?? null,
                    'grand_total' => $result['totals']['grand_total'] ?? null,
                    'profit' => $result['totals']['profit'] ?? null,
                ],
            ];

            return hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
        } catch (Throwable) {
            return hash('sha256', 'flowaegis_fingerprint_fallback');
        }
    }

    /**
     * @param  array<string, mixed>  $context
     */
    public function enforce(string $type, array $context = []): void
    {
        if ((bool) config('flowaegis.strict', false)) {
            throw new RuntimeException('FlowAegis violation: '.$type);
        }

        Log::debug('flowaegis.enforce.deferred', [
            'type' => $type,
            'context' => $context,
        ]);
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function maybeEnforce(string $type, array $context = []): void
    {
        if (! (bool) config('flowaegis.strict', false)) {
            return;
        }

        $this->enforce($type, $context);
    }

    private function vendorTotalFromResultItems(mixed $items): ?float
    {
        if (! is_array($items) || $items === []) {
            return null;
        }

        $sum = 0.0;
        $found = false;
        foreach ($items as $row) {
            if (! is_array($row)) {
                continue;
            }
            $v = $row['vendor_price'] ?? $row['vendor'] ?? $row['v_price'] ?? null;
            if (! is_numeric($v)) {
                continue;
            }
            $q = $row['quantity'] ?? $row['qty'] ?? null;
            if (! is_numeric($q)) {
                continue;
            }
            $found = true;
            $sum += (float) $q * (float) $v;
        }

        return $found ? $sum : null;
    }
}
