<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\InvoiceViewService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class InvoiceController extends Controller
{
    public function __construct(
        private readonly InvoiceViewService $invoiceViewService,
    ) {}

    public function show(Request $request, string $invoice): View
    {
        return $this->invoiceViewService->show($request, $invoice);
    }
}
