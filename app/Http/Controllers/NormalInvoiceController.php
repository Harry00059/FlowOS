<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Helpers\ApiResponse;
use App\Http\Requests\InvoicesTodayForCustomerRequest;
use App\Http\Requests\StoreNormalInvoiceRequest;
use App\Services\InvoiceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class NormalInvoiceController extends Controller
{
    public function __construct(
        private readonly InvoiceService $invoiceService,
    ) {}

    public function create(Request $request): View|RedirectResponse
    {
        return $this->invoiceService->normalCreatePage($request);
    }

    public function todayForCustomer(InvoicesTodayForCustomerRequest $request): JsonResponse
    {
        $payload = $this->invoiceService->todayInvoicesPayload($request);
        if (($payload['status'] ?? '') === 'forbidden') {
            return ApiResponse::error('Forbidden.', 403);
        }

        return ApiResponse::success($payload['rows'] ?? []);
    }

    public function store(StoreNormalInvoiceRequest $request): RedirectResponse
    {
        return $this->invoiceService->normalStore($request, $request->validated());
    }
}
