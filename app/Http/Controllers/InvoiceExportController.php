<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Support\InvoiceListFilters;
use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Shuchkin\SimpleXLSXGen;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Export invoices to CSV or Excel (same filters as legacy view.php; bulk by ?ids=).
 */
class InvoiceExportController extends Controller
{
    /** @var list<string> */
    private const FORMATS = ['csv', 'excel'];

    public function __invoke(Request $request): SymfonyResponse
    {
        if (! Schema::hasTable('invoices')) {
            abort(404);
        }

        $role = (string) ($request->user()->role ?? '');
        $empId = (int) $request->user()->getAuthIdentifier();

        $format = InvoiceListFilters::whitelist((string) $request->query('format', 'csv'), self::FORMATS, 'csv');

        $rawIds = $this->parseIds((string) $request->query('ids', ''));

        if ($rawIds !== []) {
            if ($role === 'employee') {
                $rawIds = $this->filterInvoiceIdsForEmployee($rawIds, $empId);
            }
            if ($rawIds === []) {
                return response('', 204);
            }
            $rows = $this->runExportQueryForIds($rawIds);
        } else {
            $rows = $this->runExportQueryFiltered($request, $role, $empId);
        }

        $data = $this->buildDataArray($rows);

        $fname = 'invoices_'.now()->format('Y-m-d');

        if ($format === 'excel') {
            $binary = (string) SimpleXLSXGen::fromArray($data);

            return response($binary, 200, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Content-Disposition' => 'attachment; filename="'.$fname.'.xlsx"',
                'Pragma' => 'no-cache',
            ]);
        }

        return new StreamedResponse(function () use ($data) {
            echo "\xEF\xBB\xBF";
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }
            foreach ($data as $row) {
                fputcsv($out, $row);
            }
            fclose($out);
        }, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$fname.'.csv"',
            'Pragma' => 'no-cache',
        ]);
    }

    /**
     * @return list<int>
     */
    private function parseIds(string $raw): array
    {
        if ($raw === '') {
            return [];
        }

        $parts = array_filter(array_map('intval', explode(',', $raw)));

        return array_values(array_unique(array_filter($parts, fn (int $id): bool => $id > 0)));
    }

    /**
     * @param  list<int>  $ids
     * @return list<int>
     */
    private function filterInvoiceIdsForEmployee(array $ids, int $empId): array
    {
        $q = DB::table('invoices as i')
            ->whereIn('i.id', $ids);

        InvoiceListFilters::applyNotDeleted($q);

        if (Schema::hasTable('jobs')) {
            $q->leftJoin('jobs as j', 'j.id', '=', 'i.job_id')
                ->where(function ($w) use ($empId) {
                    $w->where('i.created_by', $empId)->orWhere('j.assigned_to', $empId);
                });
        } else {
            $q->where('i.created_by', $empId);
        }

        return $q->distinct()->pluck('i.id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * @param  list<int>  $ids
     */
    private function runExportQueryForIds(array $ids): Collection
    {
        $q = $this->baseExportQuery();

        InvoiceListFilters::applyNotDeleted($q);

        $q->whereIn('i.id', $ids);

        return $this->orderExport($q)->get();
    }

    private function runExportQueryFiltered(Request $request, string $role, int $empId): Collection
    {
        $q = $this->baseExportQuery();

        InvoiceListFilters::applyNotDeleted($q);
        InvoiceListFilters::applyRequestFilters($q, $request, $role, $empId);

        return $this->orderExport($q)->get();
    }

    private function orderExport(Builder $q): Builder
    {
        if (Schema::hasColumn('invoices', 'created_at')) {
            $q->orderByDesc('i.created_at');
        } else {
            $q->orderByDesc('i.id');
        }

        return $q;
    }

    private function baseExportQuery(): Builder
    {
        $q = DB::table('invoices as i');

        if (InvoiceListFilters::hasCustomerJoin()) {
            $q->leftJoin('customers as c', 'c.id', '=', 'i.customer_id');
        }

        if (Schema::hasTable('divisions') && Schema::hasColumn('invoices', 'division_id')) {
            $q->leftJoin('divisions as d', 'd.id', '=', 'i.division_id');
        }

        if (Schema::hasTable('jobs') && Schema::hasColumn('invoices', 'job_id')) {
            $q->leftJoin('jobs as j', 'j.id', '=', 'i.job_id');
        }

        if (Schema::hasTable('employees') && Schema::hasColumn('invoices', 'created_by')) {
            $q->leftJoin('employees as e', 'e.id', '=', 'i.created_by');
        } elseif (Schema::hasTable('users') && Schema::hasColumn('invoices', 'created_by')) {
            $q->leftJoin('users as e', 'e.id', '=', 'i.created_by');
        }

        $select = $this->exportSelectList();
        $q->select($select);

        return $q;
    }

    /**
     * @return list<string|Expression>
     */
    private function exportSelectList(): array
    {
        $cols = [];
        if (Schema::hasColumn('invoices', 'invoice_number')) {
            $cols[] = 'i.invoice_number';
        } else {
            $cols[] = DB::raw('NULL as invoice_number');
        }

        if (InvoiceListFilters::hasCustomerJoin()) {
            $cols[] = 'c.name as customer_name';
            $cols[] = 'c.mobile';
        } else {
            $cols[] = DB::raw('NULL as customer_name');
            $cols[] = DB::raw('NULL as mobile');
        }

        if (Schema::hasTable('divisions')) {
            $cols[] = 'd.short_code as division';
        } else {
            $cols[] = DB::raw('NULL as division');
        }

        foreach (['final_total', 'amount_paid', 'balance', 'payment_status', 'payment_mode', 'gst_type', 'gst_amount', 'created_at', 'notes'] as $c) {
            if (Schema::hasColumn('invoices', $c)) {
                $cols[] = 'i.'.$c;
            } else {
                $cols[] = DB::raw('NULL as '.$c);
            }
        }

        if (Schema::hasTable('jobs') && Schema::hasColumn('jobs', 'job_number')) {
            $cols[] = 'j.job_number';
        } else {
            $cols[] = DB::raw('NULL as job_number');
        }

        if (Schema::hasTable('employees') || Schema::hasTable('users')) {
            $cols[] = 'e.name as created_by';
        } else {
            $cols[] = DB::raw('NULL as created_by');
        }

        return $cols;
    }

    /**
     * @param  Collection<int, object>  $rows
     * @return list<list<string>>
     */
    private function buildDataArray(Collection $rows): array
    {
        $headers = [
            'Invoice No', 'Customer', 'Mobile', 'Division',
            'Total (₹)', 'Paid (₹)', 'Balance (₹)',
            'Status', 'Payment Mode', 'GST Type', 'GST (₹)',
            'Date', 'Job No', 'Created By', 'Notes',
        ];
        $data = [$headers];

        foreach ($rows as $r) {
            $createdAt = $r->created_at ?? null;
            $dateStr = '';
            if ($createdAt !== null && $createdAt !== '') {
                try {
                    $dateStr = Carbon::parse((string) $createdAt)->format('d M Y');
                } catch (\Throwable) {
                    $dateStr = (string) $createdAt;
                }
            }

            $ps = (string) ($r->payment_status ?? '');
            $statusLabel = $ps !== '' ? ucfirst($ps) : '';

            $data[] = [
                (string) ($r->invoice_number ?? ''),
                (string) ($r->customer_name ?? ''),
                (string) ($r->mobile ?? ''),
                (string) ($r->division ?? ''),
                number_format((float) ($r->final_total ?? 0), 2, '.', ''),
                number_format((float) ($r->amount_paid ?? 0), 2, '.', ''),
                number_format((float) ($r->balance ?? 0), 2, '.', ''),
                $statusLabel,
                (string) ($r->payment_mode ?? ''),
                (string) ($r->gst_type ?? ''),
                number_format((float) ($r->gst_amount ?? 0), 2, '.', ''),
                $dateStr,
                (string) ($r->job_number ?? ''),
                (string) ($r->created_by ?? ''),
                (string) ($r->notes ?? ''),
            ];
        }

        return $data;
    }
}
