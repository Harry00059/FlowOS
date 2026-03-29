<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Employee;
use App\Support\AccountantSidebarNav;
use App\Support\AdminSidebarNav;
use App\Support\EmployeeSidebarNav;
use App\Support\InvoiceListFilters;
use App\Support\InvoicePdfToken;
use App\Support\PaginationPayload;
use App\Support\WhatsAppNumber;
use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class InvoiceListService
{
    /** @var list<int> */
    private const PER_PAGE_OPTIONS = [25, 50, 100];

    /** @var list<string> */
    private const SORT_KEYS = [
        'newest', 'oldest', 'amount', 'amount_asc', 'balance', 'balance_asc', 'customer_asc', 'customer_desc',
    ];

    /** @var array<string, array{bg: string, fg: string, bd: string}> */
    private const DIV_BADGE_STYLES = [
        'GC' => ['bg' => 'rgba(255,238,50,0.14)', 'fg' => '#FFEE32', 'bd' => 'rgba(255,238,50,0.35)'],
        'CP' => ['bg' => 'rgba(124,58,237,0.14)', 'fg' => '#a78bfa', 'bd' => 'rgba(124,58,237,0.4)'],
        'DC' => ['bg' => 'rgba(5,150,105,0.14)', 'fg' => '#34d399', 'bd' => 'rgba(5,150,105,0.35)'],
        'AU' => ['bg' => 'rgba(217,119,6,0.14)', 'fg' => '#fbbf24', 'bd' => 'rgba(217,119,6,0.4)'],
    ];

    /** @var array<int, string> */
    private const DIV_ID_TO_CODE = [1 => 'GC', 2 => 'CP', 3 => 'DC', 4 => 'AU'];

    /** @var array{bg: string, fg: string, bd: string} */
    private const DEFAULT_DIV_BADGE = ['bg' => 'var(--surface2)', 'fg' => 'var(--muted)', 'bd' => 'var(--border)'];

    /**
     * @return array<string, mixed>
     */
    public function indexPayload(Request $request): array
    {
        $role = (string) ($request->user()->role ?? '');
        $empId = (int) $request->user()->getAuthIdentifier();

        if (! Schema::hasTable('invoices')) {
            return array_merge($this->shellForRole($role), [
                'hasTable' => false,
                'invoices' => null,
                'summaryMoney' => [
                    'total_billed' => '₹0',
                    'total_collected' => '₹0',
                    'total_balance' => '₹0',
                    'overdue' => '₹0',
                    'month_revenue' => '₹0',
                ],
                'trendMetaClass' => '',
                'trendPctSigned' => '',
                'trendPct' => null,
                'collectionPct' => 0,
                'stats' => ['pending' => 0],
                'filterParams' => [],
                'internalUrls' => self::invoiceListInternalUrls(),
            ]);
        }

        $sort = InvoiceListFilters::whitelist((string) $request->query('sort', ''), self::SORT_KEYS, 'newest');
        $perPage = InvoiceListFilters::whitelistInt((int) $request->query('per', 25), self::PER_PAGE_OPTIONS, 25);

        $base = $this->baseListQuery();
        InvoiceListFilters::applyNotDeleted($base);
        InvoiceListFilters::applyRequestFilters($base, $request, $role, $empId);
        $this->applySort($base, $sort);

        $page = $base->paginate($perPage)->withQueryString();
        /** @var Employee $actor */
        $actor = $request->user();
        $invoices = $page->through(fn (object $inv): array => $this->mapInvoiceRow($inv, $actor));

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

        $summaryMoney = [
            'total_billed' => '₹'.number_format((float) ($stats->total_billed ?? 0), 0),
            'total_collected' => '₹'.number_format((float) ($stats->total_collected ?? 0), 0),
            'total_balance' => '₹'.number_format((float) ($stats->total_balance ?? 0), 0),
            'overdue' => '₹'.number_format($overdueAmount, 0),
            'month_revenue' => '₹'.number_format($monthRevenue, 0),
        ];
        $trendMetaClass = $trendPct === null ? '' : ($trendPct >= 0 ? 'inv-stat-meta--up' : 'inv-stat-meta--down');
        $trendPctSigned = $trendPct === null ? '' : (($trendPct >= 0 ? '+' : '').$trendPct);

        $flashOk = match ((string) $request->query('msg', '')) {
            'saved' => 'Invoice saved.',
            'updated' => 'Invoice updated.',
            'deleted' => 'Invoice removed from the list (soft-deleted).',
            default => null,
        };

        $filterInvoiceId = max(0, (int) $request->query('id', 0));

        $filters = $this->parseFilterState($request, $filterInvoiceId);
        $filterUrls = $this->buildFilterUrls($request);
        $sortTh = $this->sortHeaderClasses($sort);
        $ui = $this->buildUiFlags($role, $request);

        $filterJson = json_encode($request->except(['page']), JSON_THROW_ON_ERROR);
        $filterParams = $request->except(['page']);

        return array_merge($this->shellForRole($role), [
            'hasTable' => true,
            'invoices' => PaginationPayload::fromLengthAwarePaginator($invoices),
            'stats' => (array) json_decode(json_encode($stats), true),
            'summaryMoney' => $summaryMoney,
            'trendMetaClass' => $trendMetaClass,
            'trendPctSigned' => $trendPctSigned,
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
            'filters' => $filters,
            'filterUrls' => $filterUrls,
            'sortTh' => $sortTh,
            'ui' => $ui,
            'filterJson' => $filterJson,
            'filterParams' => $filterParams,
            'internalUrls' => self::invoiceListInternalUrls(),
            'exportCsvUrl' => route('invoices.export', $request->query()),
            'exportExcelUrl' => route('invoices.export', array_merge($request->query(), ['format' => 'excel'])),
            'listMeta' => [
                'show_select_all_matching' => $invoices->total() > $invoices->count(),
                'sticky_count_label' => $invoices->total().' invoice'.($invoices->total() !== 1 ? 's' : ''),
            ],
        ]);
    }

    /**
     * @return array<string, string>
     */
    private static function invoiceListInternalUrls(): array
    {
        return [
            'invoicesIndex' => route('invoices.index', [], false),
            'paymentActions' => route('invoices.payment-actions', [], false),
            'exportCsvRoot' => route('invoices.export', ['format' => 'csv'], false),
            'quickBill' => route('invoices.quick-bill', [], false),
            'create' => route('invoices.create', [], false),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function parseFilterState(Request $request, int $filterInvoiceId): array
    {
        $search = (string) $request->query('q', '');
        $pstatus = (string) $request->query('pstatus', '');
        $overdue = $request->boolean('overdue');
        $divSel = (string) $request->query('div', '');
        $datePreset = (string) $request->query('date', '');
        $from = (string) $request->query('from', '');
        $to = (string) $request->query('to', '');
        $filterJobId = max(0, (int) $request->query('job_id', 0));
        $filterCustomerId = max(0, (int) $request->query('customer_id', 0));
        $hasActiveFilters = $search !== '' || $pstatus !== '' || $overdue || $divSel !== '' || $datePreset !== '' || $from !== '' || $to !== '' || $filterJobId > 0 || $filterInvoiceId > 0 || $filterCustomerId > 0;
        $isTableToolbarFiltered = $search !== '' || $pstatus !== '' || $overdue;

        return [
            'search' => $search,
            'pstatus' => $pstatus,
            'overdue' => $overdue,
            'div_sel' => $divSel,
            'date_preset' => $datePreset,
            'from' => $from,
            'to' => $to,
            'filter_job_id' => $filterJobId,
            'filter_customer_id' => $filterCustomerId,
            'has_active_filters' => $hasActiveFilters,
            'is_table_toolbar_filtered' => $isTableToolbarFiltered,
        ];
    }

    /**
     * @return array<string, string>
     */
    private function buildFilterUrls(Request $request): array
    {
        $chip = function (array $merge) use ($request): string {
            $qBase = $request->except(['page']);

            return route('invoices.index', array_merge($qBase, $merge, ['page' => 1]));
        };

        return [
            'chip_all' => $chip(['pstatus' => '', 'overdue' => '']),
            'chip_pending' => $chip(['pstatus' => 'pending', 'overdue' => '']),
            'chip_partial' => $chip(['pstatus' => 'partial', 'overdue' => '']),
            'chip_paid' => $chip(['pstatus' => 'paid', 'overdue' => '']),
            'chip_overdue' => $chip(['overdue' => '1', 'pstatus' => '']),
            'date_today' => $chip(['date' => 'today', 'from' => '', 'to' => '']),
            'date_week' => $chip(['date' => 'week', 'from' => '', 'to' => '']),
            'date_month' => $chip(['date' => 'month', 'from' => '', 'to' => '']),
            'date_clear' => $chip(['date' => '', 'from' => '', 'to' => '']),
            'empty_clear_dates' => $chip(['date' => '', 'from' => '', 'to' => '']),
            'empty_pending_only' => $chip(['pstatus' => 'pending', 'overdue' => '']),
            'index' => route('invoices.index'),
        ];
    }

    /**
     * @return array{customer: string, amount: string, balance: string, date: string}
     */
    private function sortHeaderClasses(string $sort): array
    {
        $sortClass = static function (string $cur, string $asc, string $desc = ''): string {
            if ($cur === $asc) {
                return 'inv-th--asc';
            }
            if ($desc !== '' && $cur === $desc) {
                return 'inv-th--desc';
            }

            return '';
        };

        return [
            'customer' => $sortClass($sort, 'customer_asc', 'customer_desc'),
            'amount' => $sortClass($sort, 'amount', 'amount_asc'),
            'balance' => $sortClass($sort, 'balance', 'balance_asc'),
            'date' => $sortClass($sort, 'newest', 'oldest'),
        ];
    }

    /**
     * @return array<string, bool>
     */
    private function buildUiFlags(string $role, Request $request): array
    {
        $canQuickBillSession = ! empty($request->session()->get('can_quick_bill'));

        return [
            'show_quick_bill' => in_array($role, ['admin', 'accountant'], true) || $canQuickBillSession,
            'show_new_invoice_button' => $role === 'employee',
            'show_fab' => $role === 'employee',
            'show_bulk_mark_paid' => in_array($role, ['admin', 'accountant'], true),
            'show_empty_create_cta' => $role === 'employee',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function mapInvoiceRow(object $inv, Employee $actor): array
    {
        $ps = (string) ($inv->payment_status ?? '');
        $psLabel = match ($ps) {
            'paid' => 'Paid ✓',
            'partial' => 'Partial',
            'pending', 'pending_approval' => $ps === 'pending_approval' ? 'Awaiting approval' : 'Pending',
            default => $ps !== '' ? Str::title($ps) : '—',
        };
        $psTone = match (true) {
            $ps === 'paid' => 'inv-badge--ps-paid',
            $ps === 'partial' => 'inv-badge--ps-partial',
            $ps === 'pending' || $ps === 'pending_approval' => 'inv-badge--ps-pending',
            default => 'inv-badge--ps-muted',
        };

        $divId = (int) ($inv->division_id ?? 0);
        $divCode = (string) ($inv->short_code ?? self::DIV_ID_TO_CODE[$divId] ?? '?');
        $divBadge = self::DIV_BADGE_STYLES[$divCode] ?? self::DEFAULT_DIV_BADGE;

        $created = $inv->created_at ?? null;
        $daysOld = $created ? Carbon::parse($created)->diffInDays(Carbon::now()) : 0;
        $rowPaid = $ps === 'paid';
        $finalT = (float) ($inv->final_total ?? 0);
        $paidAmt = (float) ($inv->amount_paid ?? 0);
        $bal = (float) ($inv->balance ?? 0);
        $paidPercent = $finalT > 0 ? min(100, (int) round(($paidAmt / $finalT) * 100)) : 0;
        $unpaid = ! $rowPaid;
        $rowClass = $rowPaid
            ? 'inv-row--paid'
            : ($daysOld >= 30
                ? 'inv-row--overdue'
                : ($daysOld <= 7
                    ? 'inv-row--recent'
                    : ''));
        $agingDot = $unpaid && $daysOld > 30 ? 'red' : ($unpaid && $daysOld > 7 ? 'orange' : '');

        $invoiceId = (int) $inv->id;
        $pdfUrl = self::pdfUrl($invoiceId);
        $waUrl = self::waUrl(
            $inv->mobile ?? null,
            (string) ($inv->invoice_number ?? ''),
            $finalT,
            $bal,
            $pdfUrl
        );

        $canEdit = Gate::forUser($actor)->allows('invoice-list-edit-row', $inv);
        $canDel = Gate::forUser($actor)->allows('invoice-list-delete-row', $inv);
        $canPay = Gate::forUser($actor)->allows('invoice-list-pay-row', $inv);

        $role = (string) ($actor->role ?? '');
        $custId = (int) ($inv->customer_id ?? 0);
        $jobId = (int) ($inv->job_id ?? 0);

        $jobHref = null;
        if ($jobId > 0) {
            $jobHref = $role === 'admin'
                ? route('admin.jobs.index', ['q' => $inv->job_number ?? ''])
                : route('employee.jobs.show', $jobId);
        }

        $customerCrmUrl = $custId > 0 ? route('crm.customers.show', $custId) : null;
        $showUrl = route('invoices.show', $invoiceId);
        $editUrl = route('invoices.create', ['edit' => $invoiceId]);
        $softDeleteUrl = route('employee.invoices.soft-delete', ['invoice' => $invoiceId]);

        $dateLabel = $created ? Carbon::parse($created)->format('d M Y') : '';
        $dateAgeLabel = '';
        if ($created) {
            $dateAgeLabel = $daysOld === 0 ? 'Today' : ($daysOld === 1 ? 'Yesterday' : $daysOld.' days ago');
        }

        return [
            'id' => $invoiceId,
            'invoice_number' => (string) ($inv->invoice_number ?? ''),
            'invoice_number_display' => $inv->invoice_number ?? '#'.$invoiceId,
            'customer_name' => (string) ($inv->customer_name ?? '—'),
            'mobile' => (string) ($inv->mobile ?? ''),
            'customer_id' => $custId,
            'job_id' => $jobId,
            'job_number_display' => $jobId > 0 ? (string) ($inv->job_number ?? 'Job #'.$jobId) : '',
            'final_total' => $finalT,
            'final_total_money' => '₹'.number_format($finalT, 2),
            'amount_paid' => $paidAmt,
            'amount_paid_money' => '₹'.number_format($paidAmt, 2),
            'balance' => $bal,
            'balance_money' => '₹'.number_format($bal, 2),
            'balance_is_due' => $bal > 0.01,
            'balance_td_class' => $bal > 0.01 ? 'inv-td-balance--due' : 'inv-td-balance--zero',
            'prefer_whatsapp_primary' => $waUrl !== null && $waUrl !== '' && $unpaid,
            'paid_percent' => $paidPercent,
            'payment_status' => $ps,
            'payment_status_label' => $psLabel,
            'payment_status_tone' => $psTone,
            'div_code' => $divCode,
            'div_badge' => $divBadge,
            'row_class' => $rowClass,
            'aging_dot' => $agingDot,
            'days_old' => $daysOld,
            'date_label' => $dateLabel,
            'date_age_label' => $dateAgeLabel,
            'has_created_at' => $created !== null,
            'pdf_url' => $pdfUrl,
            'wa_url' => $waUrl,
            'show_url' => $showUrl,
            'customer_crm_url' => $customerCrmUrl,
            'job_href' => $jobHref,
            'row_paid' => $rowPaid,
            'can_edit' => $canEdit,
            'can_delete' => $canDel,
            'can_pay' => $canPay,
            'popover_id' => 'inv-pop-'.$invoiceId,
            'edit_url' => $editUrl,
            'soft_delete_url' => $softDeleteUrl,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function shellForRole(string $role): array
    {
        return match ($role) {
            'admin' => [
                'shellNav' => AdminSidebarNav::items('invoices'),
                'mobileNavActive' => 'invoices',
                'breadcrumbRootUrl' => route('admin.dashboard'),
                'breadcrumbRootLabel' => 'Dashboard',
            ],
            'accountant' => [
                'shellNav' => AccountantSidebarNav::items('invoices'),
                'mobileNavActive' => 'invoices',
                'breadcrumbRootUrl' => route('accountant.dashboard'),
                'breadcrumbRootLabel' => 'Dashboard',
            ],
            default => [
                'shellNav' => EmployeeSidebarNav::items('invoices'),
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
