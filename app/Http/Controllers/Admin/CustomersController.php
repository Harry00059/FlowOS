<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\CustomerDirectory;
use App\Support\InertiaProps;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class CustomersController extends Controller
{
    public function show(int $customer): InertiaResponse
    {
        if (! Schema::hasTable('customers')) {
            abort(404);
        }

        $row = DB::table('customers')->where('id', $customer)->first();

        abort_if($row === null, 404);

        $recentJobs = collect();

        if (Schema::hasTable('jobs')) {
            $recentJobs = DB::table('jobs')
                ->where('customer_id', $customer)
                ->orderByDesc('id')
                ->limit(20)
                ->get(['id', 'job_number', 'status', 'created_at']);
        }

        $jobSummary = $this->jobSummaryForCustomer($customer);
        $invoiceSummary = $this->invoiceSummaryForCustomer($customer);
        $divisionCode = $this->divisionShortCodeForCustomer($row);
        $divPresentation = CustomerDirectory::divisionPresentation();
        $divisionChipClass = $divisionCode !== '' && isset($divPresentation[$divisionCode])
            ? $divPresentation[$divisionCode]['chip']
            : 'border-[var(--border)] bg-[var(--surface2)] text-[var(--muted)]';

        return Inertia::render('Admin/Customers/Show', InertiaProps::encode([
            'customer' => $row,
            'recentJobs' => $recentJobs,
            'jobSummary' => $jobSummary,
            'invoiceSummary' => $invoiceSummary,
            'divisionCode' => $divisionCode,
            'divisionChipClass' => $divisionChipClass,
            'crmUrl' => route('crm.customers.show', $customer),
            'invoicesUrl' => route('invoices.index', ['customer_id' => $customer]),
            'jobsFilterUrl' => route('admin.jobs.index', ['q' => $row->name ?? '']),
        ]));
    }

    /**
     * @return array{total: int, active: int, last_job_at: ?Carbon}
     */
    private function jobSummaryForCustomer(int $customerId): array
    {
        $out = ['total' => 0, 'active' => 0, 'last_job_at' => null];

        if (! Schema::hasTable('jobs')) {
            return $out;
        }

        $q = DB::table('jobs')->where('customer_id', $customerId);
        $out['total'] = (int) (clone $q)->count();

        if (Schema::hasColumn('jobs', 'status')) {
            $out['active'] = (int) (clone $q)->where('status', 'In Progress')->count();
        }

        $dateCol = Schema::hasColumn('jobs', 'created_at') ? 'created_at' : null;
        if ($dateCol !== null) {
            $raw = (clone $q)->max($dateCol);
            if ($raw !== null) {
                $out['last_job_at'] = Carbon::parse($raw);
            }
        }

        return $out;
    }

    /**
     * @return array{count: int, last_at: ?Carbon}|null
     */
    private function invoiceSummaryForCustomer(int $customerId): ?array
    {
        if (! Schema::hasTable('invoices') || ! Schema::hasColumn('invoices', 'customer_id')) {
            return null;
        }

        $q = DB::table('invoices')->where('customer_id', $customerId);
        if (Schema::hasColumn('invoices', 'is_deleted')) {
            $q->where(function ($w): void {
                $w->whereNull('is_deleted')->orWhere('is_deleted', 0);
            });
        }

        $count = (int) (clone $q)->count();
        $lastAt = null;
        if (Schema::hasColumn('invoices', 'created_at')) {
            $raw = (clone $q)->max('created_at');
            if ($raw !== null) {
                $lastAt = Carbon::parse($raw);
            }
        }

        return ['count' => $count, 'last_at' => $lastAt];
    }

    private function divisionShortCodeForCustomer(object $customer): string
    {
        if (! Schema::hasTable('divisions') || ! Schema::hasColumn('customers', 'division_id')) {
            return '';
        }

        $divId = (int) ($customer->division_id ?? 0);
        if ($divId <= 0) {
            return '';
        }

        $code = DB::table('divisions')->where('id', $divId)->value('short_code');

        return $code !== null ? strtoupper((string) $code) : '';
    }
}
