<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\InvoicePaymentActionRequest;
use App\Services\Kairon\Guards\KaironGuardedInvoicePaymentService;
use Illuminate\Http\JsonResponse;

/**
 * JSON API: bulk mark paid (admin/accountant) and record payment (authorized users).
 */
class InvoicePaymentActionController extends Controller
{
    public function __invoke(InvoicePaymentActionRequest $request, KaironGuardedInvoicePaymentService $service): JsonResponse
    {
        return $service($request, $request->validated());
    }
}
