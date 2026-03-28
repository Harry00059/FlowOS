<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\AdminSidebarNav;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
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
        $divisionAlert = $this->divisionAlertMessage($cutoff);
        $attentionCount = $unapprovedToday + $pendingResetCount;
        $pulseMessage = $attentionCount === 0
            ? 'All clear'
            : $attentionCount.' item'.($attentionCount !== 1 ? 's' : '').' need your attention';
        $pulseStatus = $attentionCount === 0 ? 'clear' : 'attention';
        $divisionCards = $this->loadDivisionCards();
        $recentByDivision = $this->loadRecentJobsByDivision();
        $greetingPeriod = $this->greetingPeriod();
        $adminNav = AdminSidebarNav::items('dashboard');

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
                'pulseMessage',
                'pulseStatus',
                'divisionCards',
                'recentByDivision',
                'greetingPeriod',
                'adminNav',
            ),
            $briefing
        );
        $payload['shellNav'] = $payload['adminNav'];
        unset($payload['adminNav']);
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
        if (! Schema::hasTable('jobs')) {
            return 0;
        }

        return (int) DB::table('jobs')
            ->whereRaw('DATE(COALESCE(start_time, created_at)) = ?', [$today])
            ->whereRaw('DATE(COALESCE(start_time, created_at)) >= ?', [$cutoff])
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
            ->map(fn ($r) => (array) $r)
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
            $jobsToday = (int) DB::table('jobs')
                ->whereRaw('DATE(COALESCE(start_time, created_at)) = ?', [$today])
                ->whereRaw('DATE(COALESCE(start_time, created_at)) >= ?', [$cutoff])
                ->count();

            $jobsCompletedWeek = (int) DB::table('jobs')
                ->whereIn('status', ['Completed', 'Delivered'])
                ->whereRaw('DATE(COALESCE(start_time, updated_at)) >= ?', [$weekStart])
                ->whereRaw('DATE(COALESCE(start_time, updated_at)) >= ?', [$cutoff])
                ->count();

            $customersWeek = (int) DB::table('jobs')
                ->whereNotNull('customer_id')
                ->whereRaw('DATE(COALESCE(start_time, created_at)) >= ?', [$weekStart])
                ->whereRaw('DATE(COALESCE(start_time, created_at)) >= ?', [$cutoff])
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

        $rows = DB::table('divisions as d')
            ->leftJoin('jobs as j', function ($join) use ($cutoff) {
                $join->on('j.division_id', '=', 'd.id')
                    ->where('j.status', 'Pending')
                    ->whereRaw('DATE(COALESCE(j.start_time, j.created_at)) >= ?', [$cutoff]);
            })
            ->where('d.status', 'active')
            ->groupBy('d.id', 'd.short_code', 'd.name')
            ->orderBy('d.id')
            ->selectRaw('d.short_code, d.name, COUNT(j.id) as pending')
            ->get();

        return $rows->map(fn ($r) => [
            'code' => (string) $r->short_code,
            'name' => (string) $r->name,
            'pending' => (int) $r->pending,
        ])->all();
    }

    private function divisionAlertMessage(string $cutoff): ?string
    {
        if (! Schema::hasTable('divisions') || ! Schema::hasTable('jobs')) {
            return null;
        }

        $row = DB::table('jobs as j')
            ->join('divisions as d', 'j.division_id', '=', 'd.id')
            ->where('j.status', 'Pending')
            ->whereRaw('DATE(COALESCE(j.start_time, j.created_at)) >= ?', [$cutoff])
            ->groupBy('j.division_id', 'd.short_code', 'd.name')
            ->orderByRaw('COUNT(*) DESC')
            ->selectRaw('d.short_code, d.name, COUNT(*) as cnt')
            ->first();

        if ($row === null || (int) $row->cnt <= 0) {
            return null;
        }

        return $row->short_code.' ('.$row->cnt.' pending)';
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
            ->where('status', 'active')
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
                'name' => (string) $div->name,
                'description' => $div->description ?? null,
                'job_count' => $jobCount,
                'pending_count' => $pendingCount,
                'code_key' => $codeKey,
                'badge_class' => in_array($codeKey, ['gc', 'cp', 'dc', 'au'], true) ? $codeKey : 'default',
            ];
        }

        return $out;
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
            ->where('status', 'active')
            ->orderBy('id')
            ->select('id', 'short_code', 'name')
            ->get();

        $recentByDivision = [];
        foreach ($divisions as $div) {
            $code = strtolower((string) $div->short_code);
            $jobs = DB::table('jobs as j')
                ->leftJoin('customers as c', 'j.customer_id', '=', 'c.id')
                ->leftJoin('divisions as d', 'j.division_id', '=', 'd.id')
                ->where('j.division_id', $div->id)
                ->orderByRaw('COALESCE(j.start_time, j.created_at) DESC')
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
                'name' => (string) $div->name,
                'jobs' => $jobs->map(fn ($j) => $this->formatRecentJobRow((array) $j))->all(),
                'accent' => $this->panelAccent($code),
            ];
        }

        return $recentByDivision;
    }

    /**
     * @return array{border: string, bg: string, head: string}
     */
    private function panelAccent(string $code): array
    {
        $map = [
            'gc' => ['border' => 'var(--accent)', 'bg' => 'rgba(99,173,242,.06)', 'head' => 'var(--accent)'],
            'cp' => ['border' => '#A78BFA', 'bg' => 'rgba(124,58,237,.06)', 'head' => '#A78BFA'],
            'dc' => ['border' => '#34D399', 'bg' => 'rgba(5,150,105,.06)', 'head' => '#34D399'],
            'au' => ['border' => '#FBBF24', 'bg' => 'rgba(217,119,6,.06)', 'head' => '#FBBF24'],
        ];

        return $map[$code] ?? $map['gc'];
    }

    /**
     * @param  array<string, mixed>  $job
     * @return array<string, mixed>
     */
    private function formatRecentJobRow(array $job): array
    {
        $statusKey = strtolower((string) ($job['status'] ?? ''));
        $statusClass = match (true) {
            $statusKey === 'pending' => 'badge-pending',
            $statusKey === 'in progress' => 'badge-progress',
            $statusKey === 'on hold' => 'badge-onhold',
            $statusKey === 'completed', $statusKey === 'delivered' => 'badge-done',
            default => 'badge-default',
        };
        $jobDateSrc = ! empty($job['start_time']) ? $job['start_time'] : ($job['created_at'] ?? null);
        $dateLabel = $jobDateSrc ? Carbon::parse($jobDateSrc)->format('d M') : '—';

        return array_merge($job, [
            '_status_class' => $statusClass,
            '_date_label' => $dateLabel,
        ]);
    }

    private function greetingPeriod(): string
    {
        $h = (int) now()->format('H');

        if ($h < 12) {
            return 'morning';
        }
        if ($h < 17) {
            return 'afternoon';
        }

        return 'evening';
    }
}
