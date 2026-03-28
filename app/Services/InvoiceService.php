<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\AccountantSidebarNav;
use App\Support\AdminSidebarNav;
use App\Support\EmployeeSidebarNav;
use App\Support\RoleLayout;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class InvoiceService
{
    /** @var list<string> */
    private const PAYMENT_MODES = ['cash', 'gpay', 'gpay_sir', 'credit', 'mixed', 'neft', 'n_a'];

    /** @var list<string> */
    private const ITEM_SOURCES = ['vendor', 'exchange', 'stock'];

    /** @var list<string> */
    private const GST_TYPES = ['none', '18_deducted', '18_added'];

    /** @var list<string> */
    private const POST_ACTIONS = ['save', 'print'];

    /**
     * @return array<string, mixed>|RedirectResponse
     */
    public function normalCreatePagePayload(Request $request): array|RedirectResponse
    {
        $redirect = $this->ensureEmployeeCanInvoice($request);
        if ($redirect !== null) {
            return $redirect;
        }

        if (! Schema::hasTable('divisions')) {
            abort(500, 'Divisions table is not available.');
        }

        $role = (string) ($request->user()->role ?? '');
        $empId = (int) $request->user()->getAuthIdentifier();

        $editId = max(0, (int) $request->query('edit', (int) old('edit_invoice_id', 0)));

        if ($editId > 0 && $role !== 'employee') {
            return match ($role) {
                'admin' => redirect()->route('invoices.index'),
                'accountant' => redirect()->route('accountant.dashboard'),
                default => redirect()->route('employee.dashboard'),
            };
        }

        $editInvoice = null;
        $editItems = [];

        if ($editId > 0) {
            $editInvoice = $this->loadInvoiceForEdit($editId);
            if ($editInvoice === null || ! $this->employeeCanMutateInvoice($empId, $editInvoice)) {
                return redirect()->route('employee.dashboard')->with('error', 'You cannot edit this invoice.');
            }
            $editItems = $this->loadInvoiceItems($editId);
        }

        $preJobId = max(0, (int) $request->query('job_id', 0));
        $preJob = null;
        if ($preJobId > 0 && $editId <= 0 && Schema::hasTable('jobs')) {
            $preJob = $this->loadPreJob($preJobId);
        }

        $divisions = $this->loadDivisions();

        $pageIsEdit = $editInvoice !== null;
        $jobIdGet = $preJobId;

        $queryCustomerId = max(0, (int) $request->query('customer_id', 0));
        $preCust = $preJob !== null
            ? (int) ($preJob['customer_id'] ?? 0)
            : $queryCustomerId;

        $preDiv = 0;
        if ($preJob !== null) {
            $preDiv = (int) ($preJob['div_id'] ?? 0);
        } elseif ($preCust > 0 && Schema::hasTable('customers') && Schema::hasColumn('customers', 'division_id')) {
            $preDiv = (int) (DB::table('customers')->where('id', $preCust)->value('division_id') ?? 0);
        }
        $fillCustomerId = (int) ($editInvoice['customer_id'] ?? old('customer_id', $preCust));
        $fillDivisionId = (int) ($editInvoice['division_id'] ?? old('division_id', $preDiv));

        if ($pageIsEdit) {
            $fillJobId = (int) old('job_id', $jobIdGet > 0 ? $jobIdGet : (int) ($editInvoice['job_id'] ?? 0));
        } else {
            $fillJobId = (int) old('job_id', $preJob['id'] ?? 0);
        }

        $fillPaymentMode = (string) ($editInvoice['payment_mode'] ?? old('payment_mode', 'cash'));
        $fillGstType = (string) ($editInvoice['gst_type'] ?? old('gst_type', 'none'));
        $fillNotes = (string) ($editInvoice['notes'] ?? old('notes', ''));
        $fillAmountPaid = $pageIsEdit
            ? (float) ($editInvoice['amount_paid'] ?? 0)
            : (float) old('amount_paid', 0);

        $customerDisplay = null;
        if ($fillCustomerId > 0) {
            $customerDisplay = $this->loadCustomerDisplay($fillCustomerId);
        }

        $initialCustomer = null;
        if ($customerDisplay !== null) {
            $initialCustomer = [
                'id' => (int) $customerDisplay['id'],
                'name' => (string) $customerDisplay['name'],
                'mobile' => (string) ($customerDisplay['mobile'] ?? ''),
                'area' => (string) ($customerDisplay['area'] ?? ''),
            ];
        } elseif ($preJob !== null && $editId <= 0) {
            $initialCustomer = [
                'id' => (int) $preJob['customer_id'],
                'name' => (string) ($preJob['customer_name'] ?? ''),
                'mobile' => (string) ($preJob['mobile'] ?? ''),
                'area' => (string) ($preJob['area'] ?? ''),
            ];
        }

        $rowsForForm = ! empty($editItems)
            ? $editItems
            : [['item_name' => '', 'qty' => 1, 'vendor_price' => 0, 'selling_price' => 0, 'total' => 0, 'item_source' => 'vendor']];

        $initialItems = [];
        foreach ($rowsForForm as $er) {
            $initialItems[] = [
                'name' => (string) ($er['item_name'] ?? ''),
                'qty' => max(1, (int) ($er['qty'] ?? 1)),
                'vendor' => (float) ($er['vendor_price'] ?? 0),
                'selling' => (float) ($er['selling_price'] ?? 0),
                'source' => $this->whitelist((string) ($er['item_source'] ?? 'vendor'), self::ITEM_SOURCES, 'vendor'),
            ];
        }

        return [
            'pageIsEdit' => $pageIsEdit,
            'editId' => $editId,
            'editInvoice' => $editInvoice,
            'preJob' => $preJob,
            'divisions' => $divisions,
            'customerDisplay' => $customerDisplay,
            'initialCustomer' => $initialCustomer,
            'fillCustomerId' => $fillCustomerId,
            'fillDivisionId' => $fillDivisionId,
            'fillJobId' => $fillJobId,
            'fillPaymentMode' => $this->whitelist($fillPaymentMode, self::PAYMENT_MODES, 'cash'),
            'fillGstType' => $this->whitelist($fillGstType, self::GST_TYPES, 'none'),
            'fillNotes' => $fillNotes,
            'fillAmountPaid' => $fillAmountPaid,
            'initialItems' => $initialItems,
            'backUrl' => $this->backUrlForRole($role),
            'hasInvoicesTable' => Schema::hasTable('invoices'),
            'invoicePageSubtitle' => $this->normalInvoicePageSubtitle($pageIsEdit, $editInvoice, $preJob),
            'invoiceBreadcrumbSegments' => $this->normalInvoiceBreadcrumbSegments($pageIsEdit, $role),
            'breadcrumbRootUrl' => RoleLayout::homeDashboardUrl($role),
            'breadcrumbRootLabel' => 'Home',
            'internalUrls' => [
                'customerSearch' => route('customers.search', [], false),
                'invoicesToday' => route('invoices.today', [], false),
                'invoicesCreate' => route('invoices.create', [], false),
                'invoicesStore' => route('invoices.store', [], false),
            ],
        ];
    }

    /**
     * @return array{status: string, rows?: list<array{id: int, invoice_number: string}>}
     */
    public function todayInvoicesPayload(Request $request): array
    {
        $redirect = $this->ensureEmployeeCanInvoice($request);
        if ($redirect !== null) {
            return ['status' => 'forbidden'];
        }

        if (! Schema::hasTable('invoices')) {
            return ['status' => 'ok', 'rows' => []];
        }

        $cid = max(0, (int) $request->query('customer_id', 0));
        if ($cid <= 0) {
            return ['status' => 'ok', 'rows' => []];
        }

        $q = DB::table('invoices')
            ->where('customer_id', $cid)
            ->whereDate('created_at', now()->toDateString())
            ->orderByDesc('id');

        if (Schema::hasColumn('invoices', 'is_deleted')) {
            $q->where(function ($w) {
                $w->whereNull('is_deleted')->orWhere('is_deleted', 0);
            });
        }

        $rows = $q->get(['id', 'invoice_number']);

        $out = [];
        foreach ($rows as $r) {
            $out[] = [
                'id' => (int) $r->id,
                'invoice_number' => (string) ($r->invoice_number ?? ''),
            ];
        }

        return ['status' => 'ok', 'rows' => $out];
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    public function normalStore(Request $request, array $validated): RedirectResponse
    {
        $redirect = $this->ensureEmployeeCanInvoice($request);
        if ($redirect !== null) {
            return $redirect;
        }

        if (! Schema::hasTable('invoices')) {
            return back()->withInput()->with('error', 'Invoices table is not available.');
        }

        $role = (string) ($request->user()->role ?? '');
        $empId = (int) $request->user()->getAuthIdentifier();

        $postEditId = max(0, (int) ($validated['edit_invoice_id'] ?? $request->input('edit_invoice_id', 0)));

        $customerId = (int) $validated['customer_id'];
        $divisionId = (int) $validated['division_id'];
        $jobId = isset($validated['job_id']) && (int) $validated['job_id'] > 0 ? (int) $validated['job_id'] : null;
        $paymentMode = $validated['payment_mode'];
        $gstType = $validated['gst_type'];
        $notes = trim((string) ($validated['notes'] ?? ''));
        $amountPaidPost = max(0, (float) ($validated['amount_paid'] ?? 0));
        $confirmDuplicate = $request->boolean('confirm_duplicate_today');
        $postAction = $validated['post_action'];

        $itemNames = $request->input('item_name', []);
        $itemQtys = $request->input('item_qty', []);
        $itemVendor = $request->input('item_vendor', []);
        $itemSelling = $request->input('item_selling', []);
        $itemSource = $request->input('item_source', []);

        $validItems = $this->normalizeLineItems($itemNames, $itemQtys, $itemVendor, $itemSelling, $itemSource);

        if ($validItems === []) {
            return $this->redirectBackToForm($postEditId)->withInput()->with('error', 'Add at least one line item.');
        }

        if (! $this->customerExistsForInvoice($customerId)) {
            return $this->redirectBackToForm($postEditId)->withInput()->with('error', 'Customer is invalid or inactive.');
        }

        $vendorTotal = 0.0;
        $subtotal = 0.0;
        foreach ($validItems as $item) {
            $vendorTotal += $item['qty'] * $item['v_price'];
            $subtotal += $item['total'];
        }

        $gstAmount = 0.0;
        if ($gstType === '18_added') {
            $gstAmount = $subtotal * 0.18;
        }
        if ($gstType === '18_deducted') {
            $gstAmount = $subtotal - ($subtotal / 1.18);
        }

        $finalTotal = $subtotal + ($gstType === '18_added' ? $gstAmount : 0);
        $profitExclGst = $subtotal - $vendorTotal;
        $profitPct = $vendorTotal > 0 ? round(($profitExclGst / $vendorTotal) * 100, 2) : 0.0;

        if ($postEditId > 0) {
            return $this->processUpdate(
                $request,
                $postEditId,
                $empId,
                $role,
                $divisionId,
                $customerId,
                $jobId,
                $vendorTotal,
                $profitPct,
                $subtotal,
                $gstAmount,
                $finalTotal,
                $paymentMode,
                $gstType,
                $notes,
                $validItems,
                $postAction,
            );
        }

        return $this->processCreate(
            $request,
            $empId,
            $role,
            $divisionId,
            $customerId,
            $jobId,
            $vendorTotal,
            $profitPct,
            $subtotal,
            $gstAmount,
            $finalTotal,
            $amountPaidPost,
            $paymentMode,
            $gstType,
            $notes,
            $validItems,
            $confirmDuplicate,
            $postAction,
        );
    }

    /**
     * @param  list<array{name: string, qty: int, v_price: float, s_price: float, total: float, src: string}>  $validItems
     */
    private function processCreate(
        Request $request,
        int $empId,
        string $role,
        int $divisionId,
        int $customerId,
        ?int $jobId,
        float $vendorTotal,
        float $profitPct,
        float $subtotal,
        float $gstAmount,
        float $finalTotal,
        float $amountPaidPost,
        string $paymentMode,
        string $gstType,
        string $notes,
        array $validItems,
        bool $confirmDuplicate,
        string $postAction,
    ): RedirectResponse {
        $amountPaid = min($amountPaidPost, $finalTotal);
        $balance = max(0, round($finalTotal - $amountPaid, 2));
        $payStatus = $amountPaid <= 0 ? 'pending' : ($balance <= 0 ? 'paid' : 'partial');

        $dupCount = $this->countTodayInvoicesForCustomer($customerId);
        if ($dupCount > 0 && ! $confirmDuplicate) {
            return back()->withInput()->with('error', 'This customer already has an invoice dated today. Open “Update today’s invoice” in the prompt, or confirm creating another invoice.');
        }

        try {
            $newId = DB::transaction(function () use (
                $divisionId,
                $customerId,
                $jobId,
                $vendorTotal,
                $profitPct,
                $subtotal,
                $gstAmount,
                $finalTotal,
                $amountPaid,
                $balance,
                $payStatus,
                $paymentMode,
                $gstType,
                $notes,
                $empId,
                $validItems,
            ) {
                $divRow = DB::table('divisions')->where('id', $divisionId)->first(['short_code']);
                $divCode = $divRow !== null ? strtoupper((string) ($divRow->short_code ?? 'GC')) : 'GC';
                $invoiceNumber = $this->allocateNextInvoiceNumber($divCode, $empId);

                $insert = $this->buildInvoiceInsertPayload(
                    $invoiceNumber,
                    $divisionId,
                    $customerId,
                    $jobId,
                    $vendorTotal,
                    $profitPct,
                    $subtotal,
                    $gstAmount,
                    $finalTotal,
                    $amountPaid,
                    $balance,
                    $payStatus,
                    $paymentMode,
                    $gstType,
                    $notes,
                    $empId,
                );

                $newInvId = (int) DB::table('invoices')->insertGetId($insert);

                if (! array_key_exists('gst_type', $insert) && Schema::hasColumn('invoices', 'gst_type')) {
                    DB::table('invoices')->where('id', $newInvId)->update(['gst_type' => $gstType]);
                }

                $this->replaceInvoiceItems($newInvId, $validItems);

                if ($amountPaid > 0) {
                    $this->insertPaymentRow($newInvId, $customerId, $amountPaid, $finalTotal, $paymentMode, $empId);
                }

                if ($jobId !== null) {
                    $this->updateJobFromInvoice($jobId, $paymentMode);
                }

                sst_refresh_jobs_after_invoice((int) ($jobId ?? 0));

                $this->logActivity($request, $empId, 'create_invoice', $newInvId, 'Created invoice: '.$invoiceNumber);

                return $newInvId;
            });
        } catch (\Throwable $e) {
            report($e);

            return back()->withInput()->with('error', 'Invoice could not be saved. Please try again.');
        }

        $invoiceNumber = (string) DB::table('invoices')->where('id', $newId)->value('invoice_number');

        $msg = $postAction === 'save'
            ? 'Invoice '.$invoiceNumber.' saved.'
            : 'Invoice '.$invoiceNumber.' created. Print view is not wired in FlowOS yet — open it from All Invoices.';

        return $this->redirectAfterStore($role)->with('success', $msg);
    }

    /**
     * @param  list<array{name: string, qty: int, v_price: float, s_price: float, total: float, src: string}>  $validItems
     */
    private function processUpdate(
        Request $request,
        int $postEditId,
        int $empId,
        string $role,
        int $divisionId,
        int $customerId,
        ?int $jobId,
        float $vendorTotal,
        float $profitPct,
        float $subtotal,
        float $gstAmount,
        float $finalTotal,
        string $paymentMode,
        string $gstType,
        string $notes,
        array $validItems,
        string $postAction,
    ): RedirectResponse {
        if ($role !== 'employee') {
            return back()->withInput()->with('error', 'Only employees can edit invoices from this form.');
        }

        $rowInv = $this->loadInvoiceForEdit($postEditId);
        if ($rowInv === null || ! $this->employeeCanMutateInvoice($empId, $rowInv)) {
            return back()->withInput()->with('error', 'You cannot edit this invoice.');
        }

        $amountPaid = (float) ($rowInv['amount_paid'] ?? 0);
        if ($finalTotal + 1e-6 < $amountPaid) {
            return back()->withInput()->with(
                'error',
                'Invoice total cannot be less than amount already collected (₹'.number_format($amountPaid, 2).').',
            );
        }

        $balance = max(0, round($finalTotal - $amountPaid, 2));
        $payStatus = $amountPaid <= 0 ? 'pending' : ($balance <= 0 ? 'paid' : 'partial');
        $invNo = (string) ($rowInv['invoice_number'] ?? '');
        $prevJobId = (int) ($rowInv['job_id'] ?? 0);

        try {
            DB::transaction(function () use (
                $postEditId,
                $divisionId,
                $customerId,
                $jobId,
                $prevJobId,
                $vendorTotal,
                $profitPct,
                $subtotal,
                $gstAmount,
                $finalTotal,
                $balance,
                $payStatus,
                $paymentMode,
                $notes,
                $gstType,
                $validItems,
                $request,
                $empId,
            ) {
                $upd = [];
                if (Schema::hasColumn('invoices', 'division_id')) {
                    $upd['division_id'] = $divisionId;
                }
                if (Schema::hasColumn('invoices', 'customer_id')) {
                    $upd['customer_id'] = $customerId;
                }
                if (Schema::hasColumn('invoices', 'job_id')) {
                    $upd['job_id'] = $jobId;
                }
                if (Schema::hasColumn('invoices', 'vendor_total')) {
                    $upd['vendor_total'] = $vendorTotal;
                }
                if (Schema::hasColumn('invoices', 'profit_pct')) {
                    $upd['profit_pct'] = $profitPct;
                }
                if (Schema::hasColumn('invoices', 'subtotal')) {
                    $upd['subtotal'] = $subtotal;
                }
                if (Schema::hasColumn('invoices', 'gst_amount')) {
                    $upd['gst_amount'] = $gstAmount;
                }
                if (Schema::hasColumn('invoices', 'final_total')) {
                    $upd['final_total'] = $finalTotal;
                }
                if (Schema::hasColumn('invoices', 'balance')) {
                    $upd['balance'] = $balance;
                }
                if (Schema::hasColumn('invoices', 'payment_status')) {
                    $upd['payment_status'] = $payStatus;
                }
                if (Schema::hasColumn('invoices', 'payment_mode')) {
                    $upd['payment_mode'] = $paymentMode;
                }
                if (Schema::hasColumn('invoices', 'notes')) {
                    $upd['notes'] = $notes;
                }
                if (Schema::hasColumn('invoices', 'gst_type')) {
                    $upd['gst_type'] = $gstType;
                }
                if (Schema::hasColumn('invoices', 'updated_at')) {
                    $upd['updated_at'] = now();
                }

                if ($upd !== []) {
                    DB::table('invoices')->where('id', $postEditId)->update($upd);
                }

                $this->replaceInvoiceItems($postEditId, $validItems);

                if ($jobId !== null) {
                    $this->updateJobFromInvoice($jobId, $paymentMode);
                }

                sst_refresh_jobs_after_invoice($prevJobId, (int) ($jobId ?? 0));

                $this->logActivity($request, $empId, 'update_invoice', $postEditId, 'Updated invoice: '.$invNo);
            });
        } catch (\Throwable $e) {
            report($e);

            return back()->withInput()->with('error', 'Invoice could not be updated. Please try again.');
        }

        $msg = $postAction === 'save'
            ? 'Invoice '.$invNo.' updated.'
            : 'Invoice '.$invNo.' updated. Print view is not wired in FlowOS yet — open it from All Invoices.';

        return $this->redirectAfterStore($role)->with('success', $msg);
    }

    /**
     * @return list<array{name: string, qty: int, v_price: float, s_price: float, total: float, src: string}>
     */
    private function normalizeLineItems(array $names, array $qtys, array $vendors, array $sellings, array $sources): array
    {
        $valid = [];
        foreach ($names as $i => $nameRaw) {
            $name = trim((string) $nameRaw);
            if ($name === '') {
                continue;
            }
            $qty = max(1, (int) ($qtys[$i] ?? 1));
            $vPrice = max(0, (float) ($vendors[$i] ?? 0));
            $sPrice = max(0, (float) ($sellings[$i] ?? 0));
            $total = $qty * $sPrice;
            $src = $this->whitelist((string) ($sources[$i] ?? 'vendor'), self::ITEM_SOURCES, 'vendor');
            $valid[] = [
                'name' => $name,
                'qty' => $qty,
                'v_price' => $vPrice,
                's_price' => $sPrice,
                'total' => $total,
                'src' => $src,
            ];
        }

        return $valid;
    }

    /**
     * @param  list<array{name: string, qty: int, v_price: float, s_price: float, total: float, src: string}>  $items
     */
    private function replaceInvoiceItems(int $invoiceId, array $items): void
    {
        if (! Schema::hasTable('invoice_items')) {
            return;
        }

        DB::table('invoice_items')->where('invoice_id', $invoiceId)->delete();

        foreach ($items as $item) {
            $row = [
                'invoice_id' => $invoiceId,
                'item_name' => $item['name'],
                'qty' => $item['qty'],
                'vendor_price' => $item['v_price'],
                'selling_price' => $item['s_price'],
                'total' => $item['total'],
                'item_source' => $item['src'],
                'show_to_customer' => 1,
            ];
            $filtered = [];
            foreach ($row as $k => $v) {
                if (Schema::hasColumn('invoice_items', $k)) {
                    $filtered[$k] = $v;
                }
            }
            if ($filtered !== []) {
                DB::table('invoice_items')->insert($filtered);
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function buildInvoiceInsertPayload(
        string $invoiceNumber,
        int $divisionId,
        int $customerId,
        ?int $jobId,
        float $vendorTotal,
        float $profitPct,
        float $subtotal,
        float $gstAmount,
        float $finalTotal,
        float $amountPaid,
        float $balance,
        string $payStatus,
        string $paymentMode,
        string $gstType,
        string $notes,
        int $empId,
    ): array {
        $insert = [];
        if (Schema::hasColumn('invoices', 'invoice_number')) {
            $insert['invoice_number'] = $invoiceNumber;
        }
        if (Schema::hasColumn('invoices', 'division_id')) {
            $insert['division_id'] = $divisionId;
        }
        if (Schema::hasColumn('invoices', 'customer_id')) {
            $insert['customer_id'] = $customerId;
        }
        if (Schema::hasColumn('invoices', 'job_id')) {
            $insert['job_id'] = $jobId;
        }
        if (Schema::hasColumn('invoices', 'vendor_total')) {
            $insert['vendor_total'] = $vendorTotal;
        }
        if (Schema::hasColumn('invoices', 'profit_pct')) {
            $insert['profit_pct'] = $profitPct;
        }
        if (Schema::hasColumn('invoices', 'subtotal')) {
            $insert['subtotal'] = $subtotal;
        }
        if (Schema::hasColumn('invoices', 'gst_amount')) {
            $insert['gst_amount'] = $gstAmount;
        }
        if (Schema::hasColumn('invoices', 'final_total')) {
            $insert['final_total'] = $finalTotal;
        }
        if (Schema::hasColumn('invoices', 'amount_paid')) {
            $insert['amount_paid'] = $amountPaid;
        }
        if (Schema::hasColumn('invoices', 'balance')) {
            $insert['balance'] = $balance;
        }
        if (Schema::hasColumn('invoices', 'payment_status')) {
            $insert['payment_status'] = $payStatus;
        }
        if (Schema::hasColumn('invoices', 'payment_mode')) {
            $insert['payment_mode'] = $paymentMode;
        }
        if (Schema::hasColumn('invoices', 'notes')) {
            $insert['notes'] = $notes;
        }
        if (Schema::hasColumn('invoices', 'created_by')) {
            $insert['created_by'] = $empId;
        }
        if (Schema::hasColumn('invoices', 'gst_type')) {
            $insert['gst_type'] = $gstType;
        }
        if (Schema::hasColumn('invoices', 'created_at')) {
            $insert['created_at'] = now();
        }
        if (Schema::hasColumn('invoices', 'updated_at')) {
            $insert['updated_at'] = now();
        }

        return $insert;
    }

    private function insertPaymentRow(int $invoiceId, int $customerId, float $amountPaid, float $finalTotal, string $paymentMode, int $empId): void
    {
        if (! Schema::hasTable('payments')) {
            return;
        }

        $ptype = $amountPaid >= $finalTotal ? 'full' : 'partial';
        $pay = [
            'invoice_id' => $invoiceId,
            'customer_id' => $customerId,
            'amount' => $amountPaid,
            'payment_type' => $ptype,
            'payment_mode' => $paymentMode,
            'received_by' => $empId,
        ];
        $payRow = [];
        foreach ($pay as $k => $v) {
            if (Schema::hasColumn('payments', $k)) {
                $payRow[$k] = $v;
            }
        }
        if ($payRow !== []) {
            if (Schema::hasColumn('payments', 'created_at')) {
                $payRow['created_at'] = now();
            }
            DB::table('payments')->insert($payRow);
        }
    }

    private function updateJobFromInvoice(int $jobId, string $paymentMode): void
    {
        if (! Schema::hasTable('jobs')) {
            return;
        }

        $jobUpd = [];
        if (Schema::hasColumn('jobs', 'payment_mode')) {
            $jobUpd['payment_mode'] = $paymentMode;
        }
        if (Schema::hasColumn('jobs', 'status')) {
            $jobUpd['status'] = 'Completed';
        }
        if (Schema::hasColumn('jobs', 'updated_at')) {
            $jobUpd['updated_at'] = now();
        }
        if ($jobUpd !== []) {
            DB::table('jobs')->where('id', $jobId)->update($jobUpd);
        }
    }

    private function logActivity(Request $request, int $employeeId, string $action, int $recordId, string $details): void
    {
        if (! Schema::hasTable('activity_log')) {
            return;
        }

        $payload = [
            'employee_id' => $employeeId,
            'action' => $action,
            'module' => 'invoices',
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

    /**
     * @return array<string, mixed>|null
     */
    private function loadInvoiceForEdit(int $invoiceId): ?array
    {
        $q = DB::table('invoices as i')
            ->where('i.id', $invoiceId);

        if (Schema::hasColumn('invoices', 'is_deleted')) {
            $q->where(function ($w) {
                $w->whereNull('i.is_deleted')->orWhere('i.is_deleted', 0);
            });
        }

        if (Schema::hasTable('jobs')) {
            $q->leftJoin('jobs as j', 'j.id', '=', 'i.job_id')
                ->select(['i.*', 'j.assigned_to as job_assigned_to']);
        } else {
            $q->select(['i.*', DB::raw('NULL as job_assigned_to')]);
        }

        $row = $q->first();

        return $row === null ? null : (array) $row;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function loadInvoiceItems(int $invoiceId): array
    {
        if (! Schema::hasTable('invoice_items')) {
            return [];
        }

        return DB::table('invoice_items')
            ->where('invoice_id', $invoiceId)
            ->orderBy('id')
            ->get(['item_name', 'qty', 'vendor_price', 'selling_price', 'total', 'item_source'])
            ->map(fn ($r) => (array) $r)
            ->all();
    }

    /**
     * @param  array<string, mixed>  $inv
     */
    private function employeeCanMutateInvoice(int $employeeId, array $inv): bool
    {
        if ((int) ($inv['created_by'] ?? 0) === $employeeId) {
            return true;
        }
        $jid = (int) ($inv['job_id'] ?? 0);
        if ($jid <= 0) {
            return false;
        }
        $at = (int) ($inv['job_assigned_to'] ?? 0);
        if ($at > 0) {
            return $at === $employeeId;
        }
        if (! Schema::hasTable('jobs')) {
            return false;
        }
        $assigned = DB::table('jobs')->where('id', $jid)->value('assigned_to');

        return $assigned !== null && (int) $assigned === $employeeId;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function loadPreJob(int $jobId): ?array
    {
        $q = DB::table('jobs as j')
            ->leftJoin('customers as c', 'c.id', '=', 'j.customer_id')
            ->leftJoin('divisions as d', 'd.id', '=', 'j.division_id')
            ->where('j.id', $jobId)
            ->select([
                'j.id',
                'j.customer_id',
                'j.job_number',
                'c.name as customer_name',
                'c.mobile',
                'c.area',
                'd.short_code',
                'd.name as division_name',
                'd.id as div_id',
            ]);

        $row = $q->first();

        return $row === null ? null : (array) $row;
    }

    /**
     * @return list<array{id: int, name: string, short_code: string}>
     */
    private function loadDivisions(): array
    {
        $q = DB::table('divisions')->select(['id', 'name', 'short_code'])->orderBy('name');
        if (Schema::hasColumn('divisions', 'status')) {
            $q->where('status', 'active');
        }

        return $q->get()->map(fn ($r) => [
            'id' => (int) $r->id,
            'name' => (string) $r->name,
            'short_code' => (string) ($r->short_code ?? ''),
        ])->all();
    }

    /**
     * @return array<string, mixed>|null
     */
    private function loadCustomerDisplay(int $customerId): ?array
    {
        if (! Schema::hasTable('customers')) {
            return null;
        }

        $q = DB::table('customers')->where('id', $customerId);
        if (Schema::hasColumn('customers', 'status')) {
            $q->where('status', '!=', 'deleted');
        }

        $row = $q->select(['id', 'name', 'mobile', 'area'])->first();

        return $row === null ? null : (array) $row;
    }

    private function customerExistsForInvoice(int $customerId): bool
    {
        if (! Schema::hasTable('customers')) {
            return false;
        }

        $q = DB::table('customers')->where('id', $customerId);
        if (Schema::hasColumn('customers', 'status')) {
            $q->where('status', '!=', 'deleted');
        }

        return $q->exists();
    }

    private function countTodayInvoicesForCustomer(int $customerId): int
    {
        $q = DB::table('invoices')
            ->where('customer_id', $customerId)
            ->whereDate('created_at', now()->toDateString());

        if (Schema::hasColumn('invoices', 'is_deleted')) {
            $q->where(function ($w) {
                $w->whereNull('is_deleted')->orWhere('is_deleted', 0);
            });
        }

        return (int) $q->count();
    }

    private function allocateNextInvoiceNumber(string $divCode, int $empId): string
    {
        $prefix = $divCode.'-';
        $prefixLike = $prefix.'%';
        $settingKey = strtolower($divCode).'_invoice_next';
        $nextNum = 1;
        $fromSetting = false;

        if (Schema::hasTable('company_settings')) {
            $row = DB::table('company_settings')->where('setting_key', $settingKey)->lockForUpdate()->first();
            if ($row !== null && $row->setting_value !== null && $row->setting_value !== '') {
                $n = (int) $row->setting_value;
                if ($n > 0) {
                    $nextNum = $n;
                    $fromSetting = true;
                    $newVal = (string) ($nextNum + 1);
                    $upd = ['setting_value' => $newVal, 'updated_by' => $empId, 'updated_at' => now()];
                    DB::table('company_settings')->updateOrInsert(
                        ['setting_key' => $settingKey],
                        $upd,
                    );
                }
            }
        }

        if (! $fromSetting) {
            $last = DB::table('invoices')
                ->where('invoice_number', 'like', $prefixLike)
                ->orderByDesc('id')
                ->value('invoice_number');
            if ($last !== null && preg_match('/([0-9]+)$/', (string) $last, $m)) {
                $nextNum = (int) $m[1] + 1;
            }
        }

        return $prefix.str_pad((string) $nextNum, 3, '0', STR_PAD_LEFT);
    }

    private function redirectBackToForm(int $postEditId): RedirectResponse
    {
        if ($postEditId > 0) {
            return redirect()->route('invoices.create', ['edit' => $postEditId]);
        }

        return redirect()->route('invoices.create');
    }

    private function ensureEmployeeCanInvoice(Request $request): ?RedirectResponse
    {
        $role = (string) ($request->user()->role ?? '');
        if ($role !== 'employee') {
            return null;
        }

        if (empty(session('can_normal_invoice'))) {
            return redirect()
                ->route('employee.dashboard')
                ->with('error', 'You do not have permission to create invoices.');
        }

        return null;
    }

    /**
     * @param  list<string>  $allowed
     */
    private function whitelist(string $value, array $allowed, string $default): string
    {
        return in_array($value, $allowed, true) ? $value : $default;
    }

    /**
     * @param  array<string, mixed>|null  $editInvoice
     * @param  array<string, mixed>|null  $preJob
     */
    private function normalInvoicePageSubtitle(bool $pageIsEdit, ?array $editInvoice, ?array $preJob): string
    {
        if ($pageIsEdit) {
            return 'Invoice #'.($editInvoice['invoice_number'] ?? '');
        }

        if ($preJob !== null) {
            return 'For job '.($preJob['job_number'] ?? '#'.$preJob['id']);
        }

        return 'Create invoice for any job or direct';
    }

    private function normalInvoiceBreadcrumbSegments(bool $pageIsEdit, string $role): array
    {
        $segments = [
            ['label' => $pageIsEdit ? 'Edit invoice' : 'New invoice'],
        ];
        if ($role === 'admin') {
            array_unshift($segments, ['label' => 'Invoices', 'url' => route('invoices.index')]);
        }

        return $segments;
    }

    /**
     * @param  array<string, mixed>|null  $preJob
     */
    private function cpInvoicePageSubtitle(?array $preJob): string
    {
        if ($preJob !== null) {
            return 'Job '.($preJob['job_number'] ?? '#'.$preJob['id']);
        }

        return 'Printing cost, customer price, GST — same billing rules as other invoices';
    }

    private function cpInvoiceBreadcrumbSegments(string $role): array
    {
        $segments = [
            ['label' => 'New CP invoice'],
        ];
        if ($role === 'admin') {
            array_unshift($segments, ['label' => 'Invoices', 'url' => route('invoices.index')]);
        }

        return $segments;
    }

    private function sidebarNavForRole(string $role): array
    {
        return match ($role) {
            'admin' => AdminSidebarNav::items('invoices'),
            'accountant' => AccountantSidebarNav::items('dashboard'),
            default => EmployeeSidebarNav::items('jobs'),
        };
    }

    private function mobileNavActiveForRole(): string
    {
        return 'invoices';
    }

    private function backUrlForRole(string $role): string
    {
        return match ($role) {
            'admin' => route('invoices.index'),
            'accountant' => route('accountant.dashboard'),
            default => route('employee.dashboard'),
        };
    }

    private function redirectAfterStore(string $role): RedirectResponse
    {
        return match ($role) {
            'admin' => redirect()->route('invoices.index'),
            'accountant' => redirect()->route('accountant.dashboard'),
            default => redirect()->route('employee.dashboard'),
        };
    }

    // --- CP (Cards & Printing) invoice flow ---

    /**
     * @return array<string, mixed>|RedirectResponse
     */
    public function cpCreatePagePayload(Request $request): array|RedirectResponse
    {
        $redirect = $this->ensureEmployeeCanInvoice($request);
        if ($redirect !== null) {
            return $redirect;
        }

        if (! Schema::hasTable('divisions')) {
            abort(500, 'Divisions table is not available.');
        }

        $cpRow = DB::table('divisions')
            ->where('short_code', 'CP')
            ->when(Schema::hasColumn('divisions', 'status'), fn ($q) => $q->where('status', 'active'))
            ->select(['id', 'name', 'short_code'])
            ->first();

        if ($cpRow === null) {
            abort(500, 'CP division is not configured.');
        }

        $cpDivisionId = (int) $cpRow->id;
        $role = (string) ($request->user()->role ?? '');

        $preJobId = max(0, (int) $request->query('job_id', 0));
        $preJob = null;
        if ($preJobId > 0 && Schema::hasTable('jobs')) {
            $preJob = $this->loadCpPreJob($preJobId);
            if ($preJob !== null && strtoupper((string) ($preJob['short_code'] ?? '')) !== 'CP') {
                $wrongDivMsg = 'This job is not in the CP division. Use the standard invoice flow for that division.';

                return match ($role) {
                    'admin' => redirect()->route('admin.jobs.index')->with('error', $wrongDivMsg),
                    'accountant' => redirect()->route('accountant.dashboard')->with('error', $wrongDivMsg),
                    default => redirect()->route('employee.jobs.show', $preJobId)->with('error', $wrongDivMsg),
                };
            }
        }

        $defaultJobId = 0;
        if ($preJob !== null && isset($preJob['id'])) {
            $defaultJobId = (int) $preJob['id'];
        } elseif ($preJobId > 0) {
            $defaultJobId = $preJobId;
        }
        $fillCustomerId = (int) old('customer_id', $preJob !== null ? (int) ($preJob['customer_id'] ?? 0) : 0);
        $fillJobId = (int) old('job_id', $defaultJobId);
        $fillPaymentMode = (string) old('payment_mode', 'cash');
        $fillGstType = (string) old('gst_type', 'none');
        $fillNotes = (string) old('notes', '');
        $fillAmountPaid = (float) old('amount_paid', 0);
        $fillPrinting = (float) old('printing_cost', 0);
        $fillCustomerCost = (float) old('customer_cost', 0);

        $customerDisplay = null;
        if ($fillCustomerId > 0 && Schema::hasTable('customers')) {
            $customerDisplay = $this->loadCustomerDisplay($fillCustomerId);
        }

        $initialCustomer = null;
        if ($customerDisplay !== null) {
            $initialCustomer = [
                'id' => (int) $customerDisplay['id'],
                'name' => (string) $customerDisplay['name'],
                'mobile' => (string) ($customerDisplay['mobile'] ?? ''),
                'area' => (string) ($customerDisplay['area'] ?? ''),
            ];
        } elseif ($preJob !== null) {
            $initialCustomer = [
                'id' => (int) $preJob['customer_id'],
                'name' => (string) ($preJob['customer_name'] ?? ''),
                'mobile' => (string) ($preJob['mobile'] ?? ''),
                'area' => (string) ($preJob['area'] ?? ''),
            ];
        }

        return [
            'cpDivisionId' => $cpDivisionId,
            'cpDivisionName' => (string) ($cpRow->name ?? 'Cards & Printing'),
            'preJob' => $preJob,
            'customerDisplay' => $customerDisplay,
            'initialCustomer' => $initialCustomer,
            'fillCustomerId' => $fillCustomerId,
            'fillJobId' => $fillJobId,
            'fillPaymentMode' => $this->whitelist($fillPaymentMode, self::PAYMENT_MODES, 'cash'),
            'fillGstType' => $this->whitelist($fillGstType, self::GST_TYPES, 'none'),
            'fillNotes' => $fillNotes,
            'fillAmountPaid' => $fillAmountPaid,
            'fillPrinting' => $fillPrinting,
            'fillCustomerCost' => $fillCustomerCost,
            'backUrl' => $this->backUrlForRole($role),
            'hasInvoicesTable' => Schema::hasTable('invoices'),
            'cpInvoicePageSubtitle' => $this->cpInvoicePageSubtitle($preJob),
            'cpInvoiceBreadcrumbSegments' => $this->cpInvoiceBreadcrumbSegments($role),
            'breadcrumbRootUrl' => RoleLayout::homeDashboardUrl($role),
            'breadcrumbRootLabel' => 'Home',
            'internalUrls' => [
                'customerSearch' => route('customers.search', [], false),
                'invoicesCpToday' => route('invoices.cp.today', [], false),
                'invoicesCpStore' => route('invoices.cp.store', [], false),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    public function cpStore(Request $request, array $validated): RedirectResponse
    {
        $redirect = $this->ensureEmployeeCanInvoice($request);
        if ($redirect !== null) {
            return $redirect;
        }

        if (! Schema::hasTable('invoices')) {
            return back()->withInput()->with('error', 'Invoices table is not available.');
        }

        $cpRow = DB::table('divisions')
            ->where('short_code', 'CP')
            ->when(Schema::hasColumn('divisions', 'status'), fn ($q) => $q->where('status', 'active'))
            ->select(['id', 'name', 'short_code'])
            ->first();

        if ($cpRow === null) {
            return back()->withInput()->with('error', 'CP division is not configured.');
        }

        $cpDivisionId = (int) $cpRow->id;

        $divisionId = (int) $validated['division_id'];
        $customerId = (int) $validated['customer_id'];
        $jobId = isset($validated['job_id']) && (int) $validated['job_id'] > 0 ? (int) $validated['job_id'] : null;
        $paymentMode = $validated['payment_mode'];
        $gstType = $validated['gst_type'];
        $notes = trim($validated['notes']);
        $amountPaidPost = max(0, (float) ($validated['amount_paid'] ?? 0));
        $confirmDuplicate = $request->boolean('confirm_duplicate_today');
        $postAction = $validated['post_action'];
        $printingCost = max(0, (float) $validated['printing_cost']);
        $customerCost = max(0, (float) $validated['customer_cost']);

        if ($divisionId !== $cpDivisionId) {
            return back()->withInput()->with('error', 'This form is only for the CP (Cards & Printing) division.');
        }

        if ($notes === '') {
            return back()->withInput()->with('error', 'Printing details (notes) are required.');
        }

        if (! $this->customerExistsForInvoice($customerId)) {
            return back()->withInput()->with('error', 'Customer is invalid or inactive.');
        }

        $vendorTotal = $printingCost;
        $subtotal = $customerCost;
        $profitExcl = $subtotal - $vendorTotal;
        $profitPct = $vendorTotal > 0 ? round(($profitExcl / $vendorTotal) * 100, 2) : 0.0;

        $gstAmount = 0.0;
        if ($gstType === '18_added') {
            $gstAmount = $subtotal * 0.18;
        }
        if ($gstType === '18_deducted') {
            $gstAmount = $subtotal - ($subtotal / 1.18);
        }
        $finalTotal = $subtotal + ($gstType === '18_added' ? $gstAmount : 0);

        $amountPaid = min($amountPaidPost, $finalTotal);
        $balance = max(0, round($finalTotal - $amountPaid, 2));
        $payStatus = $amountPaid <= 0 ? 'pending' : ($balance <= 0 ? 'paid' : 'partial');

        $dupCount = $this->countTodayInvoicesForCustomer($customerId);
        if ($dupCount > 0 && ! $confirmDuplicate) {
            return back()->withInput()->with('error', 'This customer already has an invoice dated today. Confirm creating another or update the existing one from All Invoices.');
        }

        $empId = (int) $request->user()->getAuthIdentifier();
        $role = (string) ($request->user()->role ?? '');

        try {
            $newId = DB::transaction(function () use (
                $cpDivisionId,
                $cpRow,
                $customerId,
                $jobId,
                $printingCost,
                $customerCost,
                $vendorTotal,
                $profitPct,
                $subtotal,
                $gstAmount,
                $finalTotal,
                $amountPaid,
                $balance,
                $payStatus,
                $paymentMode,
                $gstType,
                $notes,
                $empId,
            ) {
                $divCode = strtoupper((string) ($cpRow->short_code ?? 'CP'));
                $invoiceNumber = $this->allocateNextInvoiceNumber($divCode, $empId);

                $insert = [];
                if (Schema::hasColumn('invoices', 'invoice_number')) {
                    $insert['invoice_number'] = $invoiceNumber;
                }
                if (Schema::hasColumn('invoices', 'division_id')) {
                    $insert['division_id'] = $cpDivisionId;
                }
                if (Schema::hasColumn('invoices', 'customer_id')) {
                    $insert['customer_id'] = $customerId;
                }
                if (Schema::hasColumn('invoices', 'job_id')) {
                    $insert['job_id'] = $jobId;
                }
                if (Schema::hasColumn('invoices', 'vendor_total')) {
                    $insert['vendor_total'] = $vendorTotal;
                }
                if (Schema::hasColumn('invoices', 'profit_pct')) {
                    $insert['profit_pct'] = $profitPct;
                }
                if (Schema::hasColumn('invoices', 'subtotal')) {
                    $insert['subtotal'] = $subtotal;
                }
                if (Schema::hasColumn('invoices', 'gst_amount')) {
                    $insert['gst_amount'] = $gstAmount;
                }
                if (Schema::hasColumn('invoices', 'final_total')) {
                    $insert['final_total'] = $finalTotal;
                }
                if (Schema::hasColumn('invoices', 'amount_paid')) {
                    $insert['amount_paid'] = $amountPaid;
                }
                if (Schema::hasColumn('invoices', 'balance')) {
                    $insert['balance'] = $balance;
                }
                if (Schema::hasColumn('invoices', 'payment_status')) {
                    $insert['payment_status'] = $payStatus;
                }
                if (Schema::hasColumn('invoices', 'payment_mode')) {
                    $insert['payment_mode'] = $paymentMode;
                }
                if (Schema::hasColumn('invoices', 'notes')) {
                    $insert['notes'] = $notes;
                }
                if (Schema::hasColumn('invoices', 'created_by')) {
                    $insert['created_by'] = $empId;
                }
                if (Schema::hasColumn('invoices', 'gst_type')) {
                    $insert['gst_type'] = $gstType;
                }
                if (Schema::hasColumn('invoices', 'created_at')) {
                    $insert['created_at'] = now();
                }
                if (Schema::hasColumn('invoices', 'updated_at')) {
                    $insert['updated_at'] = now();
                }

                $newInvId = (int) DB::table('invoices')->insertGetId($insert);

                if (! array_key_exists('gst_type', $insert) && Schema::hasColumn('invoices', 'gst_type')) {
                    DB::table('invoices')->where('id', $newInvId)->update(['gst_type' => $gstType]);
                }

                if (Schema::hasTable('invoice_items')) {
                    $item = [
                        'invoice_id' => $newInvId,
                        'item_name' => 'CP printing',
                        'qty' => 1,
                        'vendor_price' => $printingCost,
                        'selling_price' => $customerCost,
                        'total' => $customerCost,
                        'item_source' => 'vendor',
                        'show_to_customer' => 1,
                    ];
                    $itemRow = [];
                    foreach ($item as $k => $v) {
                        if (Schema::hasColumn('invoice_items', $k)) {
                            $itemRow[$k] = $v;
                        }
                    }
                    if ($itemRow !== []) {
                        DB::table('invoice_items')->insert($itemRow);
                    }
                }

                if ($amountPaid > 0 && Schema::hasTable('payments')) {
                    $ptype = $amountPaid >= $finalTotal ? 'full' : 'partial';
                    $pay = [
                        'invoice_id' => $newInvId,
                        'customer_id' => $customerId,
                        'amount' => $amountPaid,
                        'payment_type' => $ptype,
                        'payment_mode' => $paymentMode,
                        'received_by' => $empId,
                    ];
                    $payRow = [];
                    foreach ($pay as $k => $v) {
                        if (Schema::hasColumn('payments', $k)) {
                            $payRow[$k] = $v;
                        }
                    }
                    if ($payRow !== []) {
                        if (Schema::hasColumn('payments', 'created_at')) {
                            $payRow['created_at'] = now();
                        }
                        DB::table('payments')->insert($payRow);
                    }
                }

                if ($jobId !== null && Schema::hasTable('jobs')) {
                    $jobUpd = [];
                    if (Schema::hasColumn('jobs', 'payment_mode')) {
                        $jobUpd['payment_mode'] = $paymentMode;
                    }
                    if (Schema::hasColumn('jobs', 'status')) {
                        $jobUpd['status'] = 'Completed';
                    }
                    if (Schema::hasColumn('jobs', 'updated_at')) {
                        $jobUpd['updated_at'] = now();
                    }
                    if ($jobUpd !== []) {
                        DB::table('jobs')->where('id', $jobId)->update($jobUpd);
                    }
                }

                sst_refresh_jobs_after_invoice((int) ($jobId ?? 0));

                $this->logCpInvoiceCreated($request, $empId, $newInvId, $invoiceNumber);

                return $newInvId;
            });

            $invoiceNumber = (string) DB::table('invoices')->where('id', $newId)->value('invoice_number');
        } catch (\Throwable $e) {
            report($e);

            return back()->withInput()->with('error', 'Invoice could not be saved. Please try again.');
        }

        $msg = $postAction === 'save'
            ? 'Invoice '.$invoiceNumber.' saved.'
            : 'Invoice '.$invoiceNumber.' created. Print view is not wired in FlowOS yet — open it from your billing tool or All Invoices.';

        return $this->redirectAfterStore($role)->with('success', $msg);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function loadCpPreJob(int $jobId): ?array
    {
        $q = DB::table('jobs as j')
            ->leftJoin('customers as c', 'c.id', '=', 'j.customer_id')
            ->leftJoin('divisions as d', 'd.id', '=', 'j.division_id')
            ->where('j.id', $jobId)
            ->select([
                'j.id',
                'j.customer_id',
                'j.job_number',
                'j.total_amount',
                'c.name as customer_name',
                'c.mobile',
                'c.area',
                'd.short_code',
                'd.name as division_name',
                'd.id as div_id',
            ]);

        $row = $q->first();
        if ($row === null) {
            return null;
        }

        return (array) $row;
    }

    private function logCpInvoiceCreated(Request $request, int $employeeId, int $invoiceId, string $invoiceNumber): void
    {
        if (! Schema::hasTable('activity_log')) {
            return;
        }

        $payload = [
            'employee_id' => $employeeId,
            'action' => 'create_invoice',
            'module' => 'invoices',
            'record_id' => $invoiceId,
            'details' => 'Created CP invoice: '.$invoiceNumber,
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
}
