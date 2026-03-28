<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

class DailyJobApprovalController extends Controller
{
    public function show(): Response
    {
        $today = now()->toDateString();
        $cutoff = (string) config('flow.data_cutoff_date', '2024-01-01');

        $todayJobs = $this->loadTodayJobs($today, $cutoff);
        $byDivision = $this->groupByDivisionCode($todayJobs);
        $unapprovedCount = count(array_filter($todayJobs, fn ($j) => empty($j->admin_approved)));

        $byDivisionSerialized = [];
        foreach ($byDivision as $code => $jobs) {
            $byDivisionSerialized[$code] = array_values(array_map(
                static fn ($j) => json_decode(json_encode($j), true, 512, JSON_THROW_ON_ERROR),
                $jobs
            ));
        }

        $stubCust = 999_999_997;

        return Inertia::render('Admin/ApproveDay', [
            'today' => $today,
            'cutoff' => $cutoff,
            'byDivision' => $byDivisionSerialized,
            'todayJobCount' => count($todayJobs),
            'unapprovedCount' => $unapprovedCount,
            'hasApprovalColumns' => Schema::hasTable('jobs')
                && Schema::hasColumn('jobs', 'admin_approved'),
            'approveDayUrl' => route('admin.approve-day.approve'),
            'jobsIndexPath' => route('admin.jobs.index', [], false),
            'customerShowUrlTpl' => str_replace((string) $stubCust, '__ID__', route('crm.customers.show', ['customer' => $stubCust])),
        ]);
    }

    public function approveAll(Request $request): RedirectResponse
    {
        if (! Schema::hasTable('jobs') || ! Schema::hasColumn('jobs', 'admin_approved')) {
            return redirect()->route('admin.approve-day')->with('error', 'Job approval columns are not available.');
        }

        $request->validate([
            'approve_all' => ['required', 'in:1'],
        ]);

        $today = now()->toDateString();
        $cutoff = (string) config('flow.data_cutoff_date', '2024-01-01');
        $adminId = (int) $request->user()->getAuthIdentifier();

        $update = [
            'admin_approved' => 1,
        ];

        if (Schema::hasColumn('jobs', 'approved_at')) {
            $update['approved_at'] = now();
        }
        if (Schema::hasColumn('jobs', 'approved_by')) {
            $update['approved_by'] = $adminId;
        }

        $affected = DB::table('jobs')
            ->whereRaw('DATE(COALESCE(start_time, created_at)) = ?', [$today])
            ->whereRaw('DATE(COALESCE(start_time, created_at)) >= ?', [$cutoff])
            ->update($update);

        $msg = $affected > 0
            ? 'All '.$affected.' job'.($affected !== 1 ? 's' : '').' for today have been approved!'
            : 'No pending jobs to approve.';

        return redirect()->route('admin.approve-day')->with('success', $msg);
    }

    /**
     * @return list<object>
     */
    private function loadTodayJobs(string $today, string $cutoff): array
    {
        if (! Schema::hasTable('jobs')) {
            return [];
        }

        $timelineExists = Schema::hasTable('job_timeline');

        $q = DB::table('jobs as j')
            ->leftJoin('customers as c', 'c.id', '=', 'j.customer_id')
            ->leftJoin('divisions as d', 'd.id', '=', 'j.division_id')
            ->leftJoin('employees as cr', 'cr.id', '=', 'j.created_by')
            ->whereRaw('DATE(COALESCE(j.start_time, j.created_at)) = ?', [$today])
            ->whereRaw('DATE(COALESCE(j.start_time, j.created_at)) >= ?', [$cutoff])
            ->orderBy('d.short_code')
            ->orderByRaw('COALESCE(j.start_time, j.created_at) ASC');

        $select = [
            'j.*',
            DB::raw('c.name as customer_name'),
            DB::raw('d.short_code'),
            DB::raw('d.name as division_name'),
            DB::raw('cr.name as created_by_name'),
        ];
        $select[] = $timelineExists
            ? DB::raw('(SELECT COUNT(*) FROM job_timeline t WHERE t.job_id = j.id) as timeline_count')
            : DB::raw('0 as timeline_count');

        $q->select($select);

        try {
            return $q->get()->all();
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * @param  list<object>  $jobs
     * @return array<string, list<object>>
     */
    private function groupByDivisionCode(array $jobs): array
    {
        $out = [];
        foreach ($jobs as $j) {
            $code = trim((string) ($j->short_code ?? ''));
            if ($code === '') {
                $code = 'Other';
            }
            $out[$code] ??= [];
            $out[$code][] = $j;
        }

        return $out;
    }
}
