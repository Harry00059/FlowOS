<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\InvoiceDocumentLoader;
use App\Support\InvoicePdfToken;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Schema;

class InvoicePdfController extends Controller
{
    public function __invoke(Request $request, int $invoice): Response|RedirectResponse
    {
        $token = trim((string) $request->query('t', ''));

        if ($invoice <= 0 || $token === '') {
            return redirect()->route('invoices.index');
        }

        if (! InvoicePdfToken::verify($token, $invoice)) {
            abort(403, 'This link has expired or is invalid.');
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
        $company = InvoiceDocumentLoader::loadCompanySettings();

        // HTML for Dompdf must stay as Blade (server-rendered string). Not an Inertia/Vue page.
        $html = view('invoices.pdf', [
            'inv' => $inv,
            'items' => $items,
            'payments' => $payments,
            'cs' => $company,
        ])->render();

        $options = new Options;
        $options->setIsRemoteEnabled(true);
        $options->setDefaultFont('DejaVu Sans');
        $options->setChroot(base_path());

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();
        $pdf = $dompdf->output();

        $safeNum = preg_replace('/[^a-zA-Z0-9\-]/', '_', (string) ($inv['invoice_number'] ?? (string) $invoice));

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="Invoice_'.$safeNum.'.pdf"',
            'Content-Length' => (string) strlen($pdf),
            'Cache-Control' => 'private, max-age=0, must-revalidate',
            'Pragma' => 'public',
        ]);
    }
}
