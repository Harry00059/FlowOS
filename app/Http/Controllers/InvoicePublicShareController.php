<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\InvoiceDocumentLoader;
use App\Support\BrandLogo;
use App\Support\InvoicePdfToken;
use App\Support\InvoicePresentation;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Token-verified public invoice HTML (no login). Parity with legacy public share / print view.
 */
class InvoicePublicShareController extends Controller
{
    public function __invoke(Request $request, int $invoice): Response
    {
        $token = trim((string) $request->query('t', ''));

        if ($invoice <= 0 || $token === '') {
            abort(400, 'Invalid link. Please request a new one from SST Ventures.');
        }

        if (! InvoicePdfToken::verify($token, $invoice)) {
            abort(403, 'This link has expired or is invalid. Please request a new one from SST Ventures.');
        }

        if (! Schema::hasTable('invoices')) {
            abort(404);
        }

        $inv = InvoiceDocumentLoader::loadInvoiceRow($invoice);
        if ($inv === null) {
            abort(404, 'Invoice not found.');
        }

        if (Schema::hasColumn('invoices', 'is_deleted') && (int) ($inv['is_deleted'] ?? 0) === 1) {
            abort(404, 'Invoice not found.');
        }

        $items = InvoiceDocumentLoader::loadItems($invoice);
        $payments = InvoiceDocumentLoader::loadPayments($invoice);
        $cs = InvoiceDocumentLoader::loadCompanySettings();

        $pdfUrl = route('invoices.pdf', ['invoice' => $invoice, 't' => $token]);
        $paymentStatus = (string) ($inv['payment_status'] ?? 'pending');
        $psLabel = InvoicePresentation::PAYMENT_STATUS_LABELS[$paymentStatus]
            ?? InvoicePresentation::PAYMENT_STATUS_LABELS['pending'];
        $paymentModeLbl = InvoicePresentation::PAYMENT_MODE_LABELS[$inv['payment_mode'] ?? '']
            ?? 'Unknown';
        $chrome = InvoicePresentation::paymentStatusChrome($inv);
        $divColor = InvoicePresentation::divisionTextColor($inv['short_code'] ?? null);
        $createdAt = Carbon::parse($inv['created_at'] ?? now());

        $balanceLabel = match ($paymentStatus) {
            'paid' => 'Fully Paid',
            'partial' => 'Remaining Balance',
            default => 'Amount Due',
        };
        $balanceAmountDisplay = $paymentStatus === 'paid'
            ? InvoicePresentation::money((float) ($inv['final_total'] ?? 0))
            : InvoicePresentation::money((float) ($inv['balance'] ?? 0));

        $autoPrint = $request->has('print');

        $chromeTw = InvoicePresentation::paymentStatusChromeTw($paymentStatus, false);
        $divTw = InvoicePresentation::divisionTextTw($inv['short_code'] ?? null, false);

        return Inertia::render('Invoices/PublicShare', [
            'inv' => $inv,
            'items' => $items,
            'payments' => $payments,
            'cs' => $cs,
            'brandLogoUrl' => BrandLogo::publicUrl(),
            'pdfUrl' => $pdfUrl,
            'psLabel' => $psLabel,
            'paymentModeLbl' => $paymentModeLbl,
            'chrome' => $chrome,
            'divColor' => $divColor,
            'createdAtLabel' => $createdAt->format('d M Y'),
            'balanceLabel' => $balanceLabel,
            'balanceAmountDisplay' => $balanceAmountDisplay,
            'autoPrint' => $autoPrint,
            'chromeTw' => $chromeTw,
            'divTw' => $divTw,
        ])->rootView('guest');
    }
}
