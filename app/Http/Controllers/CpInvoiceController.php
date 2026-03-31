<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Helpers\ApiResponse;
use App\Http\Requests\InvoicesTodayForCustomerRequest;
use App\Http\Requests\StoreCpInvoiceRequest;
use App\Services\Kairon\Guards\KaironGuardedInvoiceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CpInvoiceController extends Controller
{
    public function __construct(
        private readonly KaironGuardedInvoiceService $invoiceService,
    ) {}

    public function create(Request $request): Response|RedirectResponse
    {
        $payload = $this->invoiceService->cpCreatePagePayload($request);
        if ($payload instanceof RedirectResponse) {
            return $payload;
        }

        return Inertia::render('Invoices/CpCreate', $payload);
    }

    public function todayForCustomer(InvoicesTodayForCustomerRequest $request): JsonResponse
    {
        $payload = $this->invoiceService->todayInvoicesPayload($request);
        if (($payload['status'] ?? '') === 'forbidden') {
            return ApiResponse::error('Forbidden.', 403);
        }

        return ApiResponse::success($payload['rows'] ?? []);
    }

    public function store(StoreCpInvoiceRequest $request): RedirectResponse
    {
        return $this->invoiceService->cpStore($request, $request->validated());
    }
}
