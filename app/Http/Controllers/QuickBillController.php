<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\InvoiceDocumentLoader;
use App\Services\InvoiceListService;
use App\Services\QuickBillService;
use App\Support\AccountantSidebarNav;
use App\Support\AdminSidebarNav;
use App\Support\BrandLogo;
use App\Support\EmployeeSidebarNav;
use App\Support\InvoicePdfToken;
use App\Support\InvoicePresentation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

class QuickBillController extends Controller
{
    public function __construct(
        private readonly QuickBillService $quickBillService,
    ) {}

    public function create(Request $request): Response|RedirectResponse
    {
        $redirect = $this->ensureCanQuickBill($request);
        if ($redirect !== null) {
            return $redirect;
        }

        if (! Schema::hasTable('invoices')) {
            abort(500, 'Invoices table is not available.');
        }

        $role = (string) ($request->user()->role ?? '');

        return Inertia::render('Invoices/QuickBill', array_merge($this->shellForRole($role), [
            'internalUrls' => [
                'quickBillStore' => route('invoices.quick-bill.store', [], false),
                'quickBill' => route('invoices.quick-bill', [], false),
                'invoicesIndex' => route('invoices.index', [], false),
            ],
        ]));
    }

    public function store(Request $request): RedirectResponse
    {
        $redirect = $this->ensureCanQuickBill($request);
        if ($redirect !== null) {
            return $redirect;
        }

        if (! Schema::hasTable('invoices')) {
            return back()->withInput()->with('error', 'Invoices table is not available.');
        }

        $request->validate([
            'cust_name' => ['required', 'string', 'max:255'],
            'cust_mobile' => ['nullable', 'string', 'max:32'],
            'payment_mode' => ['required', 'string', 'in:cash,gpay,neft,n_a'],
            'gst_enabled' => ['sometimes', 'boolean'],
            'notes' => ['nullable', 'string', 'max:65535'],
            'item_name' => ['required', 'array', 'min:1'],
            'item_name.*' => ['nullable', 'string', 'max:500'],
            'item_qty' => ['required', 'array'],
            'item_qty.*' => ['nullable', 'integer', 'min:1'],
            'item_price' => ['required', 'array'],
            'item_price.*' => ['nullable', 'numeric', 'min:0'],
            'item_vendor' => ['nullable', 'array'],
            'item_vendor.*' => ['nullable', 'string', 'max:255'],
            'item_cost' => ['nullable', 'array'],
            'item_cost.*' => ['nullable', 'numeric', 'min:0'],
        ]);

        $empId = (int) $request->user()->getAuthIdentifier();

        try {
            $result = $this->quickBillService->save($request, $empId);
        } catch (\InvalidArgumentException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            report($e);

            return back()->withInput()->with('error', 'Could not save bill. Please try again.');
        }

        if ($result['needs_approval']) {
            return redirect()
                ->route('invoices.index', ['q' => $result['invoice_number']])
                ->with('success', 'Invoice '.$result['invoice_number'].' submitted for approval.');
        }

        return redirect()
            ->route('invoices.quick-print', ['invoice' => $result['invoice_id'], 'new' => true])
            ->with('success', 'Invoice '.$result['invoice_number'].' saved.');
    }

    public function receipt(Request $request, int $invoice): Response
    {
        if (! Schema::hasTable('invoices')) {
            abort(404);
        }

        if ($invoice <= 0) {
            abort(404);
        }

        $inv = InvoiceDocumentLoader::loadInvoiceRow($invoice);
        if ($inv === null) {
            abort(404);
        }

        if (Schema::hasColumn('invoices', 'is_deleted') && (int) ($inv['is_deleted'] ?? 0) === 1) {
            abort(404);
        }

        if (! $this->userCanViewInvoice($request, $inv)) {
            abort(403);
        }

        $items = InvoiceDocumentLoader::loadItemsAll($invoice);
        $cs = InvoiceDocumentLoader::loadCompanySettings();

        $role = (string) ($request->user()->role ?? '');
        $pdfUrl = route('invoices.pdf', ['invoice' => $invoice, 't' => InvoicePdfToken::make($invoice)]);
        $finalTotal = (float) ($inv['final_total'] ?? 0);
        $balance = (float) ($inv['balance'] ?? 0);
        $waUrl = InvoiceListService::waUrl(
            isset($inv['mobile']) ? (string) $inv['mobile'] : null,
            (string) ($inv['invoice_number'] ?? ''),
            $finalTotal,
            $balance,
            $pdfUrl
        );

        $paymentModeLbl = InvoicePresentation::PAYMENT_MODE_LABELS[$inv['payment_mode'] ?? ''] ?? 'Cash';
        $paymentStatus = (string) ($inv['payment_status'] ?? 'pending');
        $receiptStatusLabel = match ($paymentStatus) {
            'paid' => 'PAID',
            'partial' => 'PARTIAL',
            'pending_approval' => 'AWAITING APPROVAL',
            default => 'PENDING',
        };
        $receiptStatusClass = match ($paymentStatus) {
            'paid' => 'text-emerald-600',
            'partial' => 'text-amber-600',
            'pending_approval' => 'text-amber-700',
            default => 'text-slate-600',
        };

        $createdAt = $inv['created_at'] ?? now();
        $tagline = trim((string) ($cs['receipt_tagline'] ?? ''));
        if ($tagline === '') {
            $tagline = 'CCTV · IT Service · Computer Sales';
        }

        return Inertia::render('Invoices/QuickPrint', array_merge($this->shellForRole($role), [
            'inv' => $inv,
            'items' => $items,
            'cs' => $cs,
            'brandLogoUrl' => BrandLogo::publicUrl(),
            'pdfUrl' => $pdfUrl,
            'waUrl' => $waUrl,
            'paymentModeLbl' => $paymentModeLbl,
            'receiptStatusLabel' => $receiptStatusLabel,
            'receiptStatusClass' => $receiptStatusClass,
            'createdAt' => $createdAt,
            'tagline' => $tagline,
            'autoPrint' => $request->boolean('new'),
            'internalUrls' => [
                'quickBill' => route('invoices.quick-bill', [], false),
            ],
        ]));
    }

    /**
     * @param  array<string, mixed>  $inv
     */
    private function userCanViewInvoice(Request $request, array $inv): bool
    {
        $role = (string) ($request->user()->role ?? '');
        if ($role === 'admin' || $role === 'accountant') {
            return true;
        }

        $empId = (int) $request->user()->getAuthIdentifier();
        $createdBy = (int) ($inv['created_by'] ?? 0);
        $assignedTo = (int) ($inv['job_assigned_to'] ?? 0);
        $jobId = (int) ($inv['job_id'] ?? 0);

        return $createdBy === $empId || ($jobId > 0 && $assignedTo === $empId);
    }

    private function ensureCanQuickBill(Request $request): ?RedirectResponse
    {
        $role = (string) ($request->user()->role ?? '');
        if ($role === 'admin' || $role === 'accountant') {
            return null;
        }

        if ($role === 'employee' && empty(session('can_quick_bill'))) {
            return redirect()
                ->route('employee.dashboard')
                ->with('error', 'You do not have permission to use Quick Bill.');
        }

        return null;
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
}
