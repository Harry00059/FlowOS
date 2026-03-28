<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\AdminSidebarNav;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Admin reports: queries, aggregates, and view payload (presentation via ReportPresentationService).
 */
final class ReportService
{
    private const ALLOWED_PERIODS = ['today', 'week', 'month', 'custom'];

    /** @var array<string, string> */
    private const DIV_COLORS = [
        'GC' => '#0891B2',
        'CP' => '#7C3AED',
        'DC' => '#059669',
        'AU' => '#D97706',
    ];

    /** @var array<string, string> */
    private const PAY_COLORS = [
        'cash' => '#10B981',
        'gpay' => '#FFEE32',
        'gpay_sir' => '#FFD100',
        'credit' => '#F59E0B',
        'mixed' => '#9ca3af',
        'neft' => '#0EA5E9',
        'n_a' => '#6B7280',
    ];

    /** @var array<string, string> */
    private const PM_LABELS = [
        'cash' => 'Cash',
        'gpay' => 'GPay',
        'gpay_sir' => 'GPay Sir',
        'credit' => 'Credit',
        'mixed' => 'Mixed',
        'neft' => 'NEFT',
        'n_a' => 'N/A',
    ];

    /**
     * @return array<string, mixed>
     */
    public function buildIndexViewData(Request $request): array
    {
        $adminNav = AdminSidebarNav::items('reports');

        $filterPeriod = $this->whitelistPeriod($request->query('period', 'month'));
        $filterDiv = max(0, (int) $request->query('div', $request->query('idiv', 0)));

        [$dateFrom, $dateTo] = $this->resolveDateRange($request, $filterPeriod);

        $divMap = $this->divisionIdToCode();

        if (! Schema::hasTable('jobs')) {
            return $this->emptyPayload($adminNav, $filterPeriod, $filterDiv, $dateFrom, $dateTo, $divMap);
        }

        $ms = $this->loadMainStats($dateFrom, $dateTo, $filterDiv);
        $is = Schema::hasTable('invoices')
            ? $this->loadInvoiceStats($dateFrom, $dateTo, $filterDiv)
            : $this->emptyInvoiceStats();

        $divs = Schema::hasTable('divisions')
            ? $this->loadDivisionBreakdown($dateFrom, $dateTo, $filterDiv)
            : [];

        $topCustomers = $this->loadTopCustomers($dateFrom, $dateTo, $filterDiv);

        $trend = Schema::hasTable('payments') && Schema::hasTable('invoices')
            ? $this->loadTrendFromPayments($filterDiv)
            : [];

        if ($trend === [] && Schema::hasTable('invoices')) {
            $trend = $this->loadTrendFromInvoices($filterDiv);
        }

        if ($trend === []) {
            $trend = $this->loadTrendFromJobs($filterDiv);
        }

        $jobTypes = $this->loadJobTypes($dateFrom, $dateTo, $filterDiv);

        $payModes = Schema::hasTable('payments')
            ? $this->loadPaymentModes($dateFrom, $dateTo)
            : [];

        $dailySummary = null;
        $dailyEmployees = [];
        if ($filterPeriod === 'today') {
            $dailySummary = $this->loadDailySummary($dateFrom, $filterDiv);
            $dailyEmployees = Schema::hasTable('employees')
                ? $this->loadDailyEmployees($dateFrom, $filterDiv)
                : [];
        }

        $ratingsBlock = $this->loadRatingsBlock($dateFrom, $dateTo, $filterDiv);

        $reportPresent = ReportPresentationService::buildViewExtras(
            $filterPeriod,
            $filterDiv,
            $dateFrom,
            $dateTo,
            $divMap,
            $divs,
            $payModes,
            $jobTypes,
            $trend,
            self::DIV_COLORS,
            self::PAY_COLORS,
            self::PM_LABELS,
            $ms,
        );

        return array_merge([
            'adminNav' => $adminNav,
            'filterPeriod' => $filterPeriod,
            'filterDiv' => $filterDiv,
            'dateFrom' => $dateFrom,
            'dateTo' => $dateTo,
            'divMap' => $divMap,
            'divColors' => self::DIV_COLORS,
            'payColors' => self::PAY_COLORS,
            'pmLabels' => self::PM_LABELS,
            'ms' => $ms,
            'is' => $is,
            'topCustomers' => $topCustomers,
            'dailySummary' => $dailySummary,
            'dailyEmployees' => $dailyEmployees,
            'ratingsBlock' => $ratingsBlock,
        ], $reportPresent);
    }

    /**
     * @return array<string, mixed>
     */
    private function emptyPayload(
        array $adminNav,
        string $filterPeriod,
        int $filterDiv,
        string $dateFrom,
        string $dateTo,
        array $divMap,
    ): array {
        $emptyMs = (object) [
            'total_jobs' => 0,
            'completed' => 0,
            'in_progress' => 0,
            'pending' => 0,
            'total_revenue' => 0,
            'total_cost' => 0,
            'total_margin' => 0,
        ];

        return array_merge([
            'adminNav' => $adminNav,
            'filterPeriod' => $filterPeriod,
            'filterDiv' => $filterDiv,
            'dateFrom' => $dateFrom,
            'dateTo' => $dateTo,
            'divMap' => $divMap,
            'divColors' => self::DIV_COLORS,
            'payColors' => self::PAY_COLORS,
            'pmLabels' => self::PM_LABELS,
            'ms' => $emptyMs,
            'is' => $this->emptyInvoiceStats(),
            'topCustomers' => [],
            'dailySummary' => null,
            'dailyEmployees' => [],
            'ratingsBlock' => ['avg' => null, 'count' => 0, 'rows' => []],
        ], ReportPresentationService::buildViewExtras(
            $filterPeriod,
            $filterDiv,
            $dateFrom,
            $dateTo,
            $divMap,
            [],
            [],
            [],
            [],
            self::DIV_COLORS,
            self::PAY_COLORS,
            self::PM_LABELS,
            $emptyMs,
        ));
    }

    private function emptyInvoiceStats(): object
    {
        return (object) [
            'total_invoices' => 0,
            'total_billed' => 0,
            'total_collected' => 0,
            'total_outstanding' => 0,
            'fully_paid' => 0,
            'pending_payment' => 0,
        ];
    }

    private function whitelistPeriod(mixed $period): string
    {
        $p = is_string($period) ? strtolower(trim($period)) : '';

        return in_array($p, self::ALLOWED_PERIODS, true) ? $p : 'month';
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function resolveDateRange(Request $request, string $filterPeriod): array
    {
        $dateFrom = (string) $request->query('from', now()->startOfMonth()->format('Y-m-d'));
        $dateTo = (string) $request->query('to', now()->endOfMonth()->format('Y-m-d'));

        if ($filterPeriod === 'today') {
            $dateFrom = $dateTo = now()->format('Y-m-d');
        } elseif ($filterPeriod === 'week') {
            $dateFrom = now()->copy()->startOfWeek(Carbon::MONDAY)->format('Y-m-d');
            $dateTo = now()->format('Y-m-d');
        } elseif ($filterPeriod === 'month') {
            $dateFrom = now()->startOfMonth()->format('Y-m-d');
            $dateTo = now()->endOfMonth()->format('Y-m-d');
        } elseif ($filterPeriod === 'custom') {
            $dateFrom = (string) $request->query('from', now()->startOfMonth()->format('Y-m-d'));
            $dateTo = (string) $request->query('to', now()->endOfMonth()->format('Y-m-d'));
        }

        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
            $dateFrom = now()->startOfMonth()->format('Y-m-d');
        }
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
            $dateTo = now()->endOfMonth()->format('Y-m-d');
        }

        return [$dateFrom, $dateTo];
    }

    /**
     * @return array<int, string>
     */
    private function divisionIdToCode(): array
    {
        if (! Schema::hasTable('divisions')) {
            return [];
        }

        $out = [];
        foreach (DB::table('divisions')->select('id', 'short_code')->orderBy('id')->get() as $d) {
            $out[(int) $d->id] = (string) $d->short_code;
        }

        return $out;
    }

    private function loadMainStats(string $dateFrom, string $dateTo, int $filterDiv): object
    {
        $q = DB::table('jobs')
            ->whereRaw('DATE(COALESCE(start_time, created_at)) BETWEEN ? AND ?', [$dateFrom, $dateTo]);

        if ($filterDiv > 0) {
            $q->where('division_id', $filterDiv);
        }

        $row = $q->selectRaw("
            COUNT(*) AS total_jobs,
            SUM(status IN ('Completed','Delivered')) AS completed,
            SUM(status = 'In Progress') AS in_progress,
            SUM(status = 'Pending') AS pending,
            SUM(total_amount) AS total_revenue,
            SUM(COALESCE(purchase_cost, 0)) AS total_cost,
            SUM(total_amount - COALESCE(purchase_cost, 0)) AS total_margin
        ")->first();

        return $row ?? (object) [];
    }

    private function loadInvoiceStats(string $dateFrom, string $dateTo, int $filterDiv): object
    {
        $q = DB::table('invoices as i')
            ->whereRaw('DATE(i.created_at) BETWEEN ? AND ?', [$dateFrom, $dateTo]);

        if ($filterDiv > 0) {
            $q->where('i.division_id', $filterDiv);
        }

        $row = $q->selectRaw("
            COUNT(*) AS total_invoices,
            SUM(i.final_total) AS total_billed,
            SUM(i.amount_paid) AS total_collected,
            SUM(i.balance) AS total_outstanding,
            SUM(i.payment_status = 'paid') AS fully_paid,
            SUM(i.payment_status = 'pending') AS pending_payment
        ")->first();

        return $row ?? $this->emptyInvoiceStats();
    }

    /**
     * @return list<object>
     */
    private function loadDivisionBreakdown(string $dateFrom, string $dateTo, int $filterDiv): array
    {
        $joinDivisionClause = '';
        $bindings = [$dateFrom, $dateTo];
        if ($filterDiv > 0) {
            $joinDivisionClause = 'AND j.division_id = ?';
            $bindings[] = $filterDiv;
        }

        $sql = "
            SELECT d.short_code, d.name AS div_name,
                   COUNT(j.id) AS jobs,
                   SUM(j.total_amount) AS revenue,
                   SUM(j.total_amount - COALESCE(j.purchase_cost, 0)) AS margin
            FROM divisions d
            LEFT JOIN jobs j ON j.division_id = d.id
                AND DATE(COALESCE(j.start_time, j.created_at)) BETWEEN ? AND ?
                {$joinDivisionClause}
            GROUP BY d.id, d.short_code, d.name
            ORDER BY revenue DESC
        ";

        return array_map(static fn ($r) => (object) (array) $r, DB::select($sql, $bindings));
    }

    /**
     * @return list<object>
     */
    private function loadTopCustomers(string $dateFrom, string $dateTo, int $filterDiv): array
    {
        $q = DB::table('jobs as j')
            ->leftJoin('customers as c', 'c.id', '=', 'j.customer_id')
            ->whereRaw('DATE(COALESCE(j.start_time, j.created_at)) BETWEEN ? AND ?', [$dateFrom, $dateTo])
            ->where('j.total_amount', '>', 0);

        if ($filterDiv > 0) {
            $q->where('j.division_id', $filterDiv);
        }

        return $q->groupBy('j.customer_id', 'c.name')
            ->orderByDesc(DB::raw('SUM(j.total_amount)'))
            ->limit(10)
            ->get(['c.name', DB::raw('COUNT(j.id) AS jobs'), DB::raw('SUM(j.total_amount) AS revenue')])
            ->all();
    }

    /**
     * @return list<object>
     */
    private function loadTrendFromPayments(int $filterDiv): array
    {
        $divClause = '';
        $bindings = [];
        if ($filterDiv > 0) {
            $divClause = 'AND i.division_id = ?';
            $bindings[] = $filterDiv;
        }

        $sql = "
            SELECT
                DATE_FORMAT(p.created_at, '%Y-%m') AS month,
                DATE_FORMAT(MIN(p.created_at), '%b %Y') AS label,
                COUNT(DISTINCT CASE WHEN j.status <> 'Cancelled' THEN j.id END) AS jobs,
                COUNT(DISTINCT CASE WHEN j.status = 'Cancelled' THEN j.id END) AS cancelled,
                COALESCE(SUM(p.amount), 0) AS revenue,
                COALESCE(SUM(
                    CASE
                        WHEN COALESCE(i.final_total, 0) > 0 THEN COALESCE(j.purchase_cost, 0) * (p.amount / i.final_total)
                        ELSE 0
                    END
                ), 0) AS cost,
                COALESCE(SUM(p.amount), 0) - COALESCE(SUM(
                    CASE
                        WHEN COALESCE(i.final_total, 0) > 0 THEN COALESCE(j.purchase_cost, 0) * (p.amount / i.final_total)
                        ELSE 0
                    END
                ), 0) AS margin,
                CASE
                    WHEN COALESCE(SUM(p.amount), 0) > 0 THEN
                        ROUND(
                            100 * (
                                COALESCE(SUM(p.amount), 0) - COALESCE(SUM(
                                    CASE
                                        WHEN COALESCE(i.final_total, 0) > 0 THEN COALESCE(j.purchase_cost, 0) * (p.amount / i.final_total)
                                        ELSE 0
                                    END
                                ), 0)
                            ) / SUM(p.amount),
                            1
                        )
                    ELSE NULL
                END AS margin_pct
            FROM payments p
            INNER JOIN invoices i ON i.id = p.invoice_id
            LEFT JOIN jobs j ON j.id = i.job_id
            WHERE DATE(p.created_at) >= DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL 5 MONTH), '%Y-%m-01')
              AND DATE(p.created_at) <= CURDATE()
              {$divClause}
            GROUP BY DATE_FORMAT(p.created_at, '%Y-%m')
            ORDER BY month DESC
        ";

        $rows = DB::select($sql, $bindings);

        return array_map(static fn ($r) => (object) (array) $r, $rows);
    }

    /**
     * @return list<object>
     */
    private function loadTrendFromInvoices(int $filterDiv): array
    {
        $divClause = '';
        $bindings = [];
        if ($filterDiv > 0) {
            $divClause = 'AND i.division_id = ?';
            $bindings[] = $filterDiv;
        }

        $sql = "
            SELECT
                DATE_FORMAT(i.created_at, '%Y-%m') AS month,
                DATE_FORMAT(MIN(i.created_at), '%b %Y') AS label,
                SUM(CASE WHEN COALESCE(j.status, '') <> 'Cancelled' THEN 1 ELSE 0 END) AS jobs,
                SUM(CASE WHEN COALESCE(j.status, '') = 'Cancelled' THEN 1 ELSE 0 END) AS cancelled,
                COALESCE(SUM(
                    CASE
                        WHEN COALESCE(j.status, '') = 'Cancelled' AND COALESCE(i.amount_paid, 0) <= 0 THEN 0
                        ELSE COALESCE(i.final_total, 0)
                    END
                ), 0) AS revenue,
                COALESCE(SUM(
                    CASE
                        WHEN COALESCE(j.status, '') = 'Cancelled' AND COALESCE(i.amount_paid, 0) <= 0 THEN 0
                        ELSE COALESCE(i.vendor_total, 0)
                    END
                ), 0) AS cost,
                COALESCE(SUM(
                    CASE
                        WHEN COALESCE(j.status, '') = 'Cancelled' AND COALESCE(i.amount_paid, 0) <= 0 THEN 0
                        ELSE COALESCE(i.final_total, 0) - COALESCE(i.vendor_total, 0)
                    END
                ), 0) AS margin,
                CASE
                    WHEN COALESCE(SUM(
                        CASE
                            WHEN COALESCE(j.status, '') = 'Cancelled' AND COALESCE(i.amount_paid, 0) <= 0 THEN 0
                            ELSE COALESCE(i.final_total, 0)
                        END
                    ), 0) > 0 THEN ROUND(
                        100 * COALESCE(SUM(
                            CASE
                                WHEN COALESCE(j.status, '') = 'Cancelled' AND COALESCE(i.amount_paid, 0) <= 0 THEN 0
                                ELSE COALESCE(i.final_total, 0) - COALESCE(i.vendor_total, 0)
                            END
                        ), 0) / SUM(
                            CASE
                                WHEN COALESCE(j.status, '') = 'Cancelled' AND COALESCE(i.amount_paid, 0) <= 0 THEN 0
                                ELSE COALESCE(i.final_total, 0)
                            END
                        ),
                        1
                    )
                    ELSE NULL
                END AS margin_pct
            FROM invoices i
            LEFT JOIN jobs j ON j.id = i.job_id
            WHERE DATE(i.created_at) >= DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL 5 MONTH), '%Y-%m-01')
              AND DATE(i.created_at) <= CURDATE()
              {$divClause}
            GROUP BY DATE_FORMAT(i.created_at, '%Y-%m')
            ORDER BY month DESC
        ";

        $rows = DB::select($sql, $bindings);

        return array_map(static fn ($r) => (object) (array) $r, $rows);
    }

    /**
     * @return list<object>
     */
    private function loadTrendFromJobs(int $filterDiv): array
    {
        $marginExpr = Schema::hasColumn('jobs', 'margin')
            ? 'COALESCE(SUM(CASE WHEN j.status <> \'Cancelled\' THEN COALESCE(j.margin, 0) ELSE 0 END), 0)'
            : 'COALESCE(SUM(CASE WHEN j.status <> \'Cancelled\' THEN j.total_amount - COALESCE(j.purchase_cost, 0) ELSE 0 END), 0)';

        $divClause = '';
        $bindings = [];
        if ($filterDiv > 0) {
            $divClause = 'AND j.division_id = ?';
            $bindings[] = $filterDiv;
        }

        $sql = "
            SELECT
                t.month,
                t.label,
                t.jobs,
                t.cancelled,
                t.revenue,
                t.cost,
                t.margin,
                CASE
                    WHEN t.revenue > 0 THEN ROUND(100 * t.margin / t.revenue, 1)
                    ELSE NULL
                END AS margin_pct
            FROM (
                SELECT
                    DATE_FORMAT(COALESCE(j.start_time, j.created_at), '%Y-%m') AS month,
                    DATE_FORMAT(MIN(COALESCE(j.start_time, j.created_at)), '%b %Y') AS label,
                    SUM(CASE WHEN j.status <> 'Cancelled' THEN 1 ELSE 0 END) AS jobs,
                    SUM(CASE WHEN j.status = 'Cancelled' THEN 1 ELSE 0 END) AS cancelled,
                    COALESCE(SUM(CASE WHEN j.status <> 'Cancelled' THEN j.total_amount ELSE 0 END), 0) AS revenue,
                    COALESCE(SUM(CASE WHEN j.status <> 'Cancelled' THEN COALESCE(j.purchase_cost, 0) ELSE 0 END), 0) AS cost,
                    {$marginExpr} AS margin
                FROM jobs j
                WHERE COALESCE(j.start_time, j.created_at) IS NOT NULL
                  {$divClause}
                GROUP BY DATE_FORMAT(COALESCE(j.start_time, j.created_at), '%Y-%m')
                ORDER BY month DESC
                LIMIT 6
            ) t
            ORDER BY t.month DESC
        ";

        $rows = DB::select($sql, $bindings);

        return array_map(static fn ($r) => (object) (array) $r, $rows);
    }

    /**
     * @return list<object>
     */
    private function loadJobTypes(string $dateFrom, string $dateTo, int $filterDiv): array
    {
        $q = DB::table('jobs')
            ->whereRaw('DATE(COALESCE(start_time, created_at)) BETWEEN ? AND ?', [$dateFrom, $dateTo]);

        if ($filterDiv > 0) {
            $q->where('division_id', $filterDiv);
        }

        return $q->groupBy('service_type')
            ->orderByDesc(DB::raw('SUM(total_amount)'))
            ->limit(8)
            ->get(['service_type', DB::raw('COUNT(*) AS cnt'), DB::raw('SUM(total_amount) AS revenue')])
            ->all();
    }

    /**
     * @return list<object>
     */
    private function loadPaymentModes(string $dateFrom, string $dateTo): array
    {
        return DB::table('payments')
            ->whereRaw('DATE(created_at) BETWEEN ? AND ?', [$dateFrom, $dateTo])
            ->groupBy('payment_mode')
            ->orderByDesc(DB::raw('SUM(amount)'))
            ->get(['payment_mode', DB::raw('COUNT(*) AS cnt'), DB::raw('SUM(amount) AS total')])
            ->all();
    }

    private function loadDailySummary(string $dateDay, int $filterDiv): ?object
    {
        $hasPayments = Schema::hasTable('payments');
        $divFilter = $filterDiv > 0 ? 'AND division_id = ?' : '';

        if ($hasPayments && $filterDiv > 0) {
            $sql = "
                SELECT
                    (SELECT COUNT(*) FROM jobs WHERE DATE(COALESCE(start_time, created_at)) = ? {$divFilter}) AS jobs_created,
                    (SELECT COUNT(*) FROM jobs WHERE status IN ('Completed','Delivered') AND DATE(COALESCE(start_time, updated_at)) = ? {$divFilter}) AS jobs_completed,
                    (SELECT COALESCE(SUM(total_amount),0) FROM jobs WHERE DATE(COALESCE(start_time, created_at)) = ? {$divFilter}) AS revenue,
                    (SELECT COALESCE(SUM(amount),0) FROM payments WHERE DATE(created_at) = ?) AS payments
            ";
            $bindings = [
                $dateDay, $filterDiv,
                $dateDay, $filterDiv,
                $dateDay, $filterDiv,
                $dateDay,
            ];
        } elseif ($hasPayments) {
            $sql = "
                SELECT
                    (SELECT COUNT(*) FROM jobs WHERE DATE(COALESCE(start_time, created_at)) = ?) AS jobs_created,
                    (SELECT COUNT(*) FROM jobs WHERE status IN ('Completed','Delivered') AND DATE(COALESCE(start_time, updated_at)) = ?) AS jobs_completed,
                    (SELECT COALESCE(SUM(total_amount),0) FROM jobs WHERE DATE(COALESCE(start_time, created_at)) = ?) AS revenue,
                    (SELECT COALESCE(SUM(amount),0) FROM payments WHERE DATE(created_at) = ?) AS payments
            ";
            $bindings = [$dateDay, $dateDay, $dateDay, $dateDay];
        } elseif ($filterDiv > 0) {
            $sql = "
                SELECT
                    (SELECT COUNT(*) FROM jobs WHERE DATE(COALESCE(start_time, created_at)) = ? {$divFilter}) AS jobs_created,
                    (SELECT COUNT(*) FROM jobs WHERE status IN ('Completed','Delivered') AND DATE(COALESCE(start_time, updated_at)) = ? {$divFilter}) AS jobs_completed,
                    (SELECT COALESCE(SUM(total_amount),0) FROM jobs WHERE DATE(COALESCE(start_time, created_at)) = ? {$divFilter}) AS revenue,
                    0 AS payments
            ";
            $bindings = [
                $dateDay, $filterDiv,
                $dateDay, $filterDiv,
                $dateDay, $filterDiv,
            ];
        } else {
            $sql = "
                SELECT
                    (SELECT COUNT(*) FROM jobs WHERE DATE(COALESCE(start_time, created_at)) = ?) AS jobs_created,
                    (SELECT COUNT(*) FROM jobs WHERE status IN ('Completed','Delivered') AND DATE(COALESCE(start_time, updated_at)) = ?) AS jobs_completed,
                    (SELECT COALESCE(SUM(total_amount),0) FROM jobs WHERE DATE(COALESCE(start_time, created_at)) = ?) AS revenue,
                    0 AS payments
            ";
            $bindings = [$dateDay, $dateDay, $dateDay];
        }

        $row = DB::selectOne($sql, $bindings);

        return $row ? (object) (array) $row : null;
    }

    /**
     * @return list<object>
     */
    private function loadDailyEmployees(string $dateDay, int $filterDiv): array
    {
        $joinFilter = $filterDiv > 0 ? 'AND j.division_id = ?' : '';

        $sql = "
            SELECT e.name AS emp_name,
                   SUM(CASE WHEN DATE(COALESCE(j.start_time, j.created_at)) = ? THEN 1 ELSE 0 END) AS jobs_created,
                   SUM(CASE WHEN j.status IN ('Completed','Delivered') AND DATE(COALESCE(j.start_time, j.updated_at)) = ? THEN 1 ELSE 0 END) AS jobs_completed,
                   COALESCE(SUM(CASE WHEN DATE(COALESCE(j.start_time, j.created_at)) = ? THEN j.total_amount ELSE 0 END), 0) AS revenue
            FROM employees e
            LEFT JOIN jobs j ON j.assigned_to = e.id
                AND (DATE(COALESCE(j.start_time, j.created_at)) = ? OR (j.status IN ('Completed','Delivered') AND DATE(COALESCE(j.start_time, j.updated_at)) = ?))
                {$joinFilter}
            GROUP BY e.id, e.name
            HAVING jobs_created > 0 OR jobs_completed > 0 OR revenue > 0
            ORDER BY revenue DESC
        ";

        $bindings = [$dateDay, $dateDay, $dateDay, $dateDay, $dateDay];
        if ($filterDiv > 0) {
            $bindings[] = $filterDiv;
        }

        $rows = DB::select($sql, $bindings);

        return array_map(static fn ($r) => (object) (array) $r, $rows);
    }

    /**
     * @return array{avg: float|string|null, count: int, rows: list<object>}
     */
    private function loadRatingsBlock(string $dateFrom, string $dateTo, int $filterDiv): array
    {
        $block = ['avg' => null, 'count' => 0, 'rows' => []];

        if (! Schema::hasColumn('jobs', 'customer_rating')) {
            return $block;
        }

        $qAgg = DB::table('jobs as j')
            ->whereNotNull('j.customer_rating')
            ->whereNotNull('j.rating_received_at')
            ->whereRaw('DATE(j.rating_received_at) BETWEEN ? AND ?', [$dateFrom, $dateTo]);

        if ($filterDiv > 0) {
            $qAgg->where('j.division_id', $filterDiv);
        }

        $agg = $qAgg->selectRaw('ROUND(AVG(j.customer_rating), 2) AS avg_rating, COUNT(*) AS cnt')->first();

        if ($agg) {
            $block['avg'] = $agg->avg_rating;
            $block['count'] = (int) ($agg->cnt ?? 0);
        }

        $qRows = DB::table('jobs as j')
            ->leftJoin('customers as c', 'c.id', '=', 'j.customer_id')
            ->whereNotNull('j.customer_rating')
            ->whereNotNull('j.rating_received_at')
            ->whereRaw('DATE(j.rating_received_at) BETWEEN ? AND ?', [$dateFrom, $dateTo]);

        if ($filterDiv > 0) {
            $qRows->where('j.division_id', $filterDiv);
        }

        $block['rows'] = $qRows
            ->orderByDesc('j.rating_received_at')
            ->limit(50)
            ->get(['j.job_number', 'j.customer_rating', 'j.rating_note', 'j.rating_received_at', 'c.name as customer_name'])
            ->all();

        return $block;
    }
}
