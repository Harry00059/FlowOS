<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\InvoiceViewService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class InvoiceController extends Controller
{
    public function __construct(
        private readonly InvoiceViewService $invoiceViewService,
    ) {}

    public function show(Request $request, string $invoice): Response
    {
        return Inertia::render('Invoices/Show', $this->invoiceViewService->showPayload($request, $invoice));
    }
}
