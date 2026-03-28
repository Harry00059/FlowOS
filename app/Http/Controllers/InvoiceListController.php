<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\InvoiceListService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class InvoiceListController extends Controller
{
    public function __construct(
        private readonly InvoiceListService $invoiceListService,
    ) {}

    public function index(Request $request): Response
    {
        return Inertia::render('Invoices/Index', $this->invoiceListService->indexPayload($request));
    }

    /**
     * @deprecated Use InvoiceListService::employeeCanMutate()
     */
    public static function employeeCanMutate(object $inv, int $empId): bool
    {
        return InvoiceListService::employeeCanMutate($inv, $empId);
    }

    /**
     * @deprecated Use InvoiceListService::employeeCanDelete()
     */
    public static function employeeCanDelete(object $inv, int $empId): bool
    {
        return InvoiceListService::employeeCanDelete($inv, $empId);
    }

    /**
     * @deprecated Use InvoiceListService::pdfUrl()
     */
    public static function pdfUrl(int $invoiceId): string
    {
        return InvoiceListService::pdfUrl($invoiceId);
    }

    /**
     * @deprecated Use InvoiceListService::waUrl()
     */
    public static function waUrl(?string $mobile, string $invoiceNumber, float $finalTotal, float $balance, string $pdfUrl): ?string
    {
        return InvoiceListService::waUrl($mobile, $invoiceNumber, $finalTotal, $balance, $pdfUrl);
    }
}
