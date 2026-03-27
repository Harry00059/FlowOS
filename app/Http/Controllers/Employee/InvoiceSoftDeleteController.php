<?php

declare(strict_types=1);

namespace App\Http\Controllers\Employee;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Soft-delete invoice (is_deleted = 1). Employees only; creator or assignee of linked job.
 * Allowed only when no payments recorded (amount_paid ≈ 0).
 */
class InvoiceSoftDeleteController extends Controller
{
    public function __invoke(Request $request, int $invoice): RedirectResponse
    {
        $toDashboard = fn (): RedirectResponse => redirect()->route('employee.dashboard');

        if (! Schema::hasTable('invoices')) {
            return $toDashboard()->with('error', 'Invoices are not available.');
        }

        if (! Schema::hasColumn('invoices', 'is_deleted')) {
            return $toDashboard()->with('error', 'Soft delete is not supported.');
        }

        $empId = (int) $request->user()->getAuthIdentifier();

        $inv = $this->loadInvoiceForDelete($invoice);

        if ($inv === null || (int) ($inv['is_deleted'] ?? 0) === 1) {
            return $toDashboard()->with('error', 'Invoice not found.');
        }

        if (! $this->canSoftDelete($empId, $inv)) {
            return $toDashboard()->with('error', 'You cannot delete this invoice.');
        }

        if ((float) ($inv['amount_paid'] ?? 0) > 0.00001) {
            return $toDashboard()->with('error', 'Invoice has payments recorded. It cannot be deleted.');
        }

        try {
            $update = ['is_deleted' => 1];
            if (Schema::hasColumn('invoices', 'updated_at')) {
                $update['updated_at'] = now();
            }

            $affected = DB::table('invoices')
                ->where('id', $invoice)
                ->where(function ($q) {
                    $q->where('amount_paid', 0)->orWhereNull('amount_paid');
                })
                ->update($update);

            if ($affected !== 1) {
                return $toDashboard()->with('error', 'Invoice could not be deleted. Please try again.');
            }

            sst_refresh_jobs_after_invoice((int) ($inv['job_id'] ?? 0));

            $this->logActivity($request, $empId, $invoice);

            return $toDashboard()->with('success', 'Invoice deleted.');
        } catch (\Throwable $e) {
            report($e);

            return $toDashboard()->with('error', 'Invoice could not be deleted. Please try again.');
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    private function loadInvoiceForDelete(int $invoiceId): ?array
    {
        $q = DB::table('invoices as i')
            ->where('i.id', $invoiceId);

        if (Schema::hasTable('jobs')) {
            $q->leftJoin('jobs as j', 'j.id', '=', 'i.job_id')
                ->select([
                    'i.id',
                    'i.created_by',
                    'i.job_id',
                    'i.amount_paid',
                    'i.is_deleted',
                    'j.assigned_to as job_assigned_to',
                ]);
        } else {
            $q->select([
                'i.id',
                'i.created_by',
                'i.job_id',
                'i.amount_paid',
                'i.is_deleted',
                DB::raw('NULL as job_assigned_to'),
            ]);
        }

        $row = $q->first();

        return $row === null ? null : (array) $row;
    }

    /**
     * @param  array<string, mixed>  $inv
     */
    private function canSoftDelete(int $empId, array $inv): bool
    {
        if ((int) ($inv['created_by'] ?? 0) === $empId) {
            return true;
        }

        if (empty($inv['job_id'])) {
            return false;
        }

        return (int) ($inv['job_assigned_to'] ?? 0) === $empId;
    }

    private function logActivity(Request $request, int $employeeId, int $invoiceId): void
    {
        if (! Schema::hasTable('activity_log')) {
            return;
        }

        $payload = [
            'employee_id' => $employeeId,
            'action' => 'delete_invoice',
            'module' => 'invoices',
            'record_id' => $invoiceId,
            'details' => 'Soft-deleted invoice ID '.$invoiceId,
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
}
