<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Employee;
use App\Services\InvoiceListService;

/**
 * Row-level abilities for the invoice list (query-builder rows, not Eloquent Invoice models).
 */
final class InvoiceListRowPolicy
{
    public function editRow(Employee $user, object $invoiceRow): bool
    {
        if (($user->role ?? '') !== 'employee') {
            return false;
        }

        return InvoiceListService::employeeCanMutate($invoiceRow, (int) $user->id);
    }

    public function deleteRow(Employee $user, object $invoiceRow): bool
    {
        if (($user->role ?? '') !== 'employee') {
            return false;
        }

        return InvoiceListService::employeeCanDelete($invoiceRow, (int) $user->id);
    }

    public function payRow(Employee $user, object $invoiceRow): bool
    {
        $ps = (string) ($invoiceRow->payment_status ?? '');
        if ($ps === 'paid') {
            return false;
        }
        $bal = (float) ($invoiceRow->balance ?? 0);
        if ($bal <= 0.01) {
            return false;
        }
        $role = (string) ($user->role ?? '');
        if ($role !== 'employee') {
            return in_array($role, ['admin', 'accountant'], true);
        }

        return $this->editRow($user, $invoiceRow);
    }
}
