<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class CpRatesController extends Controller
{
    private const MAX_RATE = 100000.0;

    /** @var array<string, array{icon: string, label: string}> */
    private const CATEGORY_LABELS = [
        'screen' => ['icon' => '🖨️', 'label' => 'Screen Printing'],
        'offset' => ['icon' => '📄', 'label' => 'Offset Printing'],
        'addon' => ['icon' => '✨', 'label' => 'Add-ons (per card)'],
    ];

    public function edit(): Response
    {
        if (! Schema::hasTable('cp_pricing_settings')) {
            return Inertia::render('Admin/Settings/CpRates', [
                'categories' => [],
                'originals' => (object) [],
                'hasTable' => false,
                'updateUrl' => route('admin.cp-rates.update'),
                'settingsHubUrl' => route('admin.settings.index'),
            ]);
        }

        $ratesRaw = DB::table('cp_pricing_settings')
            ->select(['id', 'category', 'setting_key', 'setting_label', 'setting_value', 'updated_at'])
            ->orderBy('category')
            ->orderBy('id')
            ->get();

        /** @var Collection<string, Collection<int, object>> $grouped */
        $grouped = $ratesRaw->groupBy('category');

        $originals = [];
        foreach ($ratesRaw as $r) {
            $originals[(string) ((int) $r->id)] = (float) $r->setting_value;
        }

        $categoriesPayload = [];
        foreach ($grouped as $cat => $rows) {
            $cl = self::CATEGORY_LABELS[$cat] ?? ['icon' => '📋', 'label' => Str::title((string) $cat)];
            $categoriesPayload[] = [
                'category' => (string) $cat,
                'icon' => $cl['icon'],
                'label' => $cl['label'],
                'rows' => $rows->map(static function ($r): array {
                    $updated = $r->updated_at ?? null;

                    return [
                        'id' => (int) $r->id,
                        'setting_key' => (string) $r->setting_key,
                        'setting_label' => (string) $r->setting_label,
                        'setting_value' => (float) $r->setting_value,
                        'updated_at_label' => $updated ? Carbon::parse($updated)->format('d M Y, h:i A') : null,
                    ];
                })->values()->all(),
            ];
        }

        return Inertia::render('Admin/Settings/CpRates', [
            'categories' => $categoriesPayload,
            'originals' => $originals,
            'hasTable' => true,
            'updateUrl' => route('admin.cp-rates.update'),
            'settingsHubUrl' => route('admin.settings.index'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        if (! Schema::hasTable('cp_pricing_settings')) {
            return redirect()
                ->route('admin.cp-rates.edit')
                ->with('error', 'Pricing table cp_pricing_settings is missing.');
        }

        $ratesInput = $request->input('rates');
        if (! is_array($ratesInput) || $ratesInput === []) {
            return redirect()
                ->route('admin.cp-rates.edit')
                ->with('error', 'No rates submitted.');
        }

        $request->validate([
            'rates' => ['required', 'array', 'min:1'],
            'rates.*' => ['nullable', 'numeric', 'min:0', 'max:'.(int) self::MAX_RATE],
        ]);

        $validIds = DB::table('cp_pricing_settings')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $empId = (int) $request->user()->getAuthIdentifier();
        $changes = [];

        try {
            DB::transaction(function () use ($ratesInput, $validIds, $empId, &$changes) {
                foreach ($ratesInput as $idRaw => $valueRaw) {
                    $id = (int) $idRaw;
                    if (! in_array($id, $validIds, true)) {
                        continue;
                    }

                    $clamped = min(max(0.0, (float) $valueRaw), self::MAX_RATE);
                    $payload = [
                        'setting_value' => $clamped,
                    ];
                    if (Schema::hasColumn('cp_pricing_settings', 'updated_by')) {
                        $payload['updated_by'] = $empId;
                    }
                    if (Schema::hasColumn('cp_pricing_settings', 'updated_at')) {
                        $payload['updated_at'] = now();
                    }

                    DB::table('cp_pricing_settings')->where('id', $id)->update($payload);
                    $changes[] = 'ID:'.$id.'=₹'.$clamped;
                }
            });
        } catch (\Throwable $e) {
            report($e);

            return redirect()
                ->route('admin.cp-rates.edit')
                ->with('error', 'Failed to update rates. Please try again.');
        }

        if ($changes === []) {
            return redirect()
                ->route('admin.cp-rates.edit')
                ->with('error', 'No valid rates to update.');
        }

        $this->logRateUpdate($request, $empId, $changes);

        return redirect()
            ->route('admin.cp-rates.edit')
            ->with('success', 'Pricing updated successfully! All new quotations will use the new rates.');
    }

    /**
     * @param  list<string>  $changes
     */
    private function logRateUpdate(Request $request, int $employeeId, array $changes): void
    {
        if (! Schema::hasTable('activity_log')) {
            return;
        }

        $det = 'Updated CP rates: '.implode(', ', $changes);
        $row = [
            'employee_id' => $employeeId,
            'action' => 'update_rates',
            'module' => 'cp_pricing',
            'details' => $det,
            'ip_address' => $request->ip(),
        ];

        if (Schema::hasColumn('activity_log', 'record_id')) {
            $row['record_id'] = null;
        }
        if (Schema::hasColumn('activity_log', 'created_at')) {
            $row['created_at'] = now();
        }

        try {
            DB::table('activity_log')->insert($row);
        } catch (\Throwable) {
            //
        }
    }
}
