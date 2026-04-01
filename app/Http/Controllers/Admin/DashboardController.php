<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\CustomerDirectory;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admin dashboard: data-only payload. No user-facing copy, badges, or formatted dates — Vue owns all UI.
 */
class DashboardController extends Controller
{
    private const URL_STUB = 999_999_999;

    public function index(): Response
    {
        $user = auth()->user();
        $user?->loadMissing('uiPreference');
        $dashboardLayout = data_get($user?->uiPreference?->preferences, 'dashboard_layouts.admin.widgets', []);

        $cutoff = config('flow.data_cutoff_date');
        $today = now()->toDateString();
        $weekStart = now()->copy()->startOfWeek(Carbon::MONDAY)->format('Y-m-d');

        $totals = $this->loadTotals();
        $unapprovedToday = $this->countUnapprovedToday($today, $cutoff);
        $pendingResetCount = $this->countPendingPasswordResets();
        $upcomingFollowups = $this->loadUpcomingFollowups();
        $briefing = $this->loadBriefingMetrics($today, $cutoff, $weekStart);
        $divisionPulse = $this->loadDivisionPulse($cutoff);
        $divisionAlert = $this->divisionAlertData($cutoff);
        $attentionCount = $unapprovedToday + $pendingResetCount;
        $divisionCards = $this->loadDivisionCards();
        $recentByDivision = $this->loadRecentJobsByDivision();

        $urls = [
            'job_show' => str_replace((string) self::URL_STUB, '__ID__', route('employee.jobs.show', ['job' => self::URL_STUB])),
            'customer_show' => str_replace((string) self::URL_STUB, '__ID__', route('admin.customers.show', ['customer' => self::URL_STUB])),
        ];

        $payload = array_merge(
            $totals,
            compact(
                'cutoff',
                'today',
                'weekStart',
                'unapprovedToday',
                'pendingResetCount',
                'upcomingFollowups',
                'divisionPulse',
                'divisionAlert',
                'attentionCount',
                'divisionCards',
                'recentByDivision',
                'urls',
            ),
            $briefing
        );
        $payload['dashboardLayout'] = $dashboardLayout;

        return Inertia::render('Admin/Dashboard', json_decode(json_encode($payload, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR));
    }

    /**
     * @return array{total_jobs: int, total_customers: int, total_invoices: int, total_employees: int}
     */
    private function loadTotals(): array
    {
        return [
            'total_jobs' => $this->safeCount('jobs'),
            'total_customers' => $this->safeCount('customers'),
            'total_invoices' => $this->safeCount('invoices'),
            'total_employees' => $this->safeCount('employees'),
        ];
    }

    private function safeCount(string $table): int
    {
        if (! Schema::hasTable($table)) {
            return 0;
        }

        return (int) DB::table($table)->count();
    }

    private function countUnapprovedToday(string $today, string $cutoff): int
    {
        if (! Schema::hasTable('jobs') || ! Schema::hasColumn('jobs', 'admin_approved')) {
            return 0;
        }

        $jobDate = $this->jobBusinessDateForWhere();

        return (int) DB::table('jobs')
            ->whereRaw("{$jobDate} = ?", [$today])
            ->whereRaw("{$jobDate} >= ?", [$cutoff])
            ->whereRaw('COALESCE(admin_approved, 0) = 0')
            ->count();
    }

    private function countPendingPasswordResets(): int
    {
        if (! Schema::hasTable('password_reset_requests')) {
            return 0;
        }

        return (int) DB::table('password_reset_requests')
            ->where('status', 'pending')
            ->count();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function loadUpcomingFollowups(): array
    {
        if (! Schema::hasTable('job_followups')) {
            return [];
        }

        return DB::table('job_followups as jf')
            ->join('jobs as j', 'j.id', '=', 'jf.job_id')
            ->join('customers as c', 'c.id', '=', 'jf.customer_id')
            ->where('jf.status', 'pending')
            ->where('jf.due_date', '<=', now()->addDays(7)->toDateString())
            ->orderBy('jf.due_date')
            ->limit(10)
            ->select([
                'jf.*',
                'j.job_number',
                'c.name as customer_name',
            ])
            ->get()
            ->map(fn ($r) => json_decode(json_encode($r), true, 512, JSON_THROW_ON_ERROR))
            ->all();
    }

    /**
     * @return array{jobs_today: int, jobs_completed_week: int, customers_week: int, active_employees_today: int}
     */
    private function loadBriefingMetrics(string $today, string $cutoff, string $weekStart): array
    {
        $jobsToday = 0;
        $jobsCompletedWeek = 0;
        $customersWeek = 0;
        $activeEmployeesToday = 0;

        if (Schema::hasTable('jobs')) {
            $jobDate = $this->jobBusinessDateForWhere();
            $completedDate = $this->jobCompletedDateForWhere();

            $jobsToday = (int) DB::table('jobs')
                ->whereRaw("{$jobDate} = ?", [$today])
                ->whereRaw("{$jobDate} >= ?", [$cutoff])
                ->count();

            $jobsCompletedWeek = (int) DB::table('jobs')
                ->whereIn('status', ['Completed', 'Delivered'])
                ->whereRaw("{$completedDate} >= ?", [$weekStart])
                ->whereRaw("{$completedDate} >= ?", [$cutoff])
                ->count();

            $customersWeek = (int) DB::table('jobs')
                ->whereNotNull('customer_id')
                ->whereRaw("{$jobDate} >= ?", [$weekStart])
                ->whereRaw("{$jobDate} >= ?", [$cutoff])
                ->selectRaw('COUNT(DISTINCT customer_id) as c')
                ->value('c');
        }

        if (Schema::hasTable('employees') && Schema::hasColumn('employees', 'last_login')) {
            $activeEmployeesToday = (int) DB::table('employees')
                ->where('status', 'active')
                ->whereRaw('DATE(last_login) = ?', [$today])
                ->count();
        }

        return compact('jobsToday', 'jobsCompletedWeek', 'customersWeek', 'activeEmployeesToday');
    }

    /**
     * @return list<array{code: string, name: string, pending: int}>
     */
    private function loadDivisionPulse(string $cutoff): array
    {
        if (! Schema::hasTable('divisions') || ! Schema::hasTable('jobs')) {
            return [];
        }

        $jobDateJ = $this->jobBusinessDateForWhere('j');

        $rows = DB::table('divisions as d')
            ->leftJoin('jobs as j', function ($join) use ($cutoff, $jobDateJ) {
                $join->on('j.division_id', '=', 'd.id')
                    ->where('j.status', 'Pending')
                    ->whereRaw("{$jobDateJ} >= ?", [$cutoff]);
            })
            ->when(Schema::hasColumn('divisions', 'status'), fn ($q) => $q->where('d.status', 'active'))
            ->groupBy('d.id', 'd.short_code', 'd.name')
            ->orderBy('d.id')
            ->selectRaw('d.short_code, d.name, COUNT(j.id) as pending')
            ->get();

        $pulse = $rows->map(fn ($r) => [
            'code' => (string) $r->short_code,
            'name' => CustomerDirectory::displayLabelForShortCode((string) $r->short_code, (string) $r->name),
            'pending' => (int) $r->pending,
        ])->all();

        usort($pulse, fn (array $x, array $y) => CustomerDirectory::compareDivisionShortCodes($x['code'], $y['code']));

        return $pulse;
    }

    /**
     * Division with highest pending count (raw facts for UI).
     *
     * @return array{short_code: string, pending_count: int}|null
     */
    private function divisionAlertData(string $cutoff): ?array
    {
        if (! Schema::hasTable('divisions') || ! Schema::hasTable('jobs')) {
            return null;
        }

        $jobDateJ = $this->jobBusinessDateForWhere('j');

        $row = DB::table('jobs as j')
            ->join('divisions as d', 'j.division_id', '=', 'd.id')
            ->when(Schema::hasColumn('divisions', 'status'), fn ($q) => $q->where('d.status', 'active'))
            ->where('j.status', 'Pending')
            ->whereRaw("{$jobDateJ} >= ?", [$cutoff])
            ->groupBy('j.division_id', 'd.short_code', 'd.name')
            ->orderByRaw('COUNT(*) DESC')
            ->selectRaw('d.short_code, d.name, COUNT(*) as cnt')
            ->first();

        if ($row === null || (int) $row->cnt <= 0) {
            return null;
        }

        return [
            'short_code' => (string) $row->short_code,
            'pending_count' => (int) $row->cnt,
        ];
    }

    /**
     * @return list<array{id: int, short_code: string, name: string, description: ?string, job_count: int, pending_count: int, code_key: string}>
     */
    private function loadDivisionCards(): array
    {
        if (! Schema::hasTable('divisions')) {
            return [];
        }

        $divisions = DB::table('divisions')
            ->when(Schema::hasColumn('divisions', 'status'), fn ($q) => $q->where('status', 'active'))
            ->orderBy('id')
            ->get();

        $out = [];
        foreach ($divisions as $div) {
            $id = (int) $div->id;
            $jobCount = Schema::hasTable('jobs')
                ? (int) DB::table('jobs')->where('division_id', $id)->count()
                : 0;
            $pendingCount = Schema::hasTable('jobs')
                ? (int) DB::table('jobs')->where('division_id', $id)->where('status', 'Pending')->count()
                : 0;
            $codeKey = strtolower((string) $div->short_code);
            $out[] = [
                'id' => $id,
                'short_code' => (string) $div->short_code,
                'name' => CustomerDirectory::displayLabelForShortCode((string) $div->short_code, (string) $div->name),
                'description' => $div->description ?? null,
                'job_count' => $jobCount,
                'pending_count' => $pendingCount,
                'code_key' => $codeKey,
            ];
        }

        return CustomerDirectory::sortRowsByDivisionShortCode($out);
    }

    /**
     * @return array<string, array{name: string, jobs: list<array<string, mixed>>}>
     */
    private function loadRecentJobsByDivision(): array
    {
        if (! Schema::hasTable('divisions') || ! Schema::hasTable('jobs')) {
            return [];
        }

        $divisions = DB::table('divisions')
            ->when(Schema::hasColumn('divisions', 'status'), fn ($q) => $q->where('status', 'active'))
            ->orderBy('id')
            ->select('id', 'short_code', 'name')
            ->get()
            ->sort(fn ($a, $b) => CustomerDirectory::compareDivisionShortCodes(
                (string) $a->short_code,
                (string) $b->short_code
            ))
            ->values();

        $recentByDivision = [];
        foreach ($divisions as $div) {
            $code = strtolower((string) $div->short_code);
            $orderDate = $this->jobBusinessDatetimeOrderExpr('j');

            $jobs = DB::table('jobs as j')
                ->leftJoin('customers as c', 'j.customer_id', '=', 'c.id')
                ->leftJoin('divisions as d', 'j.division_id', '=', 'd.id')
                ->where('j.division_id', $div->id)
                ->orderByRaw("{$orderDate} DESC")
                ->orderByDesc('j.id')
                ->limit(5)
                ->select([
                    'j.*',
                    'c.name as customer_name',
                    'd.short_code',
                    'd.name as division_name',
                ])
                ->get();

            $recentByDivision[$code] = [
                'name' => CustomerDirectory::displayLabelForShortCode((string) $div->short_code, (string) $div->name),
                'jobs' => $jobs
                    ->map(fn ($j) => json_decode(json_encode($j), true, 512, JSON_THROW_ON_ERROR))
                    ->all(),
            ];
        }

        return $recentByDivision;
    }

    /**
     * DATE(...) for job "business day" filters — uses start_time only when the column exists.
     */
    private function jobBusinessDateForWhere(string $alias = ''): string
    {
        $prefix = $alias === '' ? '' : $alias.'.';

        if (Schema::hasColumn('jobs', 'start_time')) {
            return 'DATE(COALESCE('.$prefix.'start_time, '.$prefix.'created_at))';
        }

        return 'DATE('.$prefix.'created_at)';
    }

    /**
     * DATE(...) for completed-job week filters — uses start_time only when present; falls back if updated_at is missing.
     */
    private function jobCompletedDateForWhere(string $alias = ''): string
    {
        $prefix = $alias === '' ? '' : $alias.'.';

        if (! Schema::hasColumn('jobs', 'updated_at')) {
            return 'DATE('.$prefix.'created_at)';
        }

        if (Schema::hasColumn('jobs', 'start_time')) {
            return 'DATE(COALESCE('.$prefix.'start_time, '.$prefix.'updated_at))';
        }

        return 'DATE('.$prefix.'updated_at)';
    }

    private function jobBusinessDatetimeOrderExpr(string $alias): string
    {
        $prefix = $alias.'.';

        if (Schema::hasColumn('jobs', 'start_time')) {
            return 'COALESCE('.$prefix.'start_time, '.$prefix.'created_at)';
        }

        return $prefix.'created_at';
    }
}
