<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\AdminSidebarNav;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class InvoiceNumbersController extends Controller
{
    public function edit(): View
    {
        $adminNav = AdminSidebarNav::items('settings');
        $divisions = $this->activeDivisions();
        $divisionRows = $this->buildDivisionRows($divisions);

        $suggestedByKey = [];
        foreach ($divisionRows as $r) {
            $suggestedByKey[$r['setting_key']] = $r['suggested'];
        }

        return view('admin.settings.invoice_numbers', [
            'adminNav' => $adminNav,
            'divisionRows' => $divisionRows,
            'suggestedByKey' => $suggestedByKey,
            'hasDivisionsTable' => Schema::hasTable('divisions'),
            'hasSettingsTable' => Schema::hasTable('company_settings'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        if (! Schema::hasTable('company_settings')) {
            return redirect()
                ->route('admin.settings.invoice-numbers.edit')
                ->with('error', 'Database table company_settings is missing. Run migrations.');
        }

        $divisions = $this->activeDivisions();
        if ($divisions->isEmpty()) {
            return redirect()
                ->route('admin.settings.invoice-numbers.edit')
                ->with('error', 'No active divisions found.');
        }

        $rules = [];
        foreach ($divisions as $d) {
            $key = $this->settingKeyForCode((string) $d->short_code);
            $rules[$key] = ['required', 'integer', 'min:1'];
        }

        $validated = $request->validate($rules);
        $empId = (int) $request->user()->getAuthIdentifier();
        $now = now();

        $rows = [];
        foreach ($divisions as $d) {
            $key = $this->settingKeyForCode((string) $d->short_code);
            $val = max(1, (int) ($validated[$key] ?? 1));
            $rows[] = [
                'setting_key' => $key,
                'setting_value' => (string) $val,
                'updated_by' => $empId,
                'updated_at' => $now,
            ];
        }

        try {
            DB::table('company_settings')->upsert(
                $rows,
                ['setting_key'],
                ['setting_value', 'updated_by', 'updated_at'],
            );
        } catch (\Throwable) {
            return back()
                ->withInput()
                ->with('error', 'Could not save. Please try again.');
        }

        $this->logActivity($request, $empId, $divisions);

        return redirect()
            ->route('admin.settings.invoice-numbers.edit')
            ->with('success', 'Invoice number settings saved. Next invoices will use these values.');
    }

    /**
     * @return Collection<int, object{id: int, short_code: string, name: ?string}>
     */
    private function activeDivisions(): Collection
    {
        if (! Schema::hasTable('divisions')) {
            return collect();
        }

        $q = DB::table('divisions')->orderBy('short_code');

        if (Schema::hasColumn('divisions', 'status')) {
            $q->where('status', 'active');
        }

        return $q->get(['id', 'short_code', 'name']);
    }

    /**
     * @param  Collection<int, object{id: int, short_code: string, name: ?string}>  $divisions
     * @return list<array{code: string, name: string, setting_key: string, value: int, current_max: int, suggested: int}>
     */
    private function buildDivisionRows(Collection $divisions): array
    {
        $keys = [];
        foreach ($divisions as $d) {
            $keys[] = $this->settingKeyForCode((string) $d->short_code);
        }

        $nextFromDb = [];
        if (Schema::hasTable('company_settings') && $keys !== []) {
            foreach (DB::table('company_settings')->whereIn('setting_key', $keys)->get(['setting_key', 'setting_value']) as $row) {
                $k = (string) $row->setting_key;
                $v = (string) ($row->setting_value ?? '');
                $nextFromDb[$k] = $v !== '' ? (int) $v : null;
            }
        }

        $out = [];
        foreach ($divisions as $d) {
            $code = (string) $d->short_code;
            $key = $this->settingKeyForCode($code);
            $currentMax = $this->currentMaxNumericSuffix($code);
            $suggested = $currentMax + 1;
            $stored = $nextFromDb[$key] ?? null;
            $value = $stored !== null ? $stored : $suggested;

            $out[] = [
                'code' => $code,
                'name' => (string) ($d->name ?? ''),
                'setting_key' => $key,
                'value' => $value,
                'current_max' => $currentMax,
                'suggested' => $suggested,
            ];
        }

        return $out;
    }

    private function settingKeyForCode(string $shortCode): string
    {
        return strtolower(trim($shortCode)).'_invoice_next';
    }

    private function currentMaxNumericSuffix(string $shortCode): int
    {
        if (! Schema::hasTable('invoices') || ! Schema::hasColumn('invoices', 'invoice_number')) {
            return 0;
        }

        $prefix = strtoupper(trim($shortCode)).'-';

        $last = DB::table('invoices')
            ->where('invoice_number', 'like', $prefix.'%')
            ->orderByDesc('id')
            ->value('invoice_number');

        if ($last === null || $last === '') {
            return 0;
        }

        if (preg_match('/([0-9]+)$/', (string) $last, $m)) {
            return (int) $m[1];
        }

        return 0;
    }

    /**
     * @param  Collection<int, object{id: int, short_code: string}>  $divisions
     */
    private function logActivity(Request $request, int $employeeId, Collection $divisions): void
    {
        if (! Schema::hasTable('activity_log')) {
            return;
        }

        $codes = $divisions->pluck('short_code')->implode(', ');
        $row = [
            'employee_id' => $employeeId,
            'action' => 'update_invoice_numbers',
            'module' => 'settings',
            'record_id' => null,
            'details' => 'Invoice next numbers updated for divisions: '.$codes,
            'ip_address' => $request->ip(),
        ];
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
