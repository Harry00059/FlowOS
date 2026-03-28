<?php

namespace App\Http\Controllers;

use App\Helpers\ApiResponse;
use App\Services\MarginEngine;
use App\Support\CctvQuotationPdfToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

class CctvQuotationController extends Controller
{
    public function __construct(
        private readonly MarginEngine $engine
    ) {}

    public function index(Request $request): Response
    {
        if (! Schema::hasTable('gc_cctv_quotations')) {
            return Inertia::render('Cctv/Index', [
                'hasTable' => false,
                'quotations' => null,
                'stats' => null,
                'search' => '',
                'statusFilter' => '',
                'hasStatusColumn' => false,
                'breadcrumbRoot' => $this->breadcrumbRoot(),
                'routes' => [
                    'create' => route('cctv-quotations.create'),
                    'index' => route('cctv-quotations.index'),
                ],
            ]);
        }

        $user = $request->user();
        $role = strtolower((string) ($user->role ?? ''));
        $perPage = 20;
        $page = max(1, (int) $request->query('page', 1));
        $search = trim((string) $request->query('q', ''));
        $statusFilter = trim((string) $request->query('status', ''));
        $allowedStatus = ['pending', 'approved', 'cancelled', 'converted'];
        if (! in_array($statusFilter, $allowedStatus, true)) {
            $statusFilter = '';
        }

        $hasStatusCol = Schema::hasColumn('gc_cctv_quotations', 'status');

        $statsBase = DB::table('gc_cctv_quotations as q');
        if ($role === 'employee') {
            $statsBase->where('q.created_by', (int) $user->id);
        }
        if ($hasStatusCol) {
            $statsRow = $statsBase->selectRaw("
                COUNT(*) AS total,
                SUM(q.status = 'pending') AS pending,
                SUM(q.status = 'approved') AS approved,
                COALESCE(SUM(q.total_selling), 0) AS total_value
            ")->first();
        } else {
            $statsRow = $statsBase->selectRaw('
                COUNT(*) AS total,
                0 AS pending,
                0 AS approved,
                COALESCE(SUM(q.total_selling), 0) AS total_value
            ')->first();
        }

        $stats = [
            'total' => (int) ($statsRow->total ?? 0),
            'pending' => (int) ($statsRow->pending ?? 0),
            'approved' => (int) ($statsRow->approved ?? 0),
            'total_value' => (float) ($statsRow->total_value ?? 0),
        ];

        $q = DB::table('gc_cctv_quotations as q')
            ->leftJoin('customers as c', 'c.id', '=', 'q.customer_id')
            ->select([
                'q.id',
                'q.estimate_no',
                'q.total_selling',
                'q.margin_pct',
                'q.created_at',
                'q.customer_id',
                'c.name as customer_name',
            ]);

        if ($hasStatusCol) {
            $q->addSelect('q.status');
        }

        $q->orderByDesc('q.created_at')->orderByDesc('q.id');

        if ($role === 'employee') {
            $q->where('q.created_by', (int) $user->id);
        }

        if ($search !== '') {
            $like = '%'.$search.'%';
            $q->where(function ($w) use ($like): void {
                $w->where('q.estimate_no', 'like', $like)
                    ->orWhere('c.name', 'like', $like);
            });
        }

        if ($statusFilter !== '' && $hasStatusCol) {
            $q->where('q.status', $statusFilter);
        }

        $total = (clone $q)->count();
        $rows = $q->offset(($page - 1) * $perPage)->limit($perPage)->get();

        $paginator = new LengthAwarePaginator(
            $rows,
            $total,
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        return Inertia::render('Cctv/Index', [
            'hasTable' => true,
            'hasStatusColumn' => $hasStatusCol,
            'quotations' => $paginator->toArray(),
            'stats' => $stats,
            'search' => $search,
            'statusFilter' => $statusFilter,
            'breadcrumbRoot' => $this->breadcrumbRoot(),
            'routes' => [
                'create' => route('cctv-quotations.create'),
                'index' => route('cctv-quotations.index'),
            ],
        ]);
    }

    public function create(Request $request): Response
    {
        $preJobId = max(0, (int) $request->query('job_id', 0));
        $preCustomerId = max(0, (int) $request->query('customer_id', 0));

        $preJob = null;
        $preCustomer = null;

        if ($preJobId > 0 && Schema::hasTable('jobs')) {
            $preJob = $this->loadPreJob($preJobId);
            if ($preJob) {
                $preCustomerId = (int) $preJob->customer_id;
            }
        }

        if ($preCustomerId > 0 && $preJob === null) {
            $preCustomer = $this->loadPreCustomer($preCustomerId);
        }

        $customerId = $preJob ? (int) $preJob->customer_id : ($preCustomer ? (int) $preCustomer->id : 0);
        $customerName = $preJob
            ? (string) ($preJob->customer_name ?? '')
            : ($preCustomer ? (string) ($preCustomer->name ?? '') : '');

        return Inertia::render('Cctv/Create', [
            'hasTable' => Schema::hasTable('gc_cctv_quotations'),
            'gcDivisionId' => $this->resolveGcDivisionId(),
            'preJob' => $preJob !== null ? json_decode(json_encode($preJob, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR) : null,
            'preJobId' => $preJobId,
            'customerId' => $customerId,
            'customerName' => $customerName,
            'breadcrumbRoot' => $this->breadcrumbRoot(),
            'defaultValidUntil' => now()->addDays(14)->format('Y-m-d'),
            'routes' => [
                'store' => route('cctv-quotations.store'),
                'preview' => route('cctv-quotations.preview'),
                'itemsAutocomplete' => route('cctv-quotations.items-autocomplete'),
                'customerSearch' => route('customers.search'),
                'index' => route('cctv-quotations.index'),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        if (! Schema::hasTable('gc_cctv_quotations')) {
            return redirect()->route('cctv-quotations.create')->with('error', 'CCTV quotations tables are missing. Run migrations.');
        }

        $validated = $request->validate([
            'customer_id' => 'required|integer|min:1',
            'job_id' => 'nullable|integer|min:1',
            'division_id' => 'nullable|integer|min:1',
            'target_profit' => 'nullable|numeric|min:0|max:100',
            'advance' => 'nullable|numeric|min:0',
            'valid_until' => 'nullable|date',
            'notes' => 'nullable|string|max:2000',
            'item_name' => 'required|array|min:1',
            'item_name.*' => 'nullable|string|max:512',
            'item_qty' => 'required|array',
            'item_qty.*' => 'nullable|numeric|min:0.01',
            'item_vendor' => 'required|array',
            'item_vendor.*' => 'nullable|numeric|min:0',
        ]);

        $targetProfit = max(0.0, min(100.0, (float) ($validated['target_profit'] ?? 20)));
        $advance = max(0.0, (float) ($validated['advance'] ?? 0));
        $validUntil = isset($validated['valid_until']) && $validated['valid_until'] !== ''
            ? (string) $validated['valid_until']
            : null;
        $notes = trim((string) ($validated['notes'] ?? ''));
        $customerId = (int) $validated['customer_id'];
        $jobId = isset($validated['job_id']) && (int) $validated['job_id'] > 0 ? (int) $validated['job_id'] : null;
        $gcDivisionId = $this->resolveGcDivisionId();

        $rawNames = $request->input('item_name', []);
        $rawQtys = $request->input('item_qty', []);
        $rawVendors = $request->input('item_vendor', []);

        $items = [];
        $n = max(count($rawNames), count($rawQtys), count($rawVendors));
        for ($i = 0; $i < $n; $i++) {
            $name = trim((string) ($rawNames[$i] ?? ''));
            $qty = (float) ($rawQtys[$i] ?? 0);
            $vendor = (float) ($rawVendors[$i] ?? 0);
            if ($name === '' || $qty <= 0 || $vendor <= 0) {
                continue;
            }
            $items[] = ['name' => $name, 'qty' => $qty, 'vendor_price' => $vendor];
        }

        if ($items === []) {
            return redirect()->back()->withInput()->with('error', 'Add at least one item with name, quantity, and vendor price.');
        }

        if (! $this->customerExistsActive($customerId)) {
            return redirect()->back()->withInput()->with('error', 'Please select a valid active customer.');
        }

        if ($jobId !== null && ! $this->jobMatchesCustomer($jobId, $customerId)) {
            return redirect()->back()->withInput()->with('error', 'The selected job does not match the customer.');
        }

        try {
            $result = $this->engine->distribute($items, $targetProfit);
        } catch (\Throwable $e) {
            return redirect()->back()->withInput()->with('error', $e->getMessage());
        }

        $packed = $this->applyCameraInstallAddons($result);
        $result = $packed['result'];

        $totalCost = $result['vendor_total'];
        $totalSelling = round((float) $result['final_total'], 2);
        $advance = min($advance, $totalSelling);
        $balance = max(0.0, round($totalSelling - $advance, 2));
        $marginAmount = round((float) $result['profit_amount'], 2);
        $marginPct = $totalCost > 0
            ? round((($totalSelling - $totalCost) / $totalCost) * 100, 2)
            : round((float) $result['achieved_pct'], 2);

        $empId = (int) $request->user()->id;

        try {
            DB::beginTransaction();

            $insertRow = [
                'estimate_no' => 'PENDING',
                'job_id' => $jobId,
                'customer_id' => $customerId,
                'division_id' => $gcDivisionId,
                'total_cost' => $totalCost,
                'total_selling' => $totalSelling,
                'margin_amount' => $marginAmount,
                'margin_pct' => $marginPct,
                'target_margin_pct' => $targetProfit,
                'advance' => $advance,
                'balance' => $balance,
                'valid_until' => $validUntil,
                'notes' => $notes !== '' ? $notes : null,
                'created_by' => $empId,
                'created_at' => now(),
                'updated_at' => now(),
            ];
            if (Schema::hasColumn('gc_cctv_quotations', 'status')) {
                $insertRow['status'] = 'pending';
            }

            $newId = DB::table('gc_cctv_quotations')->insertGetId($insertRow);

            $estimateNo = 'GC-Q-'.str_pad((string) $newId, 4, '0', STR_PAD_LEFT);
            DB::table('gc_cctv_quotations')->where('id', $newId)->update([
                'estimate_no' => $estimateNo,
                'updated_at' => now(),
            ]);

            foreach ($result['items'] as $idx => $item) {
                DB::table('gc_cctv_quotation_items')->insert([
                    'quotation_id' => $newId,
                    'item_type' => 'equipment',
                    'description' => mb_substr((string) $item['name'], 0, 512),
                    'cost' => (float) $item['vendor_price'],
                    'qty' => (float) $item['qty'],
                    'selling_price' => (float) $item['selling_price'],
                    'sort_order' => $idx,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $this->logActivity(
                $request,
                $empId,
                'create_cctv_quotation',
                'cctv_quotations',
                (int) $newId,
                "CCTV Quotation {$estimateNo} | Customer:{$customerId} | Total:₹".number_format($totalSelling, 2)." | Margin:{$marginPct}%"
            );

            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            report($e);

            return redirect()->back()->withInput()->with('error', 'Could not save quotation. Please try again.');
        }

        return redirect()
            ->to(route('cctv-quotations.show', ['quotation' => $newId]).'?new=1')
            ->with('status', 'Quotation saved.');
    }

    public function show(Request $request, int $quotation): Response
    {
        if (! Schema::hasTable('gc_cctv_quotations')) {
            abort(404);
        }

        $select = [
            'q.*',
            'c.name as customer_name',
            'c.mobile as customer_mobile',
            'c.area as customer_area',
            'j.job_number',
            'j.service_type',
        ];

        $rowQuery = DB::table('gc_cctv_quotations as q')
            ->leftJoin('customers as c', 'c.id', '=', 'q.customer_id')
            ->leftJoin('jobs as j', 'j.id', '=', 'q.job_id')
            ->where('q.id', $quotation);

        if (Schema::hasTable('employees') && Schema::hasColumn('gc_cctv_quotations', 'created_by')) {
            $rowQuery->leftJoin('employees as e', 'e.id', '=', 'q.created_by');
            $select[] = 'e.name as created_by_name';
        }

        $row = $rowQuery->select($select)->first();

        if ($row === null) {
            abort(404);
        }

        $user = $request->user();
        $role = strtolower((string) ($user->role ?? ''));
        if ($role === 'employee' && (int) $row->created_by !== (int) $user->id) {
            abort(403);
        }

        $items = DB::table('gc_cctv_quotation_items')
            ->where('quotation_id', $quotation)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $companyName = 'SST Greenchip Solutions';
        if (Schema::hasTable('company_settings')) {
            $cn = DB::table('company_settings')->where('setting_key', 'company_name')->value('setting_value');
            if (is_string($cn) && trim($cn) !== '') {
                $companyName = html_entity_decode(trim($cn), ENT_QUOTES, 'UTF-8');
            }
        }

        $jobId = isset($row->job_id) ? (int) $row->job_id : 0;
        $custId = (int) ($row->customer_id ?? 0);
        $invoiceCreateUrl = route('invoices.create', array_filter([
            'job_id' => $jobId > 0 ? $jobId : null,
            'customer_id' => $custId > 0 ? $custId : null,
        ]));

        return Inertia::render('Cctv/Show', [
            'q' => json_decode(json_encode($row, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR),
            'items' => $items->map(fn ($r) => (array) $r)->values()->all(),
            'shareUrl' => CctvQuotationPdfToken::shareUrl((int) $row->id),
            'companyNameForWa' => $companyName,
            'invoiceCreateUrl' => $invoiceCreateUrl,
            'isNew' => $request->boolean('new'),
            'breadcrumbRoot' => $this->breadcrumbRoot(),
            'routes' => [
                'index' => route('cctv-quotations.index'),
                'crmCustomer' => $custId > 0 ? route('crm.customers.show', $custId) : null,
            ],
        ]);
    }

    /**
     * Live preview: same MarginEngine + camera add-ons as {@see store()}, JSON for the create form.
     */
    public function preview(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'target_profit' => 'nullable|numeric|min:0|max:100',
            'items' => 'required|array|min:1',
            'items.*.name' => 'required|string|max:512',
            'items.*.qty' => 'required|numeric|min:0.01',
            'items.*.vendor_price' => 'required|numeric|min:0.01',
        ]);

        $targetProfit = max(0.0, min(100.0, (float) ($validated['target_profit'] ?? 20)));
        $items = [];
        foreach ($validated['items'] as $row) {
            $items[] = [
                'name' => trim((string) $row['name']),
                'qty' => (float) $row['qty'],
                'vendor_price' => (float) $row['vendor_price'],
            ];
        }

        try {
            $engineResult = $this->engine->distribute($items, $targetProfit);
        } catch (\Throwable $e) {
            return ApiResponse::error($e->getMessage(), 422);
        }

        $equipmentLines = $engineResult['items'];
        $packed = $this->applyCameraInstallAddons($engineResult);
        $result = $packed['result'];

        $totalCost = $result['vendor_total'];
        $totalSelling = round((float) $result['final_total'], 2);
        $marginPct = $totalCost > 0
            ? round((($totalSelling - $totalCost) / $totalCost) * 100, 2)
            : round((float) $result['achieved_pct'], 2);

        $lines = [];
        foreach ($equipmentLines as $row) {
            $lines[] = [
                'name' => (string) $row['name'],
                'selling_price' => (float) $row['selling_price'],
                'floor' => (float) $row['floor'],
                'ceiling' => (float) $row['ceiling'],
                'market_price' => (float) $row['market_price'],
                'margin_pct' => (float) $row['margin_pct'],
                'hist_avg' => $row['hist_avg'],
                'hist_count' => (int) ($row['hist_count'] ?? 0),
                'price_source' => (string) ($row['price_source'] ?? 'rule_based'),
            ];
        }

        return ApiResponse::success([
            'lines' => $lines,
            'addon' => $packed['addon'],
            'vendor_total' => round((float) $result['vendor_total'], 2),
            'final_total' => $totalSelling,
            'profit_amount' => round((float) $result['profit_amount'], 2),
            'engine_achieved_pct' => round((float) $engineResult['achieved_pct'], 2),
            'margin_pct' => $marginPct,
            'iterations' => (int) ($result['iterations'] ?? 0),
        ], 'Preview ready.');
    }

    /**
     * @param  array<string, mixed>  $result  Output of {@see MarginEngine::distribute()}
     * @return array{result: array<string, mixed>, addon: array{install: float, config: float, camera_count: float}|null}
     */
    private function applyCameraInstallAddons(array $result): array
    {
        $cameraCount = 0.0;
        foreach ($result['items'] as $item) {
            if (stripos((string) $item['name'], 'camera') !== false) {
                $cameraCount += (float) $item['qty'];
            }
        }

        if ($cameraCount <= 0) {
            return ['result' => $result, 'addon' => null];
        }

        $installPrice = $cameraCount * 250;
        $configPrice = 800 + ($cameraCount * 250);

        $result['items'][] = [
            'name' => 'Camera Installation',
            'qty' => 1,
            'vendor_price' => 0.0,
            'selling_price' => $installPrice,
            'line_total' => $installPrice,
            'margin_pct' => 0.0,
            'market_price' => null,
            'hist_avg' => null,
            'price_source' => 'fixed',
        ];
        $result['items'][] = [
            'name' => 'Configuration, Orientation and Testing',
            'qty' => 1,
            'vendor_price' => 0.0,
            'selling_price' => $configPrice,
            'line_total' => $configPrice,
            'margin_pct' => 0.0,
            'market_price' => null,
            'hist_avg' => null,
            'price_source' => 'fixed',
        ];
        $result['final_total'] += ($installPrice + $configPrice);
        $result['profit_amount'] += ($installPrice + $configPrice);

        return [
            'result' => $result,
            'addon' => [
                'install' => $installPrice,
                'config' => $configPrice,
                'camera_count' => $cameraCount,
            ],
        ];
    }

    private function resolveGcDivisionId(): int
    {
        if (! Schema::hasTable('divisions')) {
            return 1;
        }

        $id = DB::table('divisions')->where('short_code', 'GC')->value('id');

        return $id !== null ? (int) $id : 1;
    }

    private function loadPreJob(int $jobId): ?object
    {
        $q = DB::table('jobs as j')
            ->leftJoin('customers as c', 'c.id', '=', 'j.customer_id')
            ->leftJoin('divisions as d', 'd.id', '=', 'j.division_id')
            ->where('j.id', $jobId)
            ->select([
                'j.*',
                'c.name as customer_name',
                'c.mobile',
                'c.area',
                'd.short_code',
                'd.name as division_name',
                'd.id as div_id',
            ]);

        return $q->first();
    }

    private function loadPreCustomer(int $customerId): ?object
    {
        $q = DB::table('customers')->where('id', $customerId);
        if (Schema::hasColumn('customers', 'status')) {
            $q->where('status', 'active');
        }

        return $q->select(['id', 'name', 'mobile', 'area', 'division_id'])->first();
    }

    private function customerExistsActive(int $customerId): bool
    {
        if (! Schema::hasTable('customers')) {
            return false;
        }
        $q = DB::table('customers')->where('id', $customerId);
        if (Schema::hasColumn('customers', 'status')) {
            $q->where('status', 'active');
        }

        return $q->exists();
    }

    private function jobMatchesCustomer(int $jobId, int $customerId): bool
    {
        if (! Schema::hasTable('jobs')) {
            return false;
        }

        return DB::table('jobs')
            ->where('id', $jobId)
            ->where('customer_id', $customerId)
            ->exists();
    }

    private function logActivity(Request $request, int $employeeId, string $action, string $module, int $recordId, string $details): void
    {
        if (! Schema::hasTable('activity_log')) {
            return;
        }

        $payload = [
            'employee_id' => $employeeId,
            'action' => $action,
            'module' => $module,
            'record_id' => $recordId,
            'details' => $details,
            'ip_address' => $request->ip(),
        ];
        if (Schema::hasColumn('activity_log', 'created_at')) {
            $payload['created_at'] = now();
        }

        try {
            DB::table('activity_log')->insert($payload);
        } catch (\Throwable) {
            //
        }
    }

    private function breadcrumbRoot(): string
    {
        $role = strtolower((string) (auth()->user()->role ?? ''));

        return match ($role) {
            'admin' => route('admin.dashboard'),
            'accountant' => route('accountant.dashboard'),
            default => route('employee.dashboard'),
        };
    }

    private function mobileNavActive(): string
    {
        return 'dashboard';
    }
}
