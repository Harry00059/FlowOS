<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\AccountantSidebarNav;
use App\Support\AdminSidebarNav;
use App\Support\EmployeeSidebarNav;
use App\Support\InvoiceListFilters;
use App\Support\InvoicePdfToken;
use App\Support\WhatsAppNumber;
use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class InvoiceListService
{
    /** @var list<int> */
    private const PER_PAGE_OPTIONS = [25, 50, 100];

    /** @var list<string> */
    private const SORT_KEYS = [
        'newest', 'oldest', 'amount', 'amount_asc', 'balance', 'balance_asc', 'customer_asc', 'customer_desc',
    ];

    public function index(Request $request): View
    {
        $role = (string) ($request->user()->role ?? '');
        $empId = (int) $request->user()->getAuthIdentifier();

        if (! Schema::hasTable('invoices')) {
            return view('invoices.index', array_merge($this->shellForRole($role), [
                'hasTable' => false,
                'invoices' => null,
            ]));
        }

        $sort = InvoiceListFilters::whitelist((string) $request->query('sort', ''), self::SORT_KEYS, 'newest');
        $perPage = InvoiceListFilters::whitelistInt((int) $request->query('per', 25), self::PER_PAGE_OPTIONS, 25);

        $base = $this->baseListQuery();
        InvoiceListFilters::applyNotDeleted($base);
        InvoiceListFilters::applyRequestFilters($base, $request, $role, $empId);
        $this->applySort($base, $sort);

        $invoices = $base->paginate($perPage)->withQueryString();

        $statsBase = $this->baseListQuery();
        InvoiceListFilters::applyNotDeleted($statsBase);
        InvoiceListFilters::applyRequestFilters($statsBase, $request, $role, $empId);
        $stats = $this->runStatsAggregate($statsBase);

        [$overdueAmount, $monthRevenue, $curMonthBilled, $lastMonthBilled] = $this->globalHealthMetrics($role, $empId);
        $trendPct = $lastMonthBilled > 0
            ? round(($curMonthBilled - $lastMonthBilled) / $lastMonthBilled * 100, 1)
            : null;
        $collectionPct = (float) ($stats->total_billed ?? 0) > 0
            ? (int) round((float) ($stats->total_collected ?? 0) / (float) ($stats->total_billed ?? 1) * 100)
            : 0;

        $flashOk = match ((string) $request->query('msg', '')) {
            'saved' => 'Invoice saved.',
            'updated' => 'Invoice updated.',
            'deleted' => 'Invoice removed from the list (soft-deleted).',
            default => null,
        };

        $filterInvoiceId = max(0, (int) $request->query('id', 0));

        return view('invoices.index', array_merge($this->shellForRole($role), [
            'hasTable' => true,
            'invoices' => $invoices,
            'stats' => $stats,
            'role' => $role,
            'empId' => $empId,
            'sort' => $sort,
            'perPage' => $perPage,
            'overdueAmount' => $overdueAmount,
            'monthRevenue' => $monthRevenue,
            'curMonthBilled' => $curMonthBilled,
            'lastMonthBilled' => $lastMonthBilled,
            'trendPct' => $trendPct,
            'collectionPct' => $collectionPct,
            'flashOk' => $flashOk,
            'filterInvoiceId' => $filterInvoiceId,
            'divCodes' => ['GC', 'CP', 'DC', 'AU'],
        ]));
    }

    /**
     * @return array<string, mixed>
     */
    private function shellForRole(string $role): array
    {
        return match ($role) {
            'admin' => [
                'adminNav' => AdminSidebarNav::items('invoices'),
                'mobileNavActive' => 'invoices',
                'breadcrumbRootUrl' => route('admin.dashboard'),
                'breadcrumbRootLabel' => 'Dashboard',
            ],
            'accountant' => [
                'adminNav' => AccountantSidebarNav::items('invoices'),
                'mobileNavActive' => 'invoices',
                'breadcrumbRootUrl' => route('accountant.dashboard'),
                'breadcrumbRootLabel' => 'Dashboard',
            ],
            default => [
                'adminNav' => EmployeeSidebarNav::items('invoices'),
                'mobileNavActive' => 'invoices',
                'breadcrumbRootUrl' => route('employee.dashboard'),
                'breadcrumbRootLabel' => 'Workspace',
            ],
        };
    }

    /**
     * Invoice IDs matching the same filters as the list/export (for bulk actions).
     *
     * @param  int  $limitPlusOne  If &gt; 0, cap DB rows (e.g. 501 when max bulk is 500) to avoid huge plucks.
     * @return list<int>
     */
    public function matchingInvoiceIds(Request $request, int $limitPlusOne = 0): array
    {
        $role = (string) ($request->user()->role ?? '');
        $empId = (int) $request->user()->getAuthIdentifier();
        $base = $this->baseListQuery();
        InvoiceListFilters::applyNotDeleted($base);
        InvoiceListFilters::applyRequestFilters($base, $request, $role, $empId);

        $q = $base->distinct()->select('i.id');
        if ($limitPlusOne > 0) {
            $q->limit($limitPlusOne);
        }

        return $q->pluck('i.id')
            ->map(fn ($id): int => (int) $id)
            ->values()
            ->all();
    }

    private function baseListQuery(): Builder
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
        }

        $select = $this->listSelectColumns();
        $q->select($select);

        return $q;
    }

    /**
     * @return list<string|Expression>
     */
    private function listSelectColumns(): array
    {
        $cols = ['i.*'];
        if (InvoiceListFilters::hasCustomerJoin()) {
            $cols[] = 'c.name as customer_name';
            $cols[] = 'c.mobile';
        } else {
            $cols[] = DB::raw('NULL as customer_name');
            $cols[] = DB::raw('NULL as mobile');
        }

        if (Schema::hasTable('divisions')) {
            $cols[] = 'd.short_code';
        } else {
            $cols[] = DB::raw('NULL as short_code');
        }

        if (Schema::hasTable('jobs') && Schema::hasColumn('jobs', 'job_number')) {
            $cols[] = 'j.job_number';
            if (Schema::hasColumn('jobs', 'assigned_to')) {
                $cols[] = 'j.assigned_to as job_assigned_to';
            } else {
                $cols[] = DB::raw('NULL as job_assigned_to');
            }
        } else {
            $cols[] = DB::raw('NULL as job_number');
            $cols[] = DB::raw('NULL as job_assigned_to');
        }

        if (Schema::hasTable('employees')) {
            $cols[] = 'e.name as created_by_name';
        } else {
            $cols[] = DB::raw('NULL as created_by_name');
        }

        return $cols;
    }

    private function applySort(Builder $q, string $sort): void
    {
        $map = [
            'newest' => 'i.created_at DESC',
            'oldest' => 'i.created_at ASC',
            'amount' => 'i.final_total DESC',
            'amount_asc' => 'i.final_total ASC',
            'balance' => 'i.balance DESC',
            'balance_asc' => 'i.balance ASC',
            'customer_asc' => 'c.name ASC',
            'customer_desc' => 'c.name DESC',
        ];
        $sql = $map[$sort] ?? 'i.created_at DESC';
        if (! InvoiceListFilters::hasCustomerJoin() && in_array($sort, ['customer_asc', 'customer_desc'], true)) {
            $sql = 'i.created_at DESC';
        }
        $q->orderByRaw($sql);
        if ($sort === 'newest' || $sort === 'oldest') {
            $q->orderByDesc('i.id');
        }
    }

    private function runStatsAggregate(Builder $q): object
    {
        if (! Schema::hasColumn('invoices', 'final_total')) {
            return (object) [
                'total' => 0,
                'pending' => 0,
                'partial' => 0,
                'paid' => 0,
                'total_billed' => 0.0,
                'total_collected' => 0.0,
                'total_balance' => 0.0,
            ];
        }

        $idSub = (clone $q)->select('i.id')->distinct()->reorder();

        $row = DB::table('invoices as i')
            ->whereIn('i.id', $idSub)
            ->selectRaw(
                'COUNT(*) as total,
                SUM(CASE WHEN i.payment_status IN (\'pending\',\'pending_approval\') THEN 1 ELSE 0 END) as pending,
                SUM(CASE WHEN i.payment_status = \'partial\' THEN 1 ELSE 0 END) as partial,
                SUM(CASE WHEN i.payment_status = \'paid\' THEN 1 ELSE 0 END) as paid,
                COALESCE(SUM(i.final_total),0) as total_billed,
                COALESCE(SUM(i.amount_paid),0) as total_collected,
                COALESCE(SUM(i.balance),0) as total_balance'
            )
            ->first();

        return $row ?? (object) [];
    }

    /**
     * @return array{0: float, 1: float, 2: float, 3: float}
     */
    private function globalHealthMetrics(string $role, int $empId): array
    {
        $scope = function (Builder $q) use ($role, $empId): void {
            InvoiceListFilters::applyNotDeleted($q);
            if ($role === 'employee' && Schema::hasColumn('invoices', 'created_by')) {
                $q->where(function ($w) use ($empId) {
                    $w->where('i.created_by', $empId);
                    if (Schema::hasTable('jobs') && Schema::hasColumn('invoices', 'job_id') && Schema::hasColumn('jobs', 'assigned_to')) {
                        $w->orWhereIn('i.job_id', DB::table('jobs')->where('assigned_to', $empId)->select('id'));
                    }
                });
            }
        };

        $overdue = DB::table('invoices as i');
        $scope($overdue);
        if (Schema::hasColumn('invoices', 'payment_status') && Schema::hasColumn('invoices', 'created_at') && Schema::hasColumn('invoices', 'balance')) {
            $overdue->where('i.payment_status', '!=', 'paid')
                ->whereRaw('i.created_at < DATE_SUB(CURDATE(), INTERVAL 30 DAY)');
            $overdueAmount = (float) $overdue->sum('i.balance');
        } else {
            $overdueAmount = 0.0;
        }

        $monthRev = DB::table('invoices as i');
        $scope($monthRev);
        $monthRevenue = (Schema::hasColumn('invoices', 'amount_paid') && Schema::hasColumn('invoices', 'created_at'))
            ? (float) $monthRev->whereRaw('YEAR(i.created_at)=YEAR(CURDATE()) AND MONTH(i.created_at)=MONTH(CURDATE())')->sum('i.amount_paid')
            : 0.0;

        $curM = DB::table('invoices as i');
        $scope($curM);
        $curMonthBilled = (Schema::hasColumn('invoices', 'final_total') && Schema::hasColumn('invoices', 'created_at'))
            ? (float) $curM->whereRaw('YEAR(i.created_at)=YEAR(CURDATE()) AND MONTH(i.created_at)=MONTH(CURDATE())')->sum('i.final_total')
            : 0.0;

        $lastM = DB::table('invoices as i');
        $scope($lastM);
        $lastMonthBilled = (Schema::hasColumn('invoices', 'final_total') && Schema::hasColumn('invoices', 'created_at'))
            ? (float) $lastM->whereRaw('YEAR(i.created_at)=YEAR(DATE_SUB(CURDATE(),INTERVAL 1 MONTH)) AND MONTH(i.created_at)=MONTH(DATE_SUB(CURDATE(),INTERVAL 1 MONTH))')->sum('i.final_total')
            : 0.0;

        return [$overdueAmount, $monthRevenue, $curMonthBilled, $lastMonthBilled];
    }

    public static function employeeCanMutate(object $inv, int $empId): bool
    {
        $createdBy = (int) ($inv->created_by ?? 0);
        $assignedTo = (int) ($inv->job_assigned_to ?? 0);
        $jobId = (int) ($inv->job_id ?? 0);

        return $createdBy === $empId || ($jobId > 0 && $assignedTo === $empId);
    }

    public static function employeeCanDelete(object $inv, int $empId): bool
    {
        $paid = (float) ($inv->amount_paid ?? 0);

        return self::employeeCanMutate($inv, $empId) && $paid <= 0.00001;
    }

    public static function pdfUrl(int $invoiceId): string
    {
        return route('invoices.pdf', ['invoice' => $invoiceId, 't' => InvoicePdfToken::make($invoiceId)]);
    }

    public static function waUrl(?string $mobile, string $invoiceNumber, float $finalTotal, float $balance, string $pdfUrl): ?string
    {
        if ($mobile === null || trim($mobile) === '') {
            return null;
        }
        $wa = WhatsAppNumber::forUrl($mobile);
        $lines = [
            'Hi,',
            '',
            'Invoice '.$invoiceNumber.' — SST Ventures',
            'Total: ₹'.number_format($finalTotal, 2),
        ];
        if ($balance > 0.01) {
            $lines[] = 'Balance due: ₹'.number_format($balance, 2);
        } else {
            $lines[] = 'Status: Paid — thank you!';
        }
        $lines[] = '';
        $lines[] = 'PDF: '.$pdfUrl;

        return 'https://wa.me/'.$wa.'?text='.rawurlencode(implode("\n", $lines));
    }
}
