<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\AccountantSidebarNav;
use App\Support\AdminSidebarNav;
use App\Support\BrandLogo;
use App\Support\EmployeeSidebarNav;
use App\Support\InvoicePdfToken;
use App\Support\InvoicePresentation;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;

class InvoiceViewService
{
    /**
     * @return array<string, mixed>
     */
    public function showPayload(Request $request, string $invoice): array
    {
        if (! Schema::hasTable('invoices')) {
            abort(404);
        }

        $invoiceId = InvoiceDocumentLoader::resolveInvoiceId($invoice);
        if ($invoiceId === null) {
            abort(404);
        }

        $inv = InvoiceDocumentLoader::loadInvoiceRow($invoiceId);
        if ($inv === null) {
            abort(404);
        }

        if (Schema::hasColumn('invoices', 'is_deleted') && (int) ($inv['is_deleted'] ?? 0) === 1) {
            abort(404);
        }

        if (! $this->userCanViewInvoice($request, $inv)) {
            abort(403);
        }

        $items = InvoiceDocumentLoader::loadItems($invoiceId);
        $payments = InvoiceDocumentLoader::loadPayments($invoiceId);
        $cs = InvoiceDocumentLoader::loadCompanySettings();

        $role = (string) ($request->user()->role ?? '');
        $pdfUrl = route('invoices.pdf', ['invoice' => $invoiceId, 't' => InvoicePdfToken::make($invoiceId)]);
        $finalTotal = (float) ($inv['final_total'] ?? 0);
        $balance = (float) ($inv['balance'] ?? 0);
        $waUrl = InvoiceListService::waUrl(
            isset($inv['mobile']) ? (string) $inv['mobile'] : null,
            (string) ($inv['invoice_number'] ?? ''),
            $finalTotal,
            $balance,
            $pdfUrl
        );

        $jobId = (int) ($inv['job_id'] ?? 0);
        $jobNumber = $inv['job_number'] ?? null;
        $jobUrl = null;
        if ($jobId > 0 && $jobNumber !== null && trim((string) $jobNumber) !== '') {
            $jobUrl = $role === 'admin'
                ? route('admin.jobs.index', ['q' => (string) $jobNumber])
                : route('employee.jobs.show', $jobId);
        }

        $paymentStatus = (string) ($inv['payment_status'] ?? 'pending');
        $psLabel = InvoicePresentation::PAYMENT_STATUS_LABELS[$paymentStatus]
            ?? InvoicePresentation::PAYMENT_STATUS_LABELS['pending'];
        $paymentModeLbl = InvoicePresentation::PAYMENT_MODE_LABELS[$inv['payment_mode'] ?? '']
            ?? 'Unknown';
        $chrome = InvoicePresentation::paymentStatusChrome($inv);
        $divColor = InvoicePresentation::divisionTextColor($inv['short_code'] ?? null);
        $createdAt = Carbon::parse($inv['created_at'] ?? now())->format('d M Y');

        $balanceLabel = match ($paymentStatus) {
            'paid' => 'Fully Paid',
            'partial' => 'Remaining Balance',
            default => 'Amount Due',
        };
        $balanceAmountDisplay = $paymentStatus === 'paid'
            ? InvoicePresentation::money((float) ($inv['final_total'] ?? 0))
            : InvoicePresentation::money((float) ($inv['balance'] ?? 0));

        $chromeTw = InvoicePresentation::paymentStatusChromeTw($paymentStatus, true);
        $divTw = InvoicePresentation::divisionTextTw($inv['short_code'] ?? null, true);

        return array_merge($this->shellForRole($role), [
            'inv' => $inv,
            'items' => $items,
            'payments' => $payments,
            'cs' => $cs,
            'role' => $role,
            'invoiceId' => $invoiceId,
            'pdfUrl' => $pdfUrl,
            'waUrl' => $waUrl,
            'jobUrl' => $jobUrl,
            'jobNumber' => $jobNumber,
            'brandLogoUrl' => BrandLogo::publicUrl(),
            'psLabel' => $psLabel,
            'paymentModeLbl' => $paymentModeLbl,
            'chrome' => $chrome,
            'divColor' => $divColor,
            'createdAt' => $createdAt,
            'isNew' => $request->boolean('new'),
            'balanceLabel' => $balanceLabel,
            'balanceAmountDisplay' => $balanceAmountDisplay,
            'chromeTw' => $chromeTw,
            'divTw' => $divTw,
            'invoicesIndexUrl' => route('invoices.index', [], false),
        ]);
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
}
