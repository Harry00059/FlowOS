<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ExpensesController extends Controller
{
    private const PER_PAGE = 20;

    /** @var list<string> */
    private const TABS = ['employee', 'infra', 'job'];

    /** @var list<string> */
    private const INFRA_CATEGORIES = [
        'Rent', 'Utilities', 'Office Supplies', 'Maintenance', 'Travel',
        'Equipment', 'Software', 'Marketing', 'Other',
    ];

    /** @var array<string, array{icon: string, color: string}> */
    private const EXPENSE_TYPE_ICONS = [
        'Travel/Petrol' => ['icon' => '🚗', 'color' => '#F59E0B', 'tw' => 'border-amber-500/40 bg-amber-500/15 text-amber-300'],
        'Food/Tea' => ['icon' => '☕', 'color' => '#10B981', 'tw' => 'border-emerald-500/40 bg-emerald-500/15 text-emerald-300'],
        'Purchase/Parts' => ['icon' => '🛒', 'color' => '#FFEE32', 'tw' => 'border-yellow-400/40 bg-yellow-400/10 text-yellow-200'],
        'Other' => ['icon' => '📋', 'color' => '#8B949E', 'tw' => 'border-gray-600 bg-gray-800 text-gray-400'],
    ];

    public function index(Request $request): Response
    {
        $filterMonth = $this->validateMonthInput($request->query('month'));
        $filterTab = $this->whitelistTab($request->query('tab'));

        [$monthStart, $monthEnd] = $this->monthBounds($filterMonth);

        $totals = $this->aggregateTotals($monthStart, $monthEnd);

        $employeeExpenses = null;
        $infraExpenses = null;
        $jobExpenses = null;

        if ($filterTab === 'employee' && Schema::hasTable('employee_expenses')) {
            $paginator = $this->loadEmployeeExpenses($monthStart, $monthEnd, $request);
            $employeeExpenses = $paginator ? $this->paginatorToInertia($paginator) : null;
        }
        if ($filterTab === 'infra' && Schema::hasTable('infrastructure_expenses')) {
            $paginator = $this->loadInfrastructureExpenses($monthStart, $monthEnd, $request);
            $infraExpenses = $paginator ? $this->paginatorToInertia($paginator) : null;
        }
        if ($filterTab === 'job' && Schema::hasTable('job_expenses')) {
            $paginator = $this->loadJobExpenses($monthStart, $monthEnd, $request);
            $jobExpenses = $paginator ? $this->paginatorToInertia($paginator) : null;
        }

        $divisionsForSelect = $this->divisionsIdToCode();

        return Inertia::render('Admin/Expenses/Index', [
            'filterMonth' => $filterMonth,
            'filterTab' => $filterTab,
            'monthLabel' => Carbon::createFromFormat('Y-m-d', $filterMonth.'-01')->translatedFormat('F Y'),
            'empTotal' => $totals['emp'],
            'infraTotal' => $totals['infra'],
            'jobTotal' => $totals['job'],
            'grandTotal' => $totals['grand'],
            'employeeExpenses' => $employeeExpenses,
            'infraExpenses' => $infraExpenses,
            'jobExpenses' => $jobExpenses,
            'infraCategories' => self::INFRA_CATEGORIES,
            'divisionsForSelect' => $divisionsForSelect,
            'expenseTypeIcons' => self::EXPENSE_TYPE_ICONS,
            'hasEmployeeExpensesTable' => Schema::hasTable('employee_expenses'),
            'hasInfrastructureExpensesTable' => Schema::hasTable('infrastructure_expenses'),
            'hasJobExpensesTable' => Schema::hasTable('job_expenses'),
            'expensesIndexPath' => route('admin.expenses.index', [], false),
            'infraStoreUrl' => route('admin.expenses.infrastructure.store'),
            'defaultExpenseDate' => now()->format('Y-m-d'),
            'jobsIndexPath' => route('admin.jobs.index', [], false),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function paginatorToInertia(LengthAwarePaginator $paginator): array
    {
        $arr = $paginator->toArray();
        $arr['data'] = array_values(array_map(
            static fn ($row): array => json_decode(json_encode($row), true, 512, JSON_THROW_ON_ERROR),
            $paginator->items()
        ));

        return $arr;
    }

    public function storeInfrastructure(Request $request): RedirectResponse
    {
        if (! Schema::hasTable('infrastructure_expenses')) {
            return redirect()
                ->route('admin.expenses.index', ['tab' => 'infra'])
                ->with('error', 'Infrastructure expenses table is missing.');
        }

        $validated = $request->validate([
            'category' => ['required', 'string', 'max:120', Rule::in(self::INFRA_CATEGORIES)],
            'sub_category' => ['nullable', 'string', 'max:255'],
            'description' => ['required', 'string', 'max:500'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'expense_date' => ['required', 'date_format:Y-m-d'],
            'division_id' => ['nullable', 'integer'],
        ]);

        $divisionId = isset($validated['division_id']) && $validated['division_id'] > 0
            ? (int) $validated['division_id']
            : null;

        if ($divisionId !== null && Schema::hasTable('divisions')) {
            $exists = DB::table('divisions')->where('id', $divisionId)->exists();
            if (! $exists) {
                return back()->withInput()->with('error', 'Invalid division.');
            }
        }

        $amount = round((float) $validated['amount'], 2);
        $employeeId = (int) $request->user()->getAuthIdentifier();

        $payload = [
            'category' => $validated['category'],
            'sub_category' => $validated['sub_category'] ?? '',
            'description' => $validated['description'],
            'amount' => $amount,
            'has_bill' => 0,
            'division_id' => $divisionId,
            'entered_by' => $employeeId,
            'expense_date' => $validated['expense_date'],
        ];
        if (Schema::hasColumn('infrastructure_expenses', 'created_at')) {
            $payload['created_at'] = now();
        }

        try {
            DB::beginTransaction();
            $rid = (int) DB::table('infrastructure_expenses')->insertGetId($payload);
            $this->logExpenseActivity($request, $employeeId, $rid, $validated['category'], $validated['description'], $amount);
            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            report($e);

            return back()->withInput()->with('error', 'Could not save expense. Please try again.');
        }

        $filterMonth = substr($validated['expense_date'], 0, 7);

        return redirect()
            ->route('admin.expenses.index', [
                'tab' => 'infra',
                'month' => $filterMonth,
            ])
            ->with('success', 'Infrastructure expense of '.$this->formatInr($amount).' added successfully!');
    }

    private function validateMonthInput(mixed $month): string
    {
        $m = is_string($month) ? trim($month) : '';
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

    private function whitelistTab(mixed $tab): string
    {
        $t = is_string($tab) ? trim($tab) : '';

        return in_array($t, self::TABS, true) ? $t : 'employee';
    }

    /**
     * @return array{0: string, 1: string} ISO date start and end (inclusive day boundaries for DATE columns)
     */
    private function monthBounds(string $yearMonth): array
    {
        $start = Carbon::createFromFormat('Y-m-d', $yearMonth.'-01')->startOfDay();

        return [$start->format('Y-m-d'), $start->copy()->endOfMonth()->format('Y-m-d')];
    }

    /**
     * @return array{emp: float, infra: float, job: float, grand: float}
     */
    private function aggregateTotals(string $monthStart, string $monthEnd): array
    {
        $emp = 0.0;
        $infra = 0.0;
        $job = 0.0;

        if (Schema::hasTable('employee_expenses')) {
            $emp = (float) (DB::table('employee_expenses')
                ->whereBetween('created_at', [$monthStart.' 00:00:00', $monthEnd.' 23:59:59'])
                ->sum('amount') ?? 0);
        }

        if (Schema::hasTable('infrastructure_expenses')) {
            $infra = (float) (DB::table('infrastructure_expenses')
                ->whereBetween('expense_date', [$monthStart, $monthEnd])
                ->sum('amount') ?? 0);
        }

        if (Schema::hasTable('job_expenses') && Schema::hasTable('jobs')) {
            $job = (float) (DB::table('job_expenses as je')
                ->join('jobs as j', 'j.id', '=', 'je.job_id')
                ->whereRaw('DATE(je.created_at) BETWEEN ? AND ?', [$monthStart, $monthEnd])
                ->sum('je.amount') ?? 0);
        }

        $grand = $emp + $infra + $job;

        return [
            'emp' => $emp,
            'infra' => $infra,
            'job' => $job,
            'grand' => $grand,
        ];
    }

    /**
     * @return LengthAwarePaginator<int, object>|null
     */
    private function loadEmployeeExpenses(string $monthStart, string $monthEnd, Request $request): ?LengthAwarePaginator
    {
        $base = DB::table('employee_expenses as e')
            ->leftJoin('employees as emp', 'emp.id', '=', 'e.employee_id')
            ->leftJoin('jobs as j', 'j.id', '=', 'e.job_id')
            ->whereBetween('e.created_at', [$monthStart.' 00:00:00', $monthEnd.' 23:59:59'])
            ->orderByDesc('e.created_at')
            ->orderByDesc('e.id')
            ->select(['e.*', 'emp.name as employee_name', 'j.job_number']);

        return $base->paginate(self::PER_PAGE)->withQueryString();
    }

    /**
     * @return LengthAwarePaginator<int, object>|null
     */
    private function loadInfrastructureExpenses(string $monthStart, string $monthEnd, Request $request): ?LengthAwarePaginator
    {
        $base = DB::table('infrastructure_expenses as ie')
            ->leftJoin('divisions as d', 'd.id', '=', 'ie.division_id')
            ->leftJoin('employees as e', 'e.id', '=', 'ie.entered_by')
            ->whereBetween('ie.expense_date', [$monthStart, $monthEnd])
            ->orderByDesc('ie.expense_date')
            ->orderByDesc('ie.id')
            ->select(['ie.*', 'd.short_code', 'e.name as entered_by_name']);

        return $base->paginate(self::PER_PAGE)->withQueryString();
    }

    /**
     * @return LengthAwarePaginator<int, object>|null
     */
    private function loadJobExpenses(string $monthStart, string $monthEnd, Request $request): ?LengthAwarePaginator
    {
        if (! Schema::hasTable('jobs')) {
            return new LengthAwarePaginator(
                Collection::make(),
                0,
                self::PER_PAGE,
                max(1, (int) $request->query('page', 1)),
                ['path' => $request->url(), 'query' => $request->query()]
            );
        }

        $cols = ['je.*', 'j.job_number', 'j.service_type', 'd.short_code'];
        if (Schema::hasColumn('job_expenses', 'actual_item_name')) {
            // already je.*
        }

        $base = DB::table('job_expenses as je')
            ->join('jobs as j', 'j.id', '=', 'je.job_id')
            ->leftJoin('divisions as d', 'd.id', '=', 'j.division_id')
            ->whereRaw('DATE(je.created_at) BETWEEN ? AND ?', [$monthStart, $monthEnd])
            ->orderByDesc('je.created_at')
            ->select($cols);

        return $base->paginate(self::PER_PAGE)->withQueryString();
    }

    /**
     * @return array<int, string>
     */
    private function divisionsIdToCode(): array
    {
        if (! Schema::hasTable('divisions')) {
            return [];
        }

        $out = [];
        foreach (DB::table('divisions')->orderBy('id')->select('id', 'short_code')->get() as $d) {
            $out[(int) $d->id] = (string) ($d->short_code ?? '');
        }

        return $out;
    }

    private function logExpenseActivity(
        Request $request,
        int $employeeId,
        int $recordId,
        string $category,
        string $description,
        float $amount,
    ): void {
        if (! Schema::hasTable('activity_log')) {
            return;
        }

        $det = 'Infrastructure: '.$category.' — '.$description.' ₹'.number_format($amount, 2);
        $row = [
            'employee_id' => $employeeId,
            'action' => 'add_expense',
            'module' => 'expenses',
            'record_id' => $recordId,
            'details' => $det,
            'ip_address' => $request->ip(),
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

    private function formatInr(float $amount): string
    {
        return '₹'.number_format($amount, 2);
    }
}
