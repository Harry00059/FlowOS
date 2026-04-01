<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\FlowApex\FlowApexService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use Throwable;

class FlowApexController extends Controller
{
    public function __construct(
        private readonly FlowApexService $flowApex,
    ) {}

    public function calculate(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'mode' => ['nullable', 'string', Rule::in(['explicit_lines', 'margin_percent'])],
            'gst_type' => ['nullable', 'string', Rule::in(['none', '18_added', '18_deducted'])],
            'items' => ['required', 'array', 'min:1'],
            'items.*.name' => ['nullable', 'string'],
            'items.*.quantity' => ['nullable', 'numeric'],
            'items.*.qty' => ['nullable', 'numeric'],
            'items.*.vendor_price' => ['nullable', 'numeric'],
            'items.*.vendor' => ['nullable', 'numeric'],
            'items.*.v_price' => ['nullable', 'numeric'],
            'items.*.selling_price' => ['nullable', 'numeric'],
            'items.*.selling' => ['nullable', 'numeric'],
            'items.*.s_price' => ['nullable', 'numeric'],
            'items.*.item_source' => ['nullable', 'string'],
            'items.*.source' => ['nullable', 'string'],
            'items.*.cost' => ['nullable', 'numeric'],
            'profit_percent' => ['nullable', 'numeric'],
            'profitPercent' => ['nullable', 'numeric'],
            'camera_count' => ['nullable', 'integer', 'min:0'],
            'margin_mode' => ['nullable', 'string', Rule::in(['simple', 'constrained'])],
            'marginMode' => ['nullable', 'string', Rule::in(['simple', 'constrained'])],
            'use_margin_engine' => ['nullable', 'boolean'],
            'useMarginEngine' => ['nullable', 'boolean'],
        ]);

        if (($validated['mode'] ?? 'explicit_lines') === 'margin_percent'
            && ! isset($validated['profit_percent'])
            && ! isset($validated['profitPercent'])) {
            return response()->json([
                'message' => 'The profit percent field is required when mode is margin_percent.',
            ], 422);
        }

        try {
            $result = $this->flowApex->calculateInvoice($validated);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['message' => 'Calculation failed.'], 500);
        }

        $this->logFlowApexParityAndInvariant($validated, $result);

        return response()->json($result);
    }

    /**
     * @param  array<string, mixed>  $validated
     * @param  array<string, mixed>  $result
     */
    private function logFlowApexParityAndInvariant(array $validated, array $result): void
    {
        $mode = (string) ($result['meta']['mode'] ?? '');
        $gstType = (string) ($validated['gst_type'] ?? 'none');

        if ($mode === 'explicit_lines') {
            $mismatch = $this->flowApex->debugParityExplicitPrimaryVersusFrozenMirror($validated);
            if ($mismatch !== null) {
                Log::warning('flowapex.parity.primary_vs_frozen_mirror_mismatch', $mismatch);
            }
        }

        $totals = $result['totals'] ?? [];
        if (! is_array($totals)) {
            return;
        }

        $subtotal = (float) ($totals['subtotal'] ?? 0);
        $gst = (float) ($totals['gst'] ?? 0);
        $grand = (float) ($totals['grand_total'] ?? 0);
        $expectedGrand = $subtotal + ($gstType === '18_added' ? $gst : 0);

        if (abs($expectedGrand - $grand) > 0.00001) {
            Log::warning('flowapex.parity.grand_total_invariant_failed', [
                'mode' => $mode,
                'gst_type' => $gstType,
                'subtotal' => $subtotal,
                'gst' => $gst,
                'grand_total' => $grand,
                'expected_grand_total' => $expectedGrand,
            ]);
        }

        Log::debug('flowapex.calculate', [
            'mode' => $mode,
            'gst_type' => $gstType,
            'totals' => $totals,
        ]);
    }
}
