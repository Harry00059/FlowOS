<?php

declare(strict_types=1);

namespace App\Services;

use App\Contracts\CreatesJobs;
use App\Models\Employee;
use App\Support\AdminSidebarNav;
use App\Support\EmployeeDashboard;
use App\Support\EmployeeSidebarNav;
use App\Support\InertiaProps;
use App\Support\VoiceAccess;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class JobService
{
    private const PER_PAGE = 20;

    /** @var list<string> */
    private const SORTS = ['newest', 'oldest', 'status', 'priority'];

    /** @var list<string> */
    private const ALLOWED_DIV_CODES = ['GC', 'CP', 'DC', 'AU'];

    /** @var list<string> */
    private const NOTE_TYPES = ['customer', 'parts', 'followup', 'payment', 'access'];

    /** @var list<string> */
    private const PAYMENT_MODES = ['pending', 'cash', 'gpay', 'gpay_sir', 'neft', 'n_a', 'credit'];

    /**
     * Service type suggestions per division (legacy add.php).
     *
     * @var array<string, list<string>>
     */
    private const SERVICE_TYPES = [
        'GC' => ['CCTV Installation', 'CCTV Service', 'Computer Repair',
            'Computer Sales', 'IT Service', 'Networking',
            'Software Installation', 'AMC Visit', 'Walk-in Service'],
        'CP' => ['Wedding Cards', 'Visiting Cards', 'Bulk Printing',
            'Design Work', 'Banner Printing', 'ID Cards'],
        'DC' => ['Xerox', 'Print', 'Color Print', 'Scan', 'Lamination',
            'Binding', 'Photo Print', 'DTP Work'],
        'AU' => ['Smart Home', 'IoT Installation', 'Access Control',
            'Automation Service'],
    ];

    /**
     * Target for new job flow (replaces jobs/add.php). Query parameters are preserved for deep links.
     */
    public function employeeCreatePage(Request $request): InertiaResponse|RedirectResponse
    {
        $prefillCustomerId = null;
        $cid = $request->query('customer_id', $request->query('customer'));
        if ($cid !== null && $cid !== '' && ctype_digit((string) $cid)) {
            $prefillCustomerId = (int) $cid;
        }

        /** @var Employee|null $employee */
        $employee = $request->user();
        $empId = $employee instanceof Employee ? (int) $employee->id : 0;

        $nextJobId = max(0, (int) $request->query('job_id', 0));
        $nextStep = (int) $request->query('next_step', 0);
        $showFlowModal = false;
        $flowType = '';
        $flowModalJobId = 0;

        if ($nextJobId > 0 && $nextStep === 1 && Schema::hasTable('jobs')) {
            $row = DB::table('jobs as j')
                ->join('divisions as d', 'd.id', '=', 'j.division_id')
                ->where('j.id', $nextJobId)
                ->where(function ($inner) use ($empId): void {
                    $inner->where('j.assigned_to', $empId)->orWhere('j.created_by', $empId);
                })
                ->select(['j.id', 'j.service_type', 'd.short_code'])
                ->first();

            if ($row !== null) {
                $sc = strtoupper(trim((string) ($row->short_code ?? '')));
                $st = (string) ($row->service_type ?? '');
                if ($sc === 'GC' && in_array($st, ['CCTV Installation', 'CCTV Service'], true)) {
                    $showFlowModal = true;
                    $flowType = 'gc_cctv';
                    $flowModalJobId = $nextJobId;
                } elseif ($sc === 'CP') {
                    $showFlowModal = true;
                    $flowType = 'cp';
                    $flowModalJobId = $nextJobId;
                } else {
                    return redirect()->to(route('employee.jobs.show', $nextJobId).'?new=1');
                }
            }
        }

        $preCustomer = null;
        if ($prefillCustomerId !== null && $prefillCustomerId > 0 && Schema::hasTable('customers')) {
            $preCustomer = DB::table('customers')
                ->where('id', $prefillCustomerId)
                ->select(['id', 'name', 'mobile', 'area', 'division_id'])
                ->first();
        }

        $stickyCustomer = null;
        $oldCid = $request->old('customer_id');
        if ($oldCid !== null && (int) $oldCid > 0 && $preCustomer === null && Schema::hasTable('customers')) {
            $stickyCustomer = DB::table('customers')
                ->where('id', (int) $oldCid)
                ->select(['id', 'name', 'mobile', 'area', 'division_id'])
                ->first();
        }

        $cloneFromId = max(0, (int) $request->query('clone_from', 0));
        $cloneJob = null;
        if ($cloneFromId > 0 && $prefillCustomerId !== null && $prefillCustomerId > 0 && Schema::hasTable('jobs')) {
            $cloneJob = DB::table('jobs')
                ->where('id', $cloneFromId)
                ->where('customer_id', $prefillCustomerId)
                ->select([
                    'service_type', 'description', 'division_id', 'priority', 'payment_mode',
                    'purchase_cost', 'total_amount',
                ])
                ->first();
        }

        $divisions = collect();
        if (Schema::hasTable('divisions')) {
            $q = DB::table('divisions')->select(['id', 'name', 'short_code'])->orderBy('name');
            if (Schema::hasColumn('divisions', 'status')) {
                $q->where('status', 'active');
            }
            $divisions = $q->get();
        }

        $empDivCodes = $this->employeeDivisionCodes($employee);
        $divisions = $divisions->filter(function ($div) use ($empDivCodes): bool {
            $code = strtoupper(trim((string) ($div->short_code ?? '')));

            return $code === '' || in_array($code, $empDivCodes, true);
        })->values();

        $errBag = $request->session()->get('errors');
        $formOnStepTwo = is_object($errBag) && method_exists($errBag, 'any') && $errBag->any();

        $pre = $preCustomer;
        $sticky = $stickyCustomer;
        $clone = $cloneJob;

        $oldCust = $request->old('customer_id');
        $prefCustomerId = $oldCust !== null ? (int) $oldCust : ($prefillCustomerId ?? null);
        $lockedCustomer = $pre !== null && (int) ($pre->id ?? 0) === (int) ($prefillCustomerId ?? 0);

        $selDiv = (int) $request->old('division_id', 0);
        if ($selDiv === 0 && $clone) {
            $selDiv = (int) ($clone->division_id ?? 0);
        }
        if ($selDiv === 0 && $pre && isset($pre->division_id)) {
            $selDiv = (int) $pre->division_id;
        }

        $pfPriority = (string) $request->old('priority', $clone ? (string) ($clone->priority ?? 'normal') : 'normal');
        if (! in_array($pfPriority, ['normal', 'high', 'urgent'], true)) {
            $pfPriority = 'normal';
        }

        $pfService = (string) $request->old('service_type', $clone ? (string) ($clone->service_type ?? '') : '');
        $pfDesc = (string) $request->old('description', $clone ? (string) ($clone->description ?? '') : '');
        $pfPurchase = (string) $request->old('purchase_cost', $clone ? (string) ($clone->purchase_cost ?? '') : '');
        $pfTotal = (string) $request->old('total_amount', $clone ? (string) ($clone->total_amount ?? '') : '');
        $pfPayment = (string) $request->old('payment_mode', $clone ? (string) ($clone->payment_mode ?? 'pending') : 'pending');
        $pfAdvance = $request->old('advance_paid');
        $pfAdvanceStr = $pfAdvance !== null ? (string) $pfAdvance : '';

        $assignVal = (int) $request->old('assigned_to', auth()->id());

        $fallbackCustId = 0;
        if ($pre) {
            $fallbackCustId = (int) $pre->id;
        } elseif ($sticky) {
            $fallbackCustId = (int) $sticky->id;
        }
        $pickedId = (int) $request->old('customer_id', $fallbackCustId);
        $pickedName = $lockedCustomer && $pre ? (string) ($pre->name ?? '') : ($sticky ? (string) ($sticky->name ?? '') : '');
        $pickedSub = '';
        if ($lockedCustomer && $pre) {
            $pickedSub = trim((string) ($pre->mobile ?? '').(isset($pre->area) && $pre->area !== '' ? ' · '.(string) $pre->area : ''));
        } elseif ($sticky) {
            $pickedSub = trim((string) ($sticky->mobile ?? '').(isset($sticky->area) && $sticky->area !== '' ? ' · '.(string) $sticky->area : ''));
        }
        $customerPickedInit = $lockedCustomer || ($sticky !== null);

        $flowModalActions = [];
        $flowModalSkipUrl = '';
        if ($showFlowModal && $flowModalJobId > 0) {
            $flowModalSkipUrl = route('employee.jobs.show', $flowModalJobId);
            if ($flowType === 'gc_cctv') {
                $flowModalActions = [
                    ['href' => route('cctv-quotations.create', ['job_id' => $flowModalJobId]), 'label' => 'CCTV quotation', 'emoji' => '📋'],
                    ['href' => route('invoices.create', ['job_id' => $flowModalJobId]), 'label' => 'Invoice (sales / service)', 'emoji' => '🧾'],
                ];
            } elseif ($flowType === 'cp') {
                $flowModalActions = [
                    ['href' => route('invoices.cp.create', ['job_id' => $flowModalJobId]), 'label' => 'Wedding card (CP)', 'emoji' => '💒'],
                    ['href' => route('invoices.create', ['job_id' => $flowModalJobId]), 'label' => 'Other orders', 'emoji' => '🧾'],
                ];
            }
        }

        $errors = [];
        if (is_object($errBag) && method_exists($errBag, 'all')) {
            $errors = $errBag->all();
        }

        $payload = [
            'hasJobsTable' => Schema::hasTable('jobs'),
            'canUseVoice' => $employee instanceof Employee ? VoiceAccess::forUser($employee) : false,
            'formOnStepTwo' => $formOnStepTwo,
            'showFlowModal' => $showFlowModal,
            'flowType' => $flowType,
            'flowModalJobId' => $flowModalJobId,
            'flowModalActions' => $flowModalActions,
            'flowModalSkipUrl' => $flowModalSkipUrl,
            'scrollAi' => $request->query('ai') === '1',
            'customerSearchUrl' => route('customers.search'),
            'voiceTranscribeUrl' => route('employee.ai.voice-transcribe'),
            'aiJobDescriptionUrl' => route('employee.ai.job-description'),
            'newCustomerUrl' => route('employee.customers.create'),
            'jobsStoreUrl' => route('employee.jobs.store'),
            'employeeDashboardUrl' => route('employee.dashboard'),
            'employeeJobsIndexUrl' => route('employee.jobs.index'),
            'employeeJobsCreateUrl' => route('employee.jobs.create'),
            'prefillCustomerId' => $prefillCustomerId,
            'preCustomer' => $preCustomer,
            'stickyCustomer' => $stickyCustomer,
            'cloneJob' => $cloneJob,
            'divisions' => $divisions,
            'serviceTypes' => self::SERVICE_TYPES,
            'assignVal' => $assignVal,
            'lockedCustomer' => $lockedCustomer,
            'initialCustomerId' => $pickedId,
            'initialCustomerName' => $pickedName,
            'initialCustomerSub' => $pickedSub,
            'customerPicked' => $customerPickedInit,
            'initialPriority' => $pfPriority,
            'pfService' => $pfService,
            'pfDesc' => $pfDesc,
            'pfPurchase' => $pfPurchase,
            'pfTotal' => $pfTotal,
            'pfPayment' => $pfPayment,
            'pfAdvanceStr' => $pfAdvanceStr,
            'selDiv' => $selDiv,
            'errors' => $errors,
        ];

        return Inertia::render('Employee/Jobs/Create', InertiaProps::encode($payload));
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    public function employeeStore(Request $request, array $validated, CreatesJobs $jobs): RedirectResponse
    {
        /** @var Employee|null $user */
        $user = $request->user();
        if (! $user instanceof Employee) {
            abort(403);
        }

        if (! Schema::hasTable('jobs')) {
            return redirect()->route('employee.jobs.create')->with('error', 'Jobs are not available yet.');
        }

        $empDivCodes = $this->employeeDivisionCodes($user);
        $divOk = DB::table('divisions')->where('id', (int) $validated['division_id'])->first();
        if ($divOk === null) {
            return back()->withInput()->withErrors(['division_id' => 'Invalid division.']);
        }
        $divCode = strtoupper(trim((string) ($divOk->short_code ?? '')));
        if ($divCode !== '' && ! in_array($divCode, $empDivCodes, true)) {
            return back()->withInput()->withErrors(['division_id' => 'You cannot create jobs in this division.']);
        }

        $cust = DB::table('customers')->where('id', (int) $validated['customer_id'])->first();
        if ($cust === null) {
            return back()->withInput()->withErrors(['customer_id' => 'Customer not found.']);
        }

        if (Schema::hasColumn('customers', 'status') && isset($cust->status) && (string) $cust->status !== 'active') {
            return back()->withInput()->withErrors(['customer_id' => 'Customer must be active.']);
        }

        if (empty($validated['assigned_to']) || (int) $validated['assigned_to'] <= 0) {
            $validated['assigned_to'] = (int) $user->id;
        }

        try {
            $result = $jobs->create($request, (int) $user->id, $validated);
        } catch (\InvalidArgumentException $e) {
            return back()->withInput()->withErrors(['division_id' => $e->getMessage()]);
        } catch (\Throwable) {
            return back()->withInput()->withErrors(['service_type' => 'Could not create the job. Please try again.']);
        }

        if ($result['show_post_create_modal']) {
            return redirect()->route('employee.jobs.create', [
                'job_id' => $result['id'],
                'next_step' => 1,
            ]);
        }

        return redirect()->to(route('employee.jobs.show', $result['id']).'?new=1');
    }

    /**
     * @return list<string>
     */
    private function employeeDivisionCodes(?Employee $e): array
    {
        if (! $e) {
            return self::ALLOWED_DIV_CODES;
        }
        $raw = trim((string) ($e->divisions ?? ''));
        if ($raw === '') {
            return self::ALLOWED_DIV_CODES;
        }
        $parts = array_map('trim', explode(',', $raw));
        $out = [];
        foreach ($parts as $p) {
            $u = strtoupper($p);
            if ($u !== '' && in_array($u, self::ALLOWED_DIV_CODES, true)) {
                $out[] = $u;
            }
        }

        return $out !== [] ? $out : self::ALLOWED_DIV_CODES;
    }

    /**
     * @return array<string, mixed>
     */
    public function employeeIndexPayload(Request $request): array
    {
        $adminNav = EmployeeSidebarNav::items('jobs');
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

        if (! Schema::hasTable('jobs')) {
            return $this->emptyPayload($request, $adminNav, $hasMultipleCreate, $canCctv, $canWedding, $canOtherPrinting, $canNormalInvoice, $canQuickBill);
        }

        $search = trim((string) $request->query('q', ''));
        $status = trim((string) $request->query('status', ''));
        $division = strtoupper(trim((string) $request->query('div', '')));
        $noteType = $this->whitelistNoteType($request->query('note_type'));
        $sort = $this->whitelistSort($request->query('sort'));
        $page = max(1, (int) $request->query('page', 1));

        $divMap = $this->divisionCodeToId();

        try {
            $query = DB::table('jobs as j')
                ->leftJoin('customers as c', 'c.id', '=', 'j.customer_id')
                ->leftJoin('divisions as d', 'd.id', '=', 'j.division_id')
                ->where(function ($inner) use ($empId): void {
                    $inner->where('j.assigned_to', $empId)->orWhere('j.created_by', $empId);
                });

            if (Schema::hasTable('job_notes')) {
                $notesSub = DB::table('job_notes')
                    ->selectRaw("job_id,
                    SUM(note_type = 'parts' AND is_resolved = 0) AS parts,
                    SUM(note_type = 'payment' AND is_resolved = 0) AS payment,
                    SUM(note_type = 'followup' AND is_resolved = 0) AS followup")
                    ->groupBy('job_id');
                $query->leftJoinSub($notesSub, 'notes', function ($join): void {
                    $join->on('notes.job_id', '=', 'j.id');
                });
            }

            if ($search !== '') {
                if (preg_match('/^(GC|CP|DC|AU)-/i', $search) === 1) {
                    $query->where('j.job_number', strtoupper($search));
                } else {
                    $like = '%'.$search.'%';
                    $query->where(function ($q) use ($like): void {
                        $q->where('j.job_number', 'like', $like)
                            ->orWhere('c.name', 'like', $like)
                            ->orWhere('j.service_type', 'like', $like);
                    });
                }
            }

            if ($status !== '' && in_array($status, sst_job_allowed_statuses(), true)) {
                $query->where('j.status', $status);
            }

            if ($division !== '' && in_array($division, self::ALLOWED_DIV_CODES, true) && isset($divMap[$division])) {
                $query->where('j.division_id', $divMap[$division]);
            }

            if ($noteType !== '' && Schema::hasTable('job_notes')) {
                $query->whereExists(function ($q) use ($noteType): void {
                    $q->selectRaw('1')
                        ->from('job_notes as jn')
                        ->whereColumn('jn.job_id', 'j.id')
                        ->where('jn.note_type', $noteType)
                        ->where('jn.is_resolved', 0);
                });
            }

            $total = (clone $query)->count('j.id');

            $totalPages = max(1, (int) ceil($total / self::PER_PAGE));
            $page = min($page, $totalPages);
            $offset = ($page - 1) * self::PER_PAGE;

            if (Schema::hasTable('job_notes')) {
                $query->select([
                    'j.*',
                    'c.name as customer_name',
                    'c.mobile',
                    'c.area',
                    'd.short_code',
                    'd.name as division_name',
                    DB::raw('COALESCE(notes.parts, 0) AS parts'),
                    DB::raw('COALESCE(notes.payment, 0) AS payment'),
                    DB::raw('COALESCE(notes.followup, 0) AS followup'),
                ]);
            } else {
                $query->select([
                    'j.*',
                    'c.name as customer_name',
                    'c.mobile',
                    'c.area',
                    'd.short_code',
                    'd.name as division_name',
                ]);
            }

            match ($sort) {
                'oldest' => $query->orderBy('j.created_at')->orderBy('j.id'),
                'status' => $query->orderByRaw(
                    'FIELD(j.status, "Pending", "In Progress", "On Hold", "Completed", "Delivered", "Cancelled")'
                ),
                'priority' => $query->orderByRaw('FIELD(j.priority, "urgent", "high", "normal", "low")'),
                default => $query->orderByDesc('j.created_at')->orderByDesc('j.id'),
            };

            /** @var Collection<int, object> $jobs */
            $jobs = $query->offset($offset)->limit(self::PER_PAGE)->get();
            $this->decorateEmployeeJobsIndexRows($jobs);

            $paginator = new LengthAwarePaginator(
                $jobs,
                $total,
                self::PER_PAGE,
                $page,
                [
                    'path' => $request->url(),
                    'pageName' => 'page',
                    'query' => $request->query(),
                ]
            );

            $stats = $this->loadMyJobStats($empId);

            $noteTypeLabels = [
                'customer' => 'Customer notes',
                'parts' => 'Parts notes',
                'followup' => 'Follow-up notes',
                'payment' => 'Payment notes',
                'access' => 'Access notes',
            ];

            $panelId = max(0, (int) $request->query('panel', 0));
            $panelJob = $panelId > 0 ? $this->briefJobForPanel($panelId, $empId) : null;

            $stubId = 999_999_999;

            return array_merge([
                'shellNav' => $adminNav,
                'paginator' => $paginator->toArray(),
                'jobs' => $jobs->map(fn ($j) => (array) json_decode(json_encode($j), true))->values()->all(),
                'total' => $total,
                'stats' => $stats,
                'search' => $search,
                'status' => $status,
                'division' => $division,
                'noteType' => $noteType,
                'sort' => $sort,
                'allowedStatuses' => sst_job_allowed_statuses(),
                'noteTypeLabels' => $noteTypeLabels,
                'hasMultipleCreate' => $hasMultipleCreate,
                'canQuickBill' => $canQuickBill,
                'canCctv' => $canCctv,
                'canWedding' => $canWedding,
                'canOtherPrinting' => $canOtherPrinting,
                'canNormalInvoice' => $canNormalInvoice,
                'mobileNavActive' => 'jobs',
                'panelJobId' => $panelId,
                'panelJob' => $panelJob,
                'jobShowUrlTpl' => str_replace((string) $stubId, '__ID__', route('employee.jobs.show', ['job' => $stubId])),
                'features' => [
                    'jobs_enabled' => true,
                    'has_approved_at' => Schema::hasColumn('jobs', 'approved_at'),
                ],
            ], $this->employeeJobsIndexPresentation($stats, $total, $search, $status, $division, $noteType, $noteTypeLabels, $paginator));
        } catch (\Throwable $e) {
            Log::warning('flowos.execution_issue', [
                'context' => 'JobService::employeeIndexPayload',
                'error' => $e->getMessage(),
                'exception' => $e::class,
            ]);

            return $this->emptyPayload($request, $adminNav, $hasMultipleCreate, $canCctv, $canWedding, $canOtherPrinting, $canNormalInvoice, $canQuickBill);
        }
    }

    /**
     * Minimal job row for slide-over preview (same ownership rules as index).
     *
     * @return array<string, mixed>|null
     */
    private function briefJobForPanel(int $jobId, int $empId): ?array
    {
        if (! Schema::hasTable('jobs')) {
            return null;
        }

        $row = DB::table('jobs as j')
            ->leftJoin('customers as c', 'c.id', '=', 'j.customer_id')
            ->leftJoin('divisions as d', 'd.id', '=', 'j.division_id')
            ->where('j.id', $jobId)
            ->where(function ($inner) use ($empId): void {
                $inner->where('j.assigned_to', $empId)->orWhere('j.created_by', $empId);
            })
            ->select([
                'j.id',
                'j.job_number',
                'j.status',
                'j.priority',
                'j.service_type',
                'j.total_amount',
                'c.name as customer_name',
                'c.mobile',
                'd.short_code',
            ])
            ->first();

        if ($row === null) {
            return null;
        }

        return (array) json_decode(json_encode($row), true);
    }

    /**
     * @param  array<string, string>  $noteTypeLabels
     * @return array<string, mixed>
     */
    private function employeeJobsIndexPresentation(
        array $stats,
        int $total,
        string $search,
        string $status,
        string $division,
        string $noteType,
        array $noteTypeLabels,
        LengthAwarePaginator $paginator,
    ): array {
        return [
            'pageHeadingSubtitle' => $stats['total'].' total · '.$stats['pending'].' pending',
            'employeeJobsIndexUrl' => route('employee.jobs.index'),
            'employeeJobsCreateUrl' => route('employee.jobs.create'),
            'invoicesQuickBillUrl' => route('invoices.quick-bill'),
            'cctvQuotationsCreateUrl' => route('cctv-quotations.create'),
            'jobsIndexToolbarText' => $this->employeeJobsIndexToolbarLine($total, $noteType, $noteTypeLabels, $search, $status, $division),
            'showClearFiltersLink' => $search !== '' || $status !== '' || $division !== '' || $noteType !== '',
            'jobsListEmptyFiltered' => $search !== '' || $status !== '' || $division !== '' || $noteType !== '',
            'paginationPageNumbers' => $this->paginationWindowPages($paginator),
            'paginationCurrentPage' => $paginator->currentPage(),
        ];
    }

    /**
     * @param  array<string, string>  $noteTypeLabels
     */
    private function employeeJobsIndexToolbarLine(
        int $total,
        string $noteType,
        array $noteTypeLabels,
        string $search,
        string $status,
        string $division,
    ): string {
        if ($noteType !== '') {
            $label = $noteTypeLabels[$noteType] ?? $noteType;

            return 'Jobs with '.$label.': '.$total;
        }
        if ($search !== '' || $status !== '' || $division !== '') {
            return 'Showing '.$total.' result'.($total === 1 ? '' : 's');
        }

        return 'My '.$total.' job'.($total === 1 ? '' : 's');
    }

    /**
     * @return list<int>
     */
    private function paginationWindowPages(LengthAwarePaginator $paginator): array
    {
        if (! $paginator->hasPages()) {
            return [];
        }
        $cur = $paginator->currentPage();
        $last = $paginator->lastPage();
        $from = max(1, $cur - 2);
        $to = min($last, $cur + 2);

        return range($from, $to);
    }

    /**
     * @param  Collection<int, object>  $jobs
     */
    private function decorateEmployeeJobsIndexRows(Collection $jobs): void
    {
        foreach ($jobs as $j) {
            $ts = ! empty($j->start_time) ? $j->start_time : $j->created_at;
            $j->ui_date_display = Carbon::parse($ts)->format('d M Y · h:i A');
            $j->ui_show_url = route('employee.jobs.show', $j->id);
            $j->ui_customer_url = ! empty($j->customer_id) ? route('crm.customers.show', $j->customer_id) : null;
            $pri = EmployeeDashboard::priorityCell($j->priority ?? 'normal');
            $j->ui_priority_class = $pri['class'];
            $j->ui_priority_label = $pri['label'];
            $j->ui_status_badge_classes = EmployeeDashboard::statusBadgeClasses($j->status ?? '');
            $j->ui_division_badge_classes = EmployeeDashboard::divisionBadgeClasses($j->short_code ?? '');
            $j->ui_status_has_pulse = EmployeeDashboard::statusHasPulse($j->status ?? '');
            $desc = (string) ($j->description ?? '');
            $j->ui_description_preview = $desc !== '' ? Str::limit($desc, 35) : null;
            $amt = (float) ($j->total_amount ?? 0);
            $j->ui_amount_display = $amt > 0 ? '₹'.number_format($amt, 2) : null;
        }
    }

    /**
     * @return array{total: int, pending: int, in_progress: int, on_hold: int, completed: int, delivered: int, overdue: int}
     */
    private function loadMyJobStats(int $empId): array
    {
        $row = DB::table('jobs')
            ->where(function ($q) use ($empId): void {
                $q->where('assigned_to', $empId)->orWhere('created_by', $empId);
            })
            ->selectRaw("
                COUNT(*) AS total,
                SUM(status = 'Pending') AS pending,
                SUM(status = 'In Progress') AS in_progress,
                SUM(status = 'On Hold') AS on_hold,
                SUM(status = 'Completed') AS completed,
                SUM(status = 'Delivered') AS delivered,
                SUM(status NOT IN ('Completed','Delivered','Cancelled') AND updated_at < DATE_SUB(NOW(), INTERVAL 7 DAY)) AS overdue
            ")
            ->first();

        return [
            'total' => (int) ($row->total ?? 0),
            'pending' => (int) ($row->pending ?? 0),
            'in_progress' => (int) ($row->in_progress ?? 0),
            'on_hold' => (int) ($row->on_hold ?? 0),
            'completed' => (int) ($row->completed ?? 0),
            'delivered' => (int) ($row->delivered ?? 0),
            'overdue' => (int) ($row->overdue ?? 0),
        ];
    }

    /**
     * @return array<string, int> Uppercase division code => id
     */
    private function divisionCodeToId(): array
    {
        if (! Schema::hasTable('divisions')) {
            return [];
        }

        $rows = DB::table('divisions')->select(['id', 'short_code'])->get();
        $map = [];
        foreach ($rows as $r) {
            $code = strtoupper(trim((string) $r->short_code));
            if ($code !== '') {
                $map[$code] = (int) $r->id;
            }
        }

        return $map;
    }

    /**
     * @return array<string, mixed>
     */
    private function emptyPayload(
        Request $request,
        array $adminNav,
        bool $hasMultipleCreate,
        bool $canCctv,
        bool $canWedding,
        bool $canOtherPrinting,
        bool $canNormalInvoice,
        bool $canQuickBill,
    ): array {
        $paginator = new LengthAwarePaginator(
            collect(),
            0,
            self::PER_PAGE,
            1,
            [
                'path' => $request->url(),
                'pageName' => 'page',
                'query' => $request->query(),
            ]
        );

        $stats = [
            'total' => 0,
            'pending' => 0,
            'in_progress' => 0,
            'on_hold' => 0,
            'completed' => 0,
            'delivered' => 0,
            'overdue' => 0,
        ];

        $noteTypeLabels = [
            'customer' => 'Customer notes',
            'parts' => 'Parts notes',
            'followup' => 'Follow-up notes',
            'payment' => 'Payment notes',
            'access' => 'Access notes',
        ];

        $stubId = 999_999_999;

        return array_merge([
            'shellNav' => $adminNav,
            'paginator' => $paginator->toArray(),
            'jobs' => [],
            'total' => 0,
            'stats' => $stats,
            'search' => '',
            'status' => '',
            'division' => '',
            'noteType' => '',
            'sort' => 'newest',
            'allowedStatuses' => sst_job_allowed_statuses(),
            'noteTypeLabels' => $noteTypeLabels,
            'hasMultipleCreate' => $hasMultipleCreate,
            'canQuickBill' => $canQuickBill,
            'canCctv' => $canCctv,
            'canWedding' => $canWedding,
            'canOtherPrinting' => $canOtherPrinting,
            'canNormalInvoice' => $canNormalInvoice,
            'mobileNavActive' => 'jobs',
            'panelJobId' => 0,
            'panelJob' => null,
            'jobShowUrlTpl' => str_replace((string) $stubId, '__ID__', route('employee.jobs.show', ['job' => $stubId])),
            'features' => [
                'jobs_enabled' => false,
                'has_approved_at' => Schema::hasTable('jobs') && Schema::hasColumn('jobs', 'approved_at'),
            ],
        ], $this->employeeJobsIndexPresentation($stats, 0, '', '', '', '', $noteTypeLabels, $paginator));
    }

    private function whitelistSort(mixed $sort): string
    {
        $s = is_string($sort) ? trim($sort) : '';

        return in_array($s, self::SORTS, true) ? $s : 'newest';
    }

    private function whitelistNoteType(mixed $noteType): string
    {
        $n = is_string($noteType) ? trim($noteType) : '';

        return in_array($n, self::NOTE_TYPES, true) ? $n : '';
    }

    // --- Admin jobs list ---

    private const ADMIN_ALLOWED_DIVS = ['GC', 'CP', 'DC', 'AU'];

    /** @var list<string> */
    private const ADMIN_ALLOWED_PRIORITIES = ['urgent', 'high', 'normal', 'low'];

    /**
     * Serializable props for Inertia admin jobs index (same filters/data as Blade).
     *
     * @return array<string, mixed>
     */
    public function adminJobIndexInertiaProps(Request $request): array
    {
        $data = $this->adminJobIndexData($request);
        unset($data['adminNav']);

        /** @var LengthAwarePaginator $paginator */
        $paginator = $data['jobs'];
        $pageArr = $paginator->toArray();
        $pageArr['data'] = array_values(array_map(
            static fn ($row): array => json_decode(json_encode($row), true, 512, JSON_THROW_ON_ERROR),
            $paginator->items()
        ));
        $data['jobs'] = $pageArr;

        $stubJob = 999_999_999;
        $data['jobShowUrlTpl'] = str_replace((string) $stubJob, '__ID__', route('employee.jobs.show', ['job' => $stubJob]));
        $stubCust = 999_999_998;
        $data['customerShowUrlTpl'] = str_replace((string) $stubCust, '__ID__', route('admin.customers.show', ['customer' => $stubCust]));
        $data['jobsIndexPath'] = route('admin.jobs.index', [], false);

        return json_decode(json_encode($data, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);
    }

    /**
     * @return array<string, mixed>
     */
    private function adminJobIndexData(Request $request): array
    {
        $adminNav = AdminSidebarNav::items('jobs');
        $emptyPayload = $this->adminEmptyViewData($adminNav);

        if (! Schema::hasTable('jobs')) {
            return $emptyPayload;
        }

        $search = trim((string) $request->query('q', ''));
        $division = strtoupper(trim((string) $request->query('div', '')));
        $status = trim((string) $request->query('status', ''));
        $priority = strtolower(trim((string) $request->query('priority', $request->query('pri', ''))));
        $sort = $this->adminWhitelistSort($request->query('sort'));
        $page = max(1, (int) $request->query('page', 1));
        $perPage = 25;

        $divMap = $this->adminDivisionCodeToId();

        $query = $this->adminBaseJobsQuery();

        $this->adminApplyFilters($query, $search, $division, $status, $priority, $divMap);

        $stats = $this->adminComputeStats(clone $query);

        $totalAllJobs = (int) DB::table('jobs')->count();
        $stats['total'] = $totalAllJobs;

        $total = (clone $query)->count();
        $totalPages = max(1, (int) ceil($total / $perPage));
        $page = min($page, $totalPages);
        $offset = ($page - 1) * $perPage;

        $listQuery = clone $query;
        $this->adminApplyOrdering($listQuery, $sort);

        $jobs = $listQuery
            ->select([
                'j.*',
                'c.name as customer_name',
                'c.mobile',
                'c.area',
                'd.short_code',
                'd.name as division_name',
                'e.name as assigned_name',
            ])
            ->offset($offset)
            ->limit($perPage)
            ->get();

        $jobsPaginator = new LengthAwarePaginator(
            $jobs,
            $total,
            $perPage,
            $page,
            ['path' => $request->url(), 'pageName' => 'page']
        );
        $jobsPaginator->withQueryString();

        $hasActiveFilters = $search !== '' || $division !== '' || $status !== '' || $priority !== '';

        return [
            'adminNav' => $adminNav,
            'jobs' => $jobsPaginator,
            'search' => $search,
            'division' => $division,
            'status' => $status,
            'priority' => $priority,
            'sort' => $sort,
            'stats' => $stats,
            'hasActiveFilters' => $hasActiveFilters,
            'allowedStatuses' => sst_job_allowed_statuses(),
            'statusCfg' => $this->adminStatusConfig(),
            'priorityCfg' => $this->adminPriorityConfig(),
            'divisionCfg' => $this->adminDivisionConfig(),
            'divisionChips' => $this->adminDivisionChipStyles(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function adminEmptyViewData(array $adminNav): array
    {
        return [
            'adminNav' => $adminNav,
            'jobs' => new LengthAwarePaginator(collect(), 0, 25, 1, [
                'path' => route('admin.jobs.index'),
                'pageName' => 'page',
            ]),
            'search' => '',
            'division' => '',
            'status' => '',
            'priority' => '',
            'sort' => 'newest',
            'stats' => [
                'total' => 0,
                'pending' => 0,
                'in_progress' => 0,
                'on_hold' => 0,
                'completed' => 0,
                'delivered' => 0,
            ],
            'hasActiveFilters' => false,
            'allowedStatuses' => sst_job_allowed_statuses(),
            'statusCfg' => $this->adminStatusConfig(),
            'priorityCfg' => $this->adminPriorityConfig(),
            'divisionCfg' => $this->adminDivisionConfig(),
            'divisionChips' => $this->adminDivisionChipStyles(),
        ];
    }

    private function adminBaseJobsQuery(): Builder
    {
        return DB::table('jobs as j')
            ->leftJoin('customers as c', 'c.id', '=', 'j.customer_id')
            ->leftJoin('divisions as d', 'd.id', '=', 'j.division_id')
            ->leftJoin('employees as e', 'e.id', '=', 'j.assigned_to');
    }

    /**
     * @param  array<string, int>  $divMap
     */
    private function adminApplyFilters(
        Builder $query,
        string $search,
        string $division,
        string $status,
        string $priority,
        array $divMap,
    ): void {
        if ($search !== '') {
            $like = '%'.$search.'%';
            $query->where(function (Builder $q) use ($like) {
                $q->where('j.job_number', 'like', $like)
                    ->orWhere('c.name', 'like', $like)
                    ->orWhere('j.service_type', 'like', $like)
                    ->orWhere('j.description', 'like', $like);
            });
        }

        if ($division !== '' && in_array($division, self::ADMIN_ALLOWED_DIVS, true) && isset($divMap[$division])) {
            $query->where('j.division_id', $divMap[$division]);
        }

        if ($status !== '' && in_array($status, sst_job_allowed_statuses(), true)) {
            $query->where('j.status', $status);
        }

        if ($priority !== '' && in_array($priority, self::ADMIN_ALLOWED_PRIORITIES, true)) {
            $query->where('j.priority', $priority);
        }
    }

    private function adminApplyOrdering(Builder $query, string $sort): void
    {
        match ($sort) {
            'newest' => $query->orderByDesc('j.created_at')->orderByDesc('j.id'),
            'oldest' => $query->orderBy('j.created_at')->orderBy('j.id'),
            'status' => $query->orderByRaw(
                'FIELD(j.status, "Pending", "In Progress", "On Hold", "Completed", "Delivered", "Cancelled")'
            ),
            'priority' => $query->orderByRaw(
                'FIELD(j.priority, "urgent", "high", "normal", "low")'
            ),
            default => $query->orderByDesc('j.created_at')->orderByDesc('j.id'),
        };
    }

    /**
     * @return array{total: int, pending: int|float, in_progress: int|float, on_hold: int|float, completed: int|float, delivered: int|float}
     */
    private function adminComputeStats(Builder $query): array
    {
        $row = $query->selectRaw(
            'COUNT(*) AS total,
            SUM(CASE WHEN j.status = ? THEN 1 ELSE 0 END) AS pending,
            SUM(CASE WHEN j.status = ? THEN 1 ELSE 0 END) AS in_progress,
            SUM(CASE WHEN j.status = ? THEN 1 ELSE 0 END) AS on_hold,
            SUM(CASE WHEN j.status = ? THEN 1 ELSE 0 END) AS completed,
            SUM(CASE WHEN j.status = ? THEN 1 ELSE 0 END) AS delivered',
            ['Pending', 'In Progress', 'On Hold', 'Completed', 'Delivered']
        )->first();

        if ($row === null) {
            return [
                'total' => 0,
                'pending' => 0,
                'in_progress' => 0,
                'on_hold' => 0,
                'completed' => 0,
                'delivered' => 0,
            ];
        }

        return [
            'total' => (int) $row->total,
            'pending' => $row->pending ?? 0,
            'in_progress' => $row->in_progress ?? 0,
            'on_hold' => $row->on_hold ?? 0,
            'completed' => $row->completed ?? 0,
            'delivered' => $row->delivered ?? 0,
        ];
    }

    /**
     * @return array<string, int>
     */
    private function adminDivisionCodeToId(): array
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

    private function adminWhitelistSort(mixed $sort): string
    {
        $s = is_string($sort) ? trim($sort) : '';

        return in_array($s, self::SORTS, true) ? $s : 'newest';
    }

    /**
     * @return array<string, array{color: string, bg: string, pulse: bool}>
     */
    private function adminStatusConfig(): array
    {
        return [
            'Pending' => [
                'color' => '#F59E0B',
                'bg' => 'rgba(245,158,11,.12)',
                'pulse' => true,
                'twBadge' => 'border-amber-500/40 bg-amber-500/15 text-amber-300',
                'twDot' => 'bg-amber-400',
            ],
            'In Progress' => [
                'color' => '#FFEE32',
                'bg' => 'rgba(255,238,50,.12)',
                'pulse' => true,
                'twBadge' => 'border-yellow-400/40 bg-yellow-400/10 text-yellow-200',
                'twDot' => 'bg-yellow-300',
            ],
            'On Hold' => [
                'color' => '#EF4444',
                'bg' => 'rgba(239,68,68,.12)',
                'pulse' => false,
                'twBadge' => 'border-red-500/40 bg-red-500/15 text-red-300',
                'twDot' => 'bg-red-400',
            ],
            'Completed' => [
                'color' => '#10B981',
                'bg' => 'rgba(16,185,129,.12)',
                'pulse' => false,
                'twBadge' => 'border-emerald-500/40 bg-emerald-500/15 text-emerald-300',
                'twDot' => 'bg-emerald-400',
            ],
            'Delivered' => [
                'color' => '#14B8A6',
                'bg' => 'rgba(20,184,166,.12)',
                'pulse' => false,
                'twBadge' => 'border-teal-500/40 bg-teal-500/15 text-teal-300',
                'twDot' => 'bg-teal-400',
            ],
            'Cancelled' => [
                'color' => '#6B7280',
                'bg' => 'rgba(107,114,128,.12)',
                'pulse' => false,
                'twBadge' => 'border-gray-500/50 bg-gray-700/60 text-gray-400',
                'twDot' => 'bg-gray-500',
            ],
        ];
    }

    /**
     * @return array<string, array{color: string, label: string}>
     */
    private function adminPriorityConfig(): array
    {
        return [
            'urgent' => ['color' => '#DC2626', 'label' => '🔴 Urgent', 'tw' => 'text-red-400'],
            'high' => ['color' => '#F59E0B', 'label' => '🟡 High', 'tw' => 'text-amber-400'],
            'normal' => ['color' => '#6B7280', 'label' => 'Normal', 'tw' => 'text-gray-400'],
            'low' => ['color' => '#374151', 'label' => 'Low', 'tw' => 'text-gray-500'],
        ];
    }

    /**
     * @return array<int, array{code: string, color: string}>
     */
    private function adminDivisionConfig(): array
    {
        return [
            1 => [
                'code' => 'GC',
                'color' => '#FFEE32',
                'twBadge' => 'border-yellow-400/45 bg-yellow-400/10 text-yellow-200',
            ],
            2 => [
                'code' => 'CP',
                'color' => '#7C3AED',
                'twBadge' => 'border-violet-500/45 bg-violet-500/10 text-violet-200',
            ],
            3 => [
                'code' => 'DC',
                'color' => '#059669',
                'twBadge' => 'border-emerald-500/45 bg-emerald-500/10 text-emerald-200',
            ],
            4 => [
                'code' => 'AU',
                'color' => '#D97706',
                'twBadge' => 'border-amber-500/45 bg-amber-500/10 text-amber-200',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    /**
     * Active-state Tailwind classes for division filter chips (no inline styles).
     *
     * @return array<string, string>
     */
    private function adminDivisionChipStyles(): array
    {
        return [
            'GC' => 'border-yellow-400/50 bg-yellow-400/10 text-yellow-300',
            'CP' => 'border-violet-500/50 bg-violet-500/10 text-violet-300',
            'DC' => 'border-emerald-500/50 bg-emerald-500/10 text-emerald-300',
            'AU' => 'border-amber-500/50 bg-amber-500/10 text-amber-300',
        ];
    }
}
