<?php

declare(strict_types=1);

namespace App\Services;

use App\Helpers\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * JSON invoice payment actions (bulk mark paid, record payment).
 */
class InvoicePaymentService
{
    /** Safety cap when applying bulk mark paid to all filtered rows */
    private const MAX_BULK_ALL_MATCHING = 500;

    public function __invoke(Request $request, array $validated): JsonResponse
    {
        if (! Schema::hasTable('invoices')) {
            return $this->jsonError('Invoices are not available.', 503);
        }

        $action = trim((string) ($validated['action'] ?? ''));

        return match ($action) {
            'bulk_mark_paid' => $this->bulkMarkPaid($request, $validated),
            'record_payment' => $this->recordPayment($request, $validated),
            default => $this->jsonError('Unknown action.'),
        };
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function bulkMarkPaid(Request $request, array $validated): JsonResponse
    {
        $role = (string) ($request->user()->role ?? '');
        if (! in_array($role, ['admin', 'accountant'], true)) {
            return $this->jsonError('Permission denied.', 403);
        }

        if (filter_var($validated['all_matching'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $filters = is_array($validated['filters'] ?? null) ? $validated['filters'] : [];
            $filterRequest = Request::create($request->url(), 'GET', $filters);
            $filterRequest->setUserResolver($request->getUserResolver());
            $ids = app(InvoiceListService::class)->matchingInvoiceIds(
                $filterRequest,
                self::MAX_BULK_ALL_MATCHING + 1,
            );
            if ($ids === []) {
                return $this->jsonError('No invoices match these filters.');
            }
            if (count($ids) > self::MAX_BULK_ALL_MATCHING) {
                return $this->jsonError(
                    'Too many invoices (over '.self::MAX_BULK_ALL_MATCHING.'). Narrow your filters first.',
                    422,
                );
            }
        } else {
            $rawIds = array_filter(array_map('intval', explode(',', (string) $validated['ids'])));
            $ids = array_values(array_unique($rawIds));
            if ($ids === []) {
                return $this->jsonError('No invoice IDs provided.');
            }
        }

        $empId = (int) $request->user()->getAuthIdentifier();

        try {
            $updated = DB::transaction(function () use ($ids, $empId, $request): int {
                $count = 0;
                foreach ($ids as $invId) {
                    if ($invId <= 0) {
                        continue;
                    }

                    $row = DB::table('invoices')->where('id', $invId)->first();
                    if ($row === null) {
                        continue;
                    }
                    $inv = (array) $row;
                    if (Schema::hasColumn('invoices', 'is_deleted') && (int) ($inv['is_deleted'] ?? 0) === 1) {
                        continue;
                    }

                    $balance = (float) ($inv['balance'] ?? 0);
                    if ($balance <= 0) {
                        continue;
                    }

                    $customerId = (int) ($inv['customer_id'] ?? 0);

                    $this->insertPaymentRowFlexible(
                        $invId,
                        $customerId,
                        $balance,
                        'full',
                        'cash',
                        $empId,
                        'Bulk marked as paid',
                        null,
                    );

                    $invUpd = [
                        'amount_paid' => (float) ($inv['final_total'] ?? 0),
                        'balance' => 0,
                        'payment_status' => 'paid',
                    ];
                    if (Schema::hasColumn('invoices', 'updated_at')) {
                        $invUpd['updated_at'] = now();
                    }
                    DB::table('invoices')->where('id', $invId)->update($invUpd);

                    sst_touch_job_for_invoice_id($invId);
                    sst_sync_job_total_for_invoice($invId);

                    $this->logActivity($request, $empId, 'bulk_mark_paid', $invId, 'Bulk marked as paid — invoice ID '.$invId);

                    $count++;
                }

                return $count;
            });
        } catch (\Throwable $e) {
            report($e);

            return $this->jsonError('Database error during bulk update.', 500);
        }

        return ApiResponse::success(['updated' => $updated], 'Bulk update completed.');
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function recordPayment(Request $request, array $validated): JsonResponse
    {
        $invoiceId = (int) $validated['invoice_id'];
        $amount = round((float) $validated['amount'], 2);
        $paymentMode = $validated['payment_mode'];
        $paymentType = $validated['payment_type'];
        $reference = trim((string) ($validated['reference'] ?? ''));
        $notes = trim((string) ($validated['notes'] ?? ''));

        $inv = InvoiceDocumentLoader::loadInvoiceRow($invoiceId);
        if ($inv === null) {
            return $this->jsonError('Invoice not found.');
        }

        if (Schema::hasColumn('invoices', 'is_deleted') && (int) ($inv['is_deleted'] ?? 0) === 1) {
            return $this->jsonError('Invoice not found.');
        }

        $role = (string) ($request->user()->role ?? '');
        $empId = (int) $request->user()->getAuthIdentifier();

        if ($role === 'employee' && ! InvoiceListService::employeeCanMutate((object) $inv, $empId)) {
            return $this->jsonError('Permission denied.', 403);
        }

        try {
            DB::transaction(function () use (
                $invoiceId,
                $inv,
                $amount,
                $paymentMode,
                $paymentType,
                $reference,
                $notes,
                $empId,
                $request,
            ): void {
                $customerId = (int) ($inv['customer_id'] ?? 0);

                $this->insertPaymentRowFlexible(
                    $invoiceId,
                    $customerId,
                    $amount,
                    $paymentType,
                    $paymentMode,
                    $empId,
                    $notes !== '' ? $notes : null,
                    $reference !== '' ? $reference : null,
                );

                $newPaid = round((float) ($inv['amount_paid'] ?? 0) + $amount, 2);
                $finalTotal = (float) ($inv['final_total'] ?? 0);
                $newBalance = max(0.0, round($finalTotal - $newPaid, 2));
                $newStatus = $newBalance <= 0 ? 'paid' : ($newPaid > 0 ? 'partial' : 'pending');

                $upd = [
                    'amount_paid' => $newPaid,
                    'balance' => $newBalance,
                    'payment_status' => $newStatus,
                    'payment_mode' => $paymentMode,
                ];
                if (Schema::hasColumn('invoices', 'updated_at')) {
                    $upd['updated_at'] = now();
                }
                DB::table('invoices')->where('id', $invoiceId)->update($upd);

                sst_touch_job_for_invoice_id($invoiceId);
                sst_sync_job_total_for_invoice($invoiceId);

                $invNo = (string) ($inv['invoice_number'] ?? (string) $invoiceId);
                $this->logActivity(
                    $request,
                    $empId,
                    'record_payment',
                    $invoiceId,
                    'Payment ₹'.$amount.' recorded for invoice '.$invNo,
                );
            });
        } catch (\Throwable $e) {
            report($e);

            return $this->jsonError('Could not record payment.', 500);
        }

        $inv = InvoiceDocumentLoader::loadInvoiceRow($invoiceId);
        $newPaid = (float) ($inv['amount_paid'] ?? 0);
        $newBalance = (float) ($inv['balance'] ?? 0);
        $newStatus = (string) ($inv['payment_status'] ?? 'pending');

        return ApiResponse::success([
            'new_paid' => $newPaid,
            'new_balance' => $newBalance,
            'payment_status' => $newStatus,
        ], '₹'.$amount.' recorded successfully.');
    }

    private function insertPaymentRowFlexible(
        int $invoiceId,
        int $customerId,
        float $amount,
        string $paymentType,
        string $paymentMode,
        int $receivedBy,
        ?string $notes,
        ?string $reference,
    ): void {
        if (! Schema::hasTable('payments')) {
            return;
        }

        $pay = [
            'invoice_id' => $invoiceId,
            'customer_id' => $customerId,
            'amount' => $amount,
            'payment_type' => $paymentType,
            'payment_mode' => $paymentMode,
            'received_by' => $receivedBy,
        ];
        if (Schema::hasColumn('payments', 'notes')) {
            $pay['notes'] = $notes ?? '';
        }
        if (Schema::hasColumn('payments', 'reference')) {
            $pay['reference'] = $reference ?? '';
        }
        if (Schema::hasColumn('payments', 'created_at')) {
            $pay['created_at'] = now();
        }

        $filtered = [];
        foreach ($pay as $k => $v) {
            if (Schema::hasColumn('payments', $k)) {
                $filtered[$k] = $v;
            }
        }
        if ($filtered !== []) {
            DB::table('payments')->insert($filtered);
        }
    }

    private function logActivity(Request $request, int $employeeId, string $action, int $recordId, string $details): void
    {
        if (! Schema::hasTable('activity_log')) {
            return;
        }

        $payload = [
            'employee_id' => $employeeId,
            'action' => $action,
            'module' => 'invoices',
            'record_id' => $recordId,
            'details' => $details,
            'ip_address' => $request->ip(),
        ];
        if (Schema::hasColumn('activity_log', 'created_at')) {
            $payload['created_at'] = now();
        }

        try {
            DB::table('activity_log')->insert($payload);
        } catch (\Throwable) {
            //
        }
    }

    private function jsonError(string $message, int $status = 400): JsonResponse
    {
        return ApiResponse::error($message, $status);
    }
}
