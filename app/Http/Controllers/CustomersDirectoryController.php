<?php

namespace App\Http\Controllers;

use App\Support\AccountantSidebarNav;
use App\Support\AdminSidebarNav;
use App\Support\CustomerDirectory;
use App\Support\EmployeeSidebarNav;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class CustomersDirectoryController extends Controller
{
    private const PER_PAGE = 20;

    public function index(Request $request): View
    {
        $role = (string) (auth()->user()->role ?? '');

        $routeName = match ($role) {
            'admin' => 'admin.customers.index',
            'employee' => 'employee.customers.index',
            'accountant' => 'accountant.customers.index',
            default => 'employee.customers.index',
        };

        $adminNav = match ($role) {
            'admin' => AdminSidebarNav::items('customers'),
            'employee' => EmployeeSidebarNav::items('customers-directory'),
            'accountant' => AccountantSidebarNav::items('customers'),
            default => EmployeeSidebarNav::items('customers-directory'),
        };

        $breadcrumbRootUrl = match ($role) {
            'admin' => route('admin.dashboard'),
            'employee' => route('employee.dashboard'),
            'accountant' => route('accountant.dashboard'),
            default => route('employee.dashboard'),
        };

        $breadcrumbRootLabel = match ($role) {
            'admin' => 'Dashboard',
            'employee' => 'Home',
            'accountant' => 'Home',
            default => 'Home',
        };

        $emptyPayload = [
            'adminNav' => $adminNav,
            'mobileNavActive' => match ($role) {
                'employee' => 'customers-directory',
                'accountant' => 'customers',
                default => 'dashboard',
            },
            'breadcrumbRootUrl' => $breadcrumbRootUrl,
            'breadcrumbRootLabel' => $breadcrumbRootLabel,
            'routeName' => $routeName,
            'role' => $role,
            'hasTable' => false,
            'stats' => ['all_total' => 0, 'active_cust' => 0, 'new_this_month' => 0],
            'customers' => new LengthAwarePaginator([], 0, self::PER_PAGE, 1, ['path' => $request->url()]),
            'search' => '',
            'division' => '',
            'sort' => 'name',
            'divMap' => [],
            'idToCode' => [],
            'divPresentation' => CustomerDirectory::divisionPresentation(),
            'chipInactive' => CustomerDirectory::chipInactiveClasses(),
            'focus' => '',
        ];

        if (! Schema::hasTable('customers')) {
            return view('customers.directory', $emptyPayload);
        }

        $search = trim((string) $request->query('q', ''));
        $division = strtoupper(trim((string) $request->query('div', '')));
        $sort = $request->query('sort');
        $sort = is_string($sort) && in_array($sort, CustomerDirectory::SORTS, true) ? $sort : 'name';
        $focusRaw = trim((string) $request->query('focus', ''));
        $focus = in_array($focusRaw, CustomerDirectory::FOCUS, true) ? $focusRaw : '';
        $page = max(1, (int) $request->query('page', 1));

        $divMap = $this->divisionCodeToId();
        if ($division !== '' && ! in_array($division, CustomerDirectory::ALLOWED_DIV_CODES, true)) {
            $division = '';
        }
        if ($division !== '' && ! isset($divMap[$division])) {
            $division = '';
        }

        $idToCode = array_flip($divMap);

        $stats = $this->loadStats();

        $base = DB::table('customers as c');

        if ($search !== '') {
            $like = '%'.$search.'%';
            $base->where(function ($q) use ($like): void {
                $q->where('c.name', 'like', $like)
                    ->orWhere('c.mobile', 'like', $like);
                if (Schema::hasColumn('customers', 'email')) {
                    $q->orWhere('c.email', 'like', $like);
                }
            });
        }

        if ($division !== '' && isset($divMap[$division])) {
            $base->where('c.division_id', $divMap[$division]);
        }

        $this->applyFocusFilter($base, $focus);

        $total = (clone $base)->count();

        $totalPages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min($page, $totalPages);
        $offset = ($page - 1) * self::PER_PAGE;

        $orderSql = match ($sort) {
            'jobs' => 'job_count DESC, c.name ASC',
            'created' => 'c.created_at DESC, c.id DESC',
            default => 'c.name ASC',
        };

        $listQuery = (clone $base)->select([
            'c.id',
            'c.name',
            'c.mobile',
            'c.mobile2',
            'c.email',
            'c.area',
            'c.division_id',
            'c.created_at',
        ]);

        if (Schema::hasTable('jobs')) {
            $jobStats = DB::table('jobs')
                ->select('customer_id')
                ->selectRaw('COUNT(*) AS job_count')
                ->when(
                    Schema::hasColumn('jobs', 'status'),
                    fn ($q) => $q->selectRaw("SUM(CASE WHEN status = 'In Progress' THEN 1 ELSE 0 END) AS active_jobs"),
                    fn ($q) => $q->selectRaw('0 AS active_jobs'),
                )
                ->when(
                    Schema::hasColumn('jobs', 'created_at'),
                    fn ($q) => $q->selectRaw('MAX(created_at) AS last_job_date'),
                    fn ($q) => $q->selectRaw('NULL AS last_job_date'),
                )
                ->groupBy('customer_id');

            $listQuery
                ->leftJoinSub($jobStats, 'js', function ($join): void {
                    $join->on('js.customer_id', '=', 'c.id');
                })
                ->addSelect(DB::raw('COALESCE(js.job_count, 0) AS job_count'))
                ->addSelect(DB::raw('COALESCE(js.active_jobs, 0) AS active_jobs'))
                ->addSelect(DB::raw('js.last_job_date AS last_job_date'));
        } else {
            $listQuery
                ->selectRaw('0 AS job_count')
                ->selectRaw('0 AS active_jobs')
                ->selectRaw('NULL AS last_job_date');
        }

        $listQuery->orderByRaw($orderSql);

        /** @var Collection<int, object> $rows */
        $rows = $listQuery
            ->offset($offset)
            ->limit(self::PER_PAGE)
            ->get();

        $paginator = new LengthAwarePaginator(
            $rows,
            $total,
            self::PER_PAGE,
            $page,
            [
                'path' => $request->url(),
                'query' => $request->query(),
            ]
        );

        return view('customers.directory', [
            'adminNav' => $adminNav,
            'mobileNavActive' => match ($role) {
                'employee' => 'customers-directory',
                'accountant' => 'customers',
                default => 'dashboard',
            },
            'breadcrumbRootUrl' => $breadcrumbRootUrl,
            'breadcrumbRootLabel' => $breadcrumbRootLabel,
            'routeName' => $routeName,
            'role' => $role,
            'hasTable' => true,
            'stats' => $stats,
            'customers' => $paginator,
            'search' => $search,
            'division' => $division,
            'sort' => $sort,
            'divMap' => $divMap,
            'idToCode' => $idToCode,
            'divPresentation' => CustomerDirectory::divisionPresentation(),
            'chipInactive' => CustomerDirectory::chipInactiveClasses(),
            'focus' => $focus,
        ]);
    }

    /**
     * Narrow directory list when a KPI card is selected (matches dashboard stats).
     */
    private function applyFocusFilter(Builder $base, string $focus): void
    {
        if ($focus === '' || ! Schema::hasTable('jobs')) {
            return;
        }

        if ($focus === 'active' && Schema::hasColumn('jobs', 'status')) {
            $base->whereExists(function ($q): void {
                $q->select(DB::raw('1'))
                    ->from('jobs as jf')
                    ->whereColumn('jf.customer_id', 'c.id')
                    ->where('jf.status', 'In Progress');
            });

            return;
        }

        if ($focus === 'new_month') {
            $jobDateCol = Schema::hasColumn('jobs', 'start_time') ? 'start_time' : 'created_at';
            if (! Schema::hasColumn('jobs', $jobDateCol)) {
                return;
            }
            $base->whereExists(function ($q) use ($jobDateCol): void {
                $q->select(DB::raw('1'))
                    ->from('jobs as jf')
                    ->whereColumn('jf.customer_id', 'c.id')
                    ->whereMonth('jf.'.$jobDateCol, now()->month)
                    ->whereYear('jf.'.$jobDateCol, now()->year);
            });
        }
    }

    /**
     * @return array{all_total: int, active_cust: int, new_this_month: int}
     */
    private function loadStats(): array
    {
        if (! Schema::hasTable('customers')) {
            return ['all_total' => 0, 'active_cust' => 0, 'new_this_month' => 0];
        }

        $allTotal = (int) DB::table('customers')->count();

        $activeCust = 0;
        $newThisMonth = 0;

        if (Schema::hasTable('jobs')) {
            $activeCust = (int) (DB::table('jobs')
                ->where('status', 'In Progress')
                ->selectRaw('COUNT(DISTINCT customer_id) as c')
                ->value('c') ?? 0);

            $jobDateCol = Schema::hasColumn('jobs', 'start_time') ? 'start_time' : 'created_at';
            try {
                $newThisMonth = (int) (DB::table('jobs')
                    ->whereMonth($jobDateCol, now()->month)
                    ->whereYear($jobDateCol, now()->year)
                    ->selectRaw('COUNT(DISTINCT customer_id) as c')
                    ->value('c') ?? 0);
            } catch (\Throwable) {
                $newThisMonth = 0;
            }
        }

        return [
            'all_total' => $allTotal,
            'active_cust' => $activeCust,
            'new_this_month' => $newThisMonth,
        ];
    }

    /**
     * @return array<string, int>
     */
    private function divisionCodeToId(): array
    {
        if (! Schema::hasTable('divisions')) {
            return [];
        }

        $out = [];
        foreach (DB::table('divisions')->select('id', 'short_code')->get() as $d) {
            $out[strtoupper((string) $d->short_code)] = (int) $d->id;
        }

        return $out;
    }
}
