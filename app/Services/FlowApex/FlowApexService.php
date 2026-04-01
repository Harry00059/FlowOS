<?php

declare(strict_types=1);

namespace App\Services\FlowApex;

use App\Services\Flow\FlowCalcService;
use App\Services\FlowAegis\FlowAegisService;
use App\Services\InvoiceBalancer;
use App\Services\MarginEngine;
use InvalidArgumentException;

/**
 * Facade for financial calculations. Phase A: delegates to existing services;
 * explicit_lines matches InvoiceService::normalStore aggregates without calling FlowCalcService.
 */
final class FlowApexService
{
    public function __construct(
        private readonly FlowCalcService $flowCalc,
        private readonly MarginEngine $marginEngine,
        private readonly InvoiceBalancer $balancer,
        private readonly FlowAegisService $aegis,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     * @return array{items: list<array<string, mixed>>, totals: array<string, float>, meta: array<string, mixed>}
     */
    public function calculateInvoice(array $data): array
    {
        $this->aegis->preCheck($data);

        $mode = (string) ($data['mode'] ?? 'explicit_lines');
        if ($mode !== 'explicit_lines' && $mode !== 'margin_percent') {
            throw new InvalidArgumentException('Invalid mode.');
        }

        $gstType = $this->normalizeGstType((string) ($data['gst_type'] ?? 'none'));

        $result = $mode === 'explicit_lines'
            ? $this->calculateExplicitLines($data, $gstType)
            : $this->calculateMarginPercent($data, $gstType);

        $result['meta']['fingerprint'] = $this->aegis->fingerprint($data, $result);
        $this->aegis->postCheck($result);

        return $result;
    }

    /**
     * Debug-only: compare two in-class implementations of the same InvoiceService aggregate math.
     * If these diverge, one copy was edited without the other — both should match InvoiceService::normalStore.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>|null payload for logging when mismatch
     */
    public function debugParityExplicitPrimaryVersusFrozenMirror(array $data): ?array
    {
        $gstType = $this->normalizeGstType((string) ($data['gst_type'] ?? 'none'));
        $validItems = $this->normalizeExplicitItems($data['items'] ?? []);
        if ($validItems === []) {
            return null;
        }

        $primary = $this->aggregateTotalsLikeInvoiceServiceNormalStore($validItems, $gstType);
        $mirror = $this->aggregateTotalsFrozenMirrorOfInvoiceServiceNormalStore($validItems, $gstType);
        $keys = ['vendor_total', 'subtotal', 'gst', 'grand_total', 'profit'];
        foreach ($keys as $k) {
            $a = (float) ($primary[$k] ?? 0);
            $b = (float) ($mirror[$k] ?? 0);
            if (abs($a - $b) > 0.00001) {
                return [
                    'primary' => $primary,
                    'mirror' => $mirror,
                    'first_mismatch' => $k,
                ];
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{items: list<array<string, mixed>>, totals: array<string, float>, meta: array<string, mixed>}
     */
    private function calculateExplicitLines(array $data, string $gstType): array
    {
        $validItems = $this->normalizeExplicitItems($data['items'] ?? []);
        if ($validItems === []) {
            throw new InvalidArgumentException('Add at least one line item.');
        }

        $totals = $this->aggregateTotalsLikeInvoiceServiceNormalStore($validItems, $gstType);
        $mirrorTotals = $this->aggregateTotalsFrozenMirrorOfInvoiceServiceNormalStore($validItems, $gstType);
        $this->aegis->detectDrift(
            [
                'subtotal' => $totals['subtotal'],
                'gst' => $totals['gst'],
                'grand_total' => $totals['grand_total'],
                'profit' => $totals['profit'],
            ],
            [
                'subtotal' => $mirrorTotals['subtotal'],
                'gst' => $mirrorTotals['gst'],
                'grand_total' => $mirrorTotals['grand_total'],
                'profit' => $mirrorTotals['profit'],
            ],
        );

        $itemsOut = [];
        foreach ($validItems as $item) {
            $itemsOut[] = [
                'name' => $item['name'],
                'quantity' => $item['qty'],
                'vendor_price' => $item['v_price'],
                'selling_price' => $item['s_price'],
                'line_total' => $item['total'],
                'item_source' => $item['src'],
            ];
        }

        return [
            'items' => $itemsOut,
            'totals' => [
                'subtotal' => $totals['subtotal'],
                'gst' => $totals['gst'],
                'grand_total' => $totals['grand_total'],
                'profit' => $totals['profit'],
            ],
            'meta' => [
                'mode' => 'explicit_lines',
                'source' => 'flowapex',
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{items: list<array<string, mixed>>, totals: array<string, float>, meta: array<string, mixed>}
     */
    private function calculateMarginPercent(array $data, string $gstType): array
    {
        $profitPercent = $data['profit_percent'] ?? $data['profitPercent'] ?? null;
        if ($profitPercent === null || ! is_numeric($profitPercent)) {
            throw new InvalidArgumentException('profit_percent is required for margin_percent mode.');
        }

        $profitPercent = (float) $profitPercent;
        $cameraCount = isset($data['camera_count']) ? max(0, (int) $data['camera_count']) : null;
        if ($cameraCount !== null && $cameraCount === 0) {
            $cameraCount = null;
        }

        $marginMode = (string) ($data['margin_mode'] ?? $data['marginMode'] ?? 'simple');
        if ($marginMode !== 'simple' && $marginMode !== 'constrained') {
            $marginMode = 'simple';
        }

        $useMarginEngine = (bool) ($data['use_margin_engine'] ?? $data['useMarginEngine'] ?? false);

        $fcItems = $this->normalizeMarginCalcItems($data['items'] ?? []);
        if ($fcItems === []) {
            throw new InvalidArgumentException('Add at least one line item with cost and name.');
        }

        if ($useMarginEngine) {
            $engineResult = $this->marginEngine->distribute($fcItems, $profitPercent);
            $packed = $this->flowCalc->mergeMarginEngineResultWithCctv($engineResult, $cameraCount);
            $merged = $packed['result'];
        } else {
            $merged = $this->flowCalc->calculateInvoice($fcItems, $profitPercent, $cameraCount, $marginMode);
        }

        $subtotalPreGst = (float) ($merged['final_total'] ?? 0.0);
        $gstTotals = $this->gstAmountAndGrandTotalFromSubtotal($subtotalPreGst, $gstType);

        $itemsOut = [];
        foreach ($merged['items'] as $row) {
            if (! is_array($row)) {
                continue;
            }
            $itemsOut[] = [
                'name' => (string) ($row['name'] ?? ''),
                'quantity' => (float) ($row['qty'] ?? 0),
                'vendor_price' => (float) ($row['vendor_price'] ?? 0),
                'selling_price' => (float) ($row['selling_price'] ?? 0),
                'line_total' => (float) ($row['line_total'] ?? 0),
                'margin_pct' => isset($row['margin_pct']) ? (float) $row['margin_pct'] : null,
            ];
        }

        return [
            'items' => $itemsOut,
            'totals' => [
                'subtotal' => $subtotalPreGst,
                'gst' => $gstTotals['gst'],
                'grand_total' => $gstTotals['grand_total'],
                'profit' => (float) ($merged['profit_amount'] ?? 0.0),
            ],
            'meta' => [
                'mode' => 'margin_percent',
                'source' => 'flowapex',
                'use_margin_engine' => $useMarginEngine,
                'margin_mode' => $marginMode,
            ],
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array{name: string, qty: int, v_price: float, s_price: float, total: float, src: string}>
     */
    private function normalizeExplicitItems(array $rows): array
    {
        $valid = [];
        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }
            $name = trim((string) ($row['name'] ?? ''));
            if ($name === '') {
                continue;
            }
            $qty = (int) ($row['quantity'] ?? $row['qty'] ?? 1);
            $qty = max(1, $qty);
            $vPrice = max(0.0, (float) ($row['vendor_price'] ?? $row['vendor'] ?? $row['v_price'] ?? 0));
            $sPrice = max(0.0, (float) ($row['selling_price'] ?? $row['selling'] ?? $row['s_price'] ?? 0));
            $total = $qty * $sPrice;
            $srcRaw = (string) ($row['item_source'] ?? $row['source'] ?? 'vendor');
            $src = $this->whitelistItemSource($srcRaw);
            $valid[] = [
                'name' => $name,
                'qty' => $qty,
                'v_price' => $vPrice,
                's_price' => $sPrice,
                'total' => $total,
                'src' => $src,
            ];
        }

        return $valid;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array{name: string, qty: float, vendor_price: float}>
     */
    private function normalizeMarginCalcItems(array $rows): array
    {
        $out = [];
        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }
            $name = trim((string) ($row['name'] ?? ''));
            $qty = (float) ($row['quantity'] ?? $row['qty'] ?? 0);
            $vPrice = (float) ($row['vendor_price'] ?? $row['vendor'] ?? $row['cost'] ?? 0);
            if ($name === '' || $qty <= 0 || $vPrice <= 0) {
                continue;
            }
            $out[] = [
                'name' => $name,
                'qty' => $qty,
                'vendor_price' => $vPrice,
            ];
        }

        return $out;
    }

    private function whitelistItemSource(string $src): string
    {
        $s = strtolower(trim($src));
        $allowed = ['vendor', 'exchange', 'stock'];

        return in_array($s, $allowed, true) ? $s : 'vendor';
    }

    private function normalizeGstType(string $gstType): string
    {
        $g = strtolower(trim($gstType));
        $allowed = ['none', '18_added', '18_deducted'];

        return in_array($g, $allowed, true) ? $g : 'none';
    }

    /**
     * Mirrors InvoiceService::normalStore totals (vendor roll-up, subtotal, GST, grand total, profit excl. GST).
     *
     * @param  list<array{name: string, qty: int, v_price: float, s_price: float, total: float, src: string}>  $validItems
     * @return array{vendor_total: float, subtotal: float, gst: float, grand_total: float, profit: float}
     */
    private function aggregateTotalsLikeInvoiceServiceNormalStore(array $validItems, string $gstType): array
    {
        $vendorTotal = 0.0;
        $subtotal = 0.0;
        foreach ($validItems as $item) {
            $vendorTotal += $item['qty'] * $item['v_price'];
            $subtotal += $item['total'];
        }

        $gstAmount = 0.0;
        if ($gstType === '18_added') {
            $gstAmount = $subtotal * 0.18;
        }
        if ($gstType === '18_deducted') {
            $gstAmount = $subtotal - ($subtotal / 1.18);
        }

        $finalTotal = $subtotal + ($gstType === '18_added' ? $gstAmount : 0);
        $profitExclGst = $subtotal - $vendorTotal;

        return [
            'vendor_total' => $vendorTotal,
            'subtotal' => $subtotal,
            'gst' => $gstAmount,
            'grand_total' => $finalTotal,
            'profit' => $profitExclGst,
        ];
    }

    /**
     * Frozen duplicate of {@see aggregateTotalsLikeInvoiceServiceNormalStore()} for runtime parity logging.
     * Must remain byte-for-byte aligned with InvoiceService::normalStore aggregate block.
     *
     * @param  list<array{name: string, qty: int, v_price: float, s_price: float, total: float, src: string}>  $validItems
     * @return array{vendor_total: float, subtotal: float, gst: float, grand_total: float, profit: float}
     */
    private function aggregateTotalsFrozenMirrorOfInvoiceServiceNormalStore(array $validItems, string $gstType): array
    {
        $vendorTotal = 0.0;
        $subtotal = 0.0;
        foreach ($validItems as $item) {
            $vendorTotal += $item['qty'] * $item['v_price'];
            $subtotal += $item['total'];
        }

        $gstAmount = 0.0;
        if ($gstType === '18_added') {
            $gstAmount = $subtotal * 0.18;
        }
        if ($gstType === '18_deducted') {
            $gstAmount = $subtotal - ($subtotal / 1.18);
        }

        $finalTotal = $subtotal + ($gstType === '18_added' ? $gstAmount : 0);
        $profitExclGst = $subtotal - $vendorTotal;

        return [
            'vendor_total' => $vendorTotal,
            'subtotal' => $subtotal,
            'gst' => $gstAmount,
            'grand_total' => $finalTotal,
            'profit' => $profitExclGst,
        ];
    }

    /**
     * @return array{gst: float, grand_total: float}
     */
    private function gstAmountAndGrandTotalFromSubtotal(float $subtotal, string $gstType): array
    {
        $gstAmount = 0.0;
        if ($gstType === '18_added') {
            $gstAmount = $subtotal * 0.18;
        }
        if ($gstType === '18_deducted') {
            $gstAmount = $subtotal - ($subtotal / 1.18);
        }

        $finalTotal = $subtotal + ($gstType === '18_added' ? $gstAmount : 0);

        return [
            'gst' => $gstAmount,
            'grand_total' => $finalTotal,
        ];
    }
}
