<?php

namespace App\Http\Controllers\Employee;

use App\Http\Controllers\Controller;
use App\Support\EmployeeDashboard;
use App\Support\EmployeeSidebarNav;
use Illuminate\Database\Query\Expression;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function index(Request $request): Response
    {
        $request->user()?->loadMissing('uiPreference');
        $dashboardLayout = data_get($request->user()?->uiPreference?->preferences, 'dashboard_layouts.employee.widgets', []);

        $adminNav = EmployeeSidebarNav::items('dashboard');
        $empId = (int) auth()->id();

        $dateRange = $request->query('range');
        $dateRange = $dateRange === 'week' ? 'week' : 'today';

        $empDivs = EmployeeDashboard::parseDivisions(session('divisions'));
        $hasGc = in_array('GC', $empDivs, true);
        $hasCp = in_array('CP', $empDivs, true);

        $canCctv = ! empty(session('can_cctv'));
        $canWedding = ! empty(session('can_wedding'));
        $canOtherPrinting = ! empty(session('can_other_printing'));
        $canNormalInvoice = ! empty(session('can_normal_invoice'));
        $canQuickBill = ! empty(session('can_quick_bill'));

        $createOptions = array_filter([
            $canQuickBill, $canCctv, $canWedding, $canOtherPrinting, $canNormalInvoice,
        ]);
        $hasMultipleCreate = count($createOptions) >= 2;

        $empty = [
            'myJobs' => collect(),
            'todayJobs' => collect(),
            'nextJob' => null,
            'priorityTasks' => collect(),
            'jobsByArea' => collect(),
            'cpUpcomingEvents' => collect(),
            'noteAlerts' => [],
            'agg' => [
                'total' => 0,
                'pending' => 0,
                'on_hold' => 0,
                'in_progress' => 0,
                'done_today' => 0,
                'urgent_count' => 0,
            ],
            'doneYesterday' => 0,
            'revToday' => 0.0,
            'revWeek' => 0.0,
            'jobsCreatedToday' => 0,
        ];

        if (! Schema::hasTable('jobs')) {
            return Inertia::render('Employee/Dashboard', $this->toInertiaProps(array_merge(
                $this->shellVars($adminNav, $dateRange, $hasGc, $hasCp, $canCctv, $canWedding, $canOtherPrinting, $canNormalInvoice, $canQuickBill, $hasMultipleCreate, 0),
                $empty,
                [
                    'greetingPeriod' => EmployeeDashboard::greetingSegment(),
                    'alertLabels' => EmployeeDashboard::noteAlertLabels(),
                    'notesToResolve' => 0,
                    'totalActive' => 0,
                    'totalMyJobs' => 0,
                    'doneDelta' => 0,
                    'nextJobCallHref' => '',
                    'aiConfig' => EmployeeDashboard::dashboardAiConfig(0, $empty['agg'], null, collect()),
                    'dashboardLayout' => $dashboardLayout,
                ]
            )));
        }

        $myJobs = DB::table('jobs as j')
            ->leftJoin('customers as c', 'c.id', '=', 'j.customer_id')
            ->leftJoin('divisions as d', 'd.id', '=', 'j.division_id')
            ->where(function ($inner) use ($empId): void {
                $inner->where('j.assigned_to', $empId)->orWhere('j.created_by', $empId);
            })
            ->orderByDesc('j.created_at')
            ->limit(10)
            ->select($this->jobListCustomerSelect())
            ->get();

        $todayJobsQuery = DB::table('jobs as j')
            ->leftJoin('customers as c', 'c.id', '=', 'j.customer_id')
            ->leftJoin('divisions as d', 'd.id', '=', 'j.division_id')
            ->where(function ($inner) use ($empId): void {
                $inner->where('j.assigned_to', $empId)->orWhere('j.created_by', $empId);
            });

        if ($dateRange === 'week') {
            $todayJobsQuery->where('j.created_at', '>=', now()->subDays(7));
        } else {
            $todayJobsQuery->whereDate('j.created_at', now()->toDateString());
        }

        $todayJobs = $todayJobsQuery
            ->orderByDesc('j.created_at')
            ->limit(10)
            ->select($this->jobListCustomerSelect())
            ->get();

        $aggRow = DB::table('jobs')
            ->where(function ($q) use ($empId): void {
                $q->where('assigned_to', $empId)->orWhere('created_by', $empId);
            })
            ->selectRaw(
                'COUNT(*) AS total,
                SUM(status = ?) AS pending,
                SUM(status = ?) AS on_hold,
                SUM(status = ?) AS in_progress,
                SUM(status = ? AND DATE(updated_at) = CURDATE()) AS done_today,
                SUM(status IN (?, ?) AND priority IN (?, ?)) AS urgent_count',
                [
                    EmployeeDashboard::STATUS_PENDING,
                    EmployeeDashboard::STATUS_ON_HOLD,
                    EmployeeDashboard::STATUS_IN_PROGRESS,
                    EmployeeDashboard::STATUS_COMPLETED,
                    EmployeeDashboard::STATUS_PENDING,
                    EmployeeDashboard::STATUS_IN_PROGRESS,
                    'urgent',
                    'high',
                ]
            )
            ->first();

        $agg = [
            'total' => (int) ($aggRow->total ?? 0),
            'pending' => (int) ($aggRow->pending ?? 0),
            'on_hold' => (int) ($aggRow->on_hold ?? 0),
            'in_progress' => (int) ($aggRow->in_progress ?? 0),
            'done_today' => (int) ($aggRow->done_today ?? 0),
            'urgent_count' => (int) ($aggRow->urgent_count ?? 0),
        ];

        $noteAlerts = [];
        if (Schema::hasTable('job_notes')) {
            $rows = DB::table('job_notes as n')
                ->join('jobs as j', 'j.id', '=', 'n.job_id')
                ->where(function ($q) use ($empId): void {
                    $q->where('j.assigned_to', $empId)->orWhere('j.created_by', $empId);
                })
                ->where('n.is_resolved', 0)
                ->groupBy('n.note_type')
                ->selectRaw('n.note_type, COUNT(*) AS cnt')
                ->get();
            foreach ($rows as $r) {
                $noteAlerts[(string) $r->note_type] = (int) $r->cnt;
            }
        }

        $nj = DB::table('jobs as j')
            ->leftJoin('customers as c', 'c.id', '=', 'j.customer_id')
            ->leftJoin('divisions as d', 'd.id', '=', 'j.division_id')
            ->where(function ($inner) use ($empId): void {
                $inner->where('j.assigned_to', $empId)->orWhere('j.created_by', $empId);
            })
            ->whereIn('j.status', [EmployeeDashboard::STATUS_IN_PROGRESS, EmployeeDashboard::STATUS_PENDING])
            ->orderByRaw('FIELD(j.priority, ?, ?, ?, ?)', ['urgent', 'high', 'normal', 'low'])
            ->orderByRaw('j.status = ? DESC', [EmployeeDashboard::STATUS_IN_PROGRESS])
            ->orderBy('j.created_at')
            ->limit(1)
            ->select($this->jobListCustomerSelect())
            ->first();

        $doneYesterday = (int) DB::table('jobs')
            ->where(function ($q) use ($empId): void {
                $q->where('assigned_to', $empId)->orWhere('created_by', $empId);
            })
            ->where('status', EmployeeDashboard::STATUS_COMPLETED)
            ->whereRaw('DATE(updated_at) = DATE_SUB(CURDATE(), INTERVAL 1 DAY)')
            ->count();

        $revToday = (float) DB::table('jobs')
            ->where(function ($q) use ($empId): void {
                $q->where('assigned_to', $empId)->orWhere('created_by', $empId);
            })
            ->whereIn('status', ['Completed', 'Delivered'])
            ->whereDate('updated_at', now()->toDateString())
            ->sum('total_amount');

        $revWeek = (float) DB::table('jobs')
            ->where(function ($q) use ($empId): void {
                $q->where('assigned_to', $empId)->orWhere('created_by', $empId);
            })
            ->whereIn('status', ['Completed', 'Delivered'])
            ->where('updated_at', '>=', now()->subDays(7))
            ->sum('total_amount');

        $jobsCreatedToday = (int) DB::table('jobs')
            ->where(function ($q) use ($empId): void {
                $q->where('assigned_to', $empId)->orWhere('created_by', $empId);
            })
            ->whereDate('created_at', now()->toDateString())
            ->count();

        $priorityTasks = DB::table('jobs as j')
            ->leftJoin('customers as c', 'c.id', '=', 'j.customer_id')
            ->where(function ($q) use ($empId): void {
                $q->where('j.assigned_to', $empId)->orWhere('j.created_by', $empId);
            })
            ->whereIn('j.status', [EmployeeDashboard::STATUS_PENDING, EmployeeDashboard::STATUS_IN_PROGRESS])
            ->orderByRaw("FIELD(j.priority, 'urgent', 'high', 'normal', 'low')")
            ->orderByRaw("j.status = 'In Progress' DESC")
            ->orderBy('j.created_at')
            ->limit(8)
            ->select(['j.id', 'j.job_number', 'j.status', 'j.priority', 'c.name as customer_name'])
            ->get();

        $jobsByArea = $this->loadJobsByArea($empId);

        $cpUpcomingEvents = ($hasCp && $canWedding)
            ? $this->loadCpUpcomingEvents()
            : collect();

        $notesToResolve = array_sum($noteAlerts);
        $totalActive = $agg['pending'] + $agg['in_progress'];
        $greetingPeriod = EmployeeDashboard::greetingSegment();
        $alertLabels = EmployeeDashboard::noteAlertLabels();
        $progressPct = $totalActive > 0
            ? min(100, (int) round(100 * $agg['done_today'] / $totalActive))
            : 0;

        return Inertia::render('Employee/Dashboard', $this->toInertiaProps(array_merge(
            $this->shellVars($adminNav, $dateRange, $hasGc, $hasCp, $canCctv, $canWedding, $canOtherPrinting, $canNormalInvoice, $canQuickBill, $hasMultipleCreate, $progressPct),
            [
                'myJobs' => $myJobs,
                'todayJobs' => $todayJobs,
                'nextJob' => $nj,
                'priorityTasks' => $priorityTasks,
                'jobsByArea' => $jobsByArea,
                'cpUpcomingEvents' => $cpUpcomingEvents,
                'noteAlerts' => $noteAlerts,
                'agg' => $agg,
                'doneYesterday' => $doneYesterday,
                'revToday' => $revToday,
                'revWeek' => $revWeek,
                'jobsCreatedToday' => $jobsCreatedToday,
                'notesToResolve' => $notesToResolve,
                'totalActive' => $totalActive,
                'greetingPeriod' => $greetingPeriod,
                'alertLabels' => $alertLabels,
                'totalMyJobs' => (int) $agg['total'],
                'doneDelta' => (int) $agg['done_today'] - $doneYesterday,
                'nextJobCallHref' => $nj !== null ? EmployeeDashboard::callHref($nj) : '',
                'aiConfig' => EmployeeDashboard::dashboardAiConfig($totalActive, $agg, $nj, $jobsByArea),
                'dashboardLayout' => $dashboardLayout,
            ]
        )));
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function toInertiaProps(array $payload): array
    {
        return json_decode(json_encode($payload, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);
    }

    /**
     * @return array<string, mixed>
     */
    private function shellVars(
        array $adminNav,
        string $dateRange,
        bool $hasGc,
        bool $hasCp,
        bool $canCctv,
        bool $canWedding,
        bool $canOtherPrinting,
        bool $canNormalInvoice,
        bool $canQuickBill,
        bool $hasMultipleCreate,
        int $progressPct,
    ): array {
        return [
            'shellNav' => $adminNav,
            'dateRange' => $dateRange,
            'hasGc' => $hasGc,
            'hasCp' => $hasCp,
            'canCctv' => $canCctv,
            'canWedding' => $canWedding,
            'canOtherPrinting' => $canOtherPrinting,
            'canNormalInvoice' => $canNormalInvoice,
            'canQuickBill' => $canQuickBill,
            'hasMultipleCreate' => $hasMultipleCreate,
            'progressPct' => $progressPct,
        ];
    }

    /**
     * @return Collection<int, object{area: string, count: int, job_numbers: list<string>}>
     */
    private function loadJobsByArea(int $empId): Collection
    {
        if (! Schema::hasTable('jobs') || ! Schema::hasTable('customers')) {
            return collect();
        }

        try {
            $rows = DB::table('jobs as j')
                ->leftJoin('customers as c', 'c.id', '=', 'j.customer_id')
                ->where(function ($q) use ($empId): void {
                    $q->where('j.assigned_to', $empId)->orWhere('j.created_by', $empId);
                })
                ->whereIn('j.status', [EmployeeDashboard::STATUS_PENDING, EmployeeDashboard::STATUS_IN_PROGRESS])
                ->groupByRaw("COALESCE(NULLIF(TRIM(c.area), ''), 'Unknown')")
                ->havingRaw('COUNT(*) >= 2')
                ->selectRaw("COALESCE(NULLIF(TRIM(c.area), ''), 'Unknown') AS area")
                ->selectRaw('COUNT(*) AS cnt')
                ->selectRaw('GROUP_CONCAT(j.job_number) AS job_nums')
                ->get();
        } catch (\Throwable) {
            return collect();
        }

        return $rows->map(function ($r) {
            $nums = array_filter(explode(',', (string) ($r->job_nums ?? '')));

            return (object) [
                'area' => (string) ($r->area ?: 'Unknown'),
                'count' => (int) $r->cnt,
                'job_numbers' => $nums,
            ];
        });
    }

    /**
     * @return Collection<int, object>
     */
    private function loadCpUpcomingEvents(): Collection
    {
        if (! Schema::hasTable('quotations') || ! Schema::hasTable('customers') || ! Schema::hasTable('divisions')) {
            return collect();
        }

        $cpDivId = (int) (DB::table('divisions')->where('short_code', 'CP')->value('id') ?? 2);

        try {
            return DB::table('quotations as q')
                ->leftJoin('customers as c', 'c.id', '=', 'q.customer_id')
                ->where('q.division_id', $cpDivId)
                ->where('q.event_date', '>=', now()->toDateString())
                ->whereNotNull('q.event_type')
                ->whereRaw("TRIM(q.event_type) != ''")
                ->whereNotNull('q.celebrant')
                ->whereRaw("TRIM(q.celebrant) != ''")
                ->whereIn('q.status', ['pending', 'approved'])
                ->orderBy('q.event_date')
                ->limit(5)
                ->select([
                    'q.id',
                    'q.estimate_no',
                    'q.event_type',
                    'q.celebrant',
                    'q.event_date',
                    'q.customer_id',
                    'c.name as customer_name',
                    'c.mobile',
                ])
                ->get();
        } catch (\Throwable) {
            return collect();
        }
    }

    /**
     * @return list<string|Expression>
     */
    private function jobListCustomerSelect(): array
    {
        $select = [
            'j.*',
            'c.name as customer_name',
            'c.mobile',
        ];
        if (Schema::hasColumn('customers', 'mobile2')) {
            $select[] = 'c.mobile2';
        } else {
            $select[] = DB::raw('NULL as mobile2');
        }
        if (Schema::hasColumn('customers', 'area')) {
            $select[] = 'c.area';
        } else {
            $select[] = DB::raw('NULL as area');
        }
        $select[] = 'd.short_code';

        return $select;
    }
}
