<?php

namespace App\Http\Controllers\Employee;

use App\Http\Controllers\Controller;
use App\Support\InertiaProps;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Session;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class ExpensesController extends Controller
{
    private const PER_PAGE = 20;

    /** @var list<string> */
    private const EXPENSE_TYPES = ['Travel/Petrol', 'Food/Tea', 'Purchase/Parts', 'Other'];

    public function index(Request $request): InertiaResponse
    {
        $empId = (int) auth()->id();

        $canCctv = ! empty(session('can_cctv'));
        $canWedding = ! empty(session('can_wedding'));
        $canOtherPrinting = ! empty(session('can_other_printing'));
        $canNormalInvoice = ! empty(session('can_normal_invoice'));
        $canQuickBill = ! empty(session('can_quick_bill'));
        $createOptions = array_filter([
            $canQuickBill, $canCctv, $canWedding, $canOtherPrinting, $canNormalInvoice,
        ]);
        $hasMultipleCreate = count($createOptions) >= 2;

        $filterMonth = $this->validateMonth((string) $request->query('month', ''));
        $filterType = $this->whitelistType((string) $request->query('type', ''));
        $page = max(1, (int) $request->query('page', 1));

        [$year, $monthNum] = $this->splitYearMonth($filterMonth);
        $monthLabel = Carbon::createFromDate((int) $year, (int) $monthNum, 1)->translatedFormat('F Y');

        if (! Schema::hasTable('employee_expenses')) {
            return Inertia::render('Employee/Expenses/Index', InertiaProps::encode([
                'hasTable' => false,
                'filterMonth' => $filterMonth,
                'filterType' => $filterType,
                'monthLabel' => $monthLabel,
                'stats' => $this->emptyStats(),
                'pagination' => [
                    'current_page' => 1,
                    'last_page' => 1,
                    'per_page' => self::PER_PAGE,
                    'total' => 0,
                    'prev_url' => null,
                    'next_url' => null,
                ],
                'expenses' => [],
                'myJobs' => [],
                'expenseTypeMeta' => $this->typeMeta(),
                'hasMultipleCreate' => $hasMultipleCreate,
                'canQuickBill' => $canQuickBill,
                'canCctv' => $canCctv,
                'canWedding' => $canWedding,
                'canOtherPrinting' => $canOtherPrinting,
                'canNormalInvoice' => $canNormalInvoice,
                'expensesStoreUrl' => route('employee.expenses.store'),
                'expensesIndexUrl' => route('employee.expenses.index'),
                'invoicesQuickBillUrl' => route('invoices.quick-bill'),
                'cctvCreateUrl' => route('cctv-quotations.create'),
                'formOld' => Session::getOldInput(),
            ]));
        }

        $stats = $this->loadStats($empId, $year, $monthNum);

        $base = DB::table('employee_expenses as e')
            ->leftJoin('jobs as j', 'j.id', '=', 'e.job_id')
            ->where('e.employee_id', $empId)
            ->whereYear('e.created_at', (int) $year)
            ->whereMonth('e.created_at', (int) $monthNum);

        if ($filterType !== '') {
            $base->where('e.expense_type', $filterType);
        }

        $total = (clone $base)->count('e.id');

        $totalPages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min($page, $totalPages);
        $offset = ($page - 1) * self::PER_PAGE;

        /** @var Collection<int, object> $expenses */
        $expenses = (clone $base)
            ->orderByDesc('e.created_at')
            ->orderByDesc('e.id')
            ->select(['e.*', 'j.job_number'])
            ->offset($offset)
            ->limit(self::PER_PAGE)
            ->get();

        $paginator = new LengthAwarePaginator(
            $expenses,
            $total,
            self::PER_PAGE,
            $page,
            [
                'path' => $request->url(),
                'pageName' => 'page',
                'query' => $request->query(),
            ]
        );

        $myJobs = $this->loadMyOpenJobs($empId);

        return Inertia::render('Employee/Expenses/Index', InertiaProps::encode([
            'hasTable' => true,
            'filterMonth' => $filterMonth,
            'filterType' => $filterType,
            'monthLabel' => $monthLabel,
            'stats' => $stats,
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'prev_url' => $paginator->previousPageUrl(),
                'next_url' => $paginator->nextPageUrl(),
            ],
            'expenses' => $expenses,
            'myJobs' => $myJobs,
            'expenseTypeMeta' => $this->typeMeta(),
            'hasMultipleCreate' => $hasMultipleCreate,
            'canQuickBill' => $canQuickBill,
            'canCctv' => $canCctv,
            'canWedding' => $canWedding,
            'canOtherPrinting' => $canOtherPrinting,
            'canNormalInvoice' => $canNormalInvoice,
            'expensesStoreUrl' => route('employee.expenses.store'),
            'expensesIndexUrl' => route('employee.expenses.index'),
            'invoicesQuickBillUrl' => route('invoices.quick-bill'),
            'cctvCreateUrl' => route('cctv-quotations.create'),
            'formOld' => Session::getOldInput(),
        ]));
    }

    public function store(Request $request): RedirectResponse
    {
        if (! Schema::hasTable('employee_expenses')) {
            return redirect()->route('employee.expenses.index')->with('error', 'Expenses are not available.');
        }

        $validated = $request->validate([
            'exp_type' => ['required', 'string', Rule::in(self::EXPENSE_TYPES)],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'notes' => ['nullable', 'string', 'max:500'],
            'job_id' => ['nullable', 'integer', 'min:1'],
            'exp_date' => ['required', 'date_format:Y-m-d'],
        ]);

        $empId = (int) auth()->id();
        $amount = round((float) $validated['amount'], 2);
        $notes = trim((string) ($validated['notes'] ?? ''));
        $expType = $validated['exp_type'];

        $expAt = Carbon::createFromFormat('Y-m-d', $validated['exp_date'])->startOfDay();

        $jobId = isset($validated['job_id']) ? (int) $validated['job_id'] : 0;
        if ($jobId > 0) {
            $jobOk = DB::table('jobs')
                ->where('id', $jobId)
                ->where('assigned_to', $empId)
                ->whereNotIn('status', ['Completed', 'Delivered'])
                ->exists();
            if (! $jobOk) {
                return back()
                    ->withInput()
                    ->with('error', 'Invalid job or job is closed.');
            }
        } else {
            $jobId = 0;
        }

        $row = [
            'employee_id' => $empId,
            'job_id' => $jobId > 0 ? $jobId : null,
            'expense_type' => $expType,
            'amount' => $amount,
            'notes' => $notes,
        ];

        if (Schema::hasColumn('employee_expenses', 'created_at')) {
            $row['created_at'] = $expAt->format('Y-m-d H:i:s');
        }
        if (Schema::hasColumn('employee_expenses', 'updated_at')) {
            $row['updated_at'] = $expAt->format('Y-m-d H:i:s');
        }

        try {
            DB::beginTransaction();
            $rid = (int) DB::table('employee_expenses')->insertGetId($row);
            $det = 'Expense: '.$expType.' ₹'.number_format($amount, 2).($notes !== '' ? ' — '.$notes : '');
            $this->logActivity($request, $empId, $rid, 'add_expense', 'expenses', $det);
            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            report($e);

            return back()->withInput()->with('error', 'Could not save expense. Please try again.');
        }

        $filterMonth = $expAt->format('Y-m');

        return redirect()
            ->route('employee.expenses.index', ['month' => $filterMonth])
            ->with('success', 'Expense of ₹'.number_format($amount, 2).' ('.$expType.') logged successfully!');
    }

    /**
     * @return array{
     *   total_entries: int,
     *   total_amount: float,
     *   travel_amount: float,
     *   food_amount: float,
     *   purchase_amount: float,
     *   other_amount: float,
     *   purchase_count: int
     * }
     */
    private function loadStats(int $empId, string $year, string $monthNum): array
    {
        $row = DB::table('employee_expenses as e')
            ->where('e.employee_id', $empId)
            ->whereYear('e.created_at', (int) $year)
            ->whereMonth('e.created_at', (int) $monthNum)
            ->selectRaw(
                "COUNT(*) AS total_entries,
                COALESCE(SUM(e.amount), 0) AS total_amount,
                COALESCE(SUM(CASE WHEN e.expense_type = 'Travel/Petrol' THEN e.amount ELSE 0 END), 0) AS travel_amount,
                COALESCE(SUM(CASE WHEN e.expense_type = 'Food/Tea' THEN e.amount ELSE 0 END), 0) AS food_amount,
                COALESCE(SUM(CASE WHEN e.expense_type = 'Purchase/Parts' THEN e.amount ELSE 0 END), 0) AS purchase_amount,
                COALESCE(SUM(CASE WHEN e.expense_type = 'Other' THEN e.amount ELSE 0 END), 0) AS other_amount,
                COALESCE(SUM(e.expense_type = 'Purchase/Parts'), 0) AS purchase_count"
            )
            ->first();

        return [
            'total_entries' => (int) ($row->total_entries ?? 0),
            'total_amount' => (float) ($row->total_amount ?? 0),
            'travel_amount' => (float) ($row->travel_amount ?? 0),
            'food_amount' => (float) ($row->food_amount ?? 0),
            'purchase_amount' => (float) ($row->purchase_amount ?? 0),
            'other_amount' => (float) ($row->other_amount ?? 0),
            'purchase_count' => (int) ($row->purchase_count ?? 0),
        ];
    }

    private function emptyStats(): array
    {
        return [
            'total_entries' => 0,
            'total_amount' => 0.0,
            'travel_amount' => 0.0,
            'food_amount' => 0.0,
            'purchase_amount' => 0.0,
            'other_amount' => 0.0,
            'purchase_count' => 0,
        ];
    }

    private function validateMonth(string $month): string
    {
        $m = trim($month);
        if ($m === '' || ! preg_match('/^\d{4}-\d{2}$/', $m)) {
            return now()->format('Y-m');
        }
        try {
            $dt = Carbon::createFromFormat('Y-m', $m);
        } catch (\Throwable) {
            return now()->format('Y-m');
        }

        return $dt->format('Y-m');
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function splitYearMonth(string $yearMonth): array
    {
        $parts = explode('-', $yearMonth);

        return [$parts[0] ?? '1970', $parts[1] ?? '01'];
    }

    private function whitelistType(string $type): string
    {
        return in_array($type, self::EXPENSE_TYPES, true) ? $type : '';
    }

    /**
     * @return Collection<int, object>
     */
    private function loadMyOpenJobs(int $empId): Collection
    {
        if (! Schema::hasTable('jobs')) {
            return collect();
        }

        return DB::table('jobs')
            ->where('assigned_to', $empId)
            ->whereNotIn('status', ['Completed', 'Delivered'])
            ->orderByDesc('created_at')
            ->limit(20)
            ->select(['id', 'job_number', 'service_type'])
            ->get();
    }

    /**
     * @return array<string, array{icon: string, badgeClass: string, amountClass: string}>
     */
    private function typeMeta(): array
    {
        return [
            'Travel/Petrol' => [
                'icon' => '🚗',
                'badgeClass' => 'bg-amber-500/15 text-amber-300 ring-amber-500/25',
                'amountClass' => 'text-amber-400',
            ],
            'Food/Tea' => [
                'icon' => '☕',
                'badgeClass' => 'bg-emerald-500/15 text-emerald-300 ring-emerald-500/25',
                'amountClass' => 'text-emerald-400',
            ],
            'Purchase/Parts' => [
                'icon' => '🔧',
                'badgeClass' => 'bg-[var(--accent)]/15 text-[var(--accent)] ring-[var(--accent-border)]/35',
                'amountClass' => 'text-[var(--accent)]',
            ],
            'Other' => [
                'icon' => '📌',
                'badgeClass' => 'bg-slate-500/15 text-slate-300 ring-slate-500/25',
                'amountClass' => 'text-slate-300',
            ],
        ];
    }

    private function logActivity(
        Request $request,
        int $employeeId,
        int $recordId,
        string $action,
        string $module,
        string $details,
    ): void {
        if (! Schema::hasTable('activity_log')) {
            return;
        }

        $row = [
            'employee_id' => $employeeId,
            'action' => $action,
            'module' => $module,
            'record_id' => $recordId,
            'details' => $details,
            'ip_address' => $request->ip() ?? '',
        ];

        if (Schema::hasColumn('activity_log', 'created_at')) {
            $row['created_at'] = now();
        }

        try {
            DB::table('activity_log')->insert($row);
        } catch (\Throwable) {
            //
        }
    }
}
