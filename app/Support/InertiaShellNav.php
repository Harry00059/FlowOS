<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Default sidebar rail for Inertia pages (Phase 2). Page-specific props named `shellNav` override this merge.
 */
final class InertiaShellNav
{
    /**
     * @return list<array{href: string, label: string, active: bool, icon: string}>
     */
    public static function forRequest(Request $request): array
    {
        $user = $request->user();
        if ($user === null) {
            return [];
        }

        $role = isset($user->role) ? (string) $user->role : 'employee';
        $role = in_array($role, ['admin', 'employee', 'accountant', 'hr'], true) ? $role : 'employee';
        $name = $request->route()?->getName();

        return match ($role) {
            'admin' => AdminSidebarNav::items(self::adminActive($name)),
            'employee' => EmployeeSidebarNav::items(self::employeeActive($name)),
            'accountant' => AccountantSidebarNav::items(self::accountantActive($name)),
            'hr' => HrSidebarNav::items(self::hrActive($name)),
            default => [],
        };
    }

    private static function adminActive(?string $routeName): ?string
    {
        if ($routeName === null) {
            return null;
        }

        return match (true) {
            $routeName === 'admin.dashboard' => 'dashboard',
            $routeName === 'admin.jobs.index' => 'jobs',
            str_starts_with((string) $routeName, 'admin.customers.') => 'customers',
            $routeName === 'invoices.index' => 'invoices',
            str_starts_with((string) $routeName, 'admin.approve-day') => 'approve-day',
            str_starts_with((string) $routeName, 'admin.checklists.') => 'checklists',
            str_starts_with((string) $routeName, 'admin.employees.') => 'employees',
            str_starts_with((string) $routeName, 'admin.password-reset-requests.') => 'password-resets',
            $routeName === 'admin.reports.index' => 'reports',
            str_starts_with((string) $routeName, 'admin.expenses.') => 'expenses',
            str_starts_with((string) $routeName, 'admin.settings.') => 'settings',
            str_starts_with((string) $routeName, 'admin.cp-rates.') => 'settings',
            default => null,
        };
    }

    private static function employeeActive(?string $routeName): ?string
    {
        if ($routeName === null) {
            return null;
        }

        return match (true) {
            $routeName === 'employee.dashboard' => 'dashboard',
            str_starts_with((string) $routeName, 'employee.jobs.') => 'jobs',
            $routeName === 'invoices.index' => 'invoices',
            str_starts_with((string) $routeName, 'employee.expenses.') => 'expenses',
            $routeName === 'employee.customers.index' => 'customers-directory',
            str_starts_with((string) $routeName, 'employee.customers.create')
                || str_starts_with((string) $routeName, 'employee.customers.edit') => 'customers',
            default => null,
        };
    }

    private static function accountantActive(?string $routeName): ?string
    {
        if ($routeName === null) {
            return null;
        }

        return match (true) {
            str_starts_with((string) $routeName, 'accountant.dashboard') => 'dashboard',
            str_starts_with((string) $routeName, 'accountant.customers.') => 'customers',
            $routeName === 'invoices.index' => 'invoices',
            default => null,
        };
    }

    private static function hrActive(?string $routeName): ?string
    {
        if ($routeName === null) {
            return null;
        }

        return match (true) {
            str_starts_with((string) $routeName, 'hr.dashboard') => 'dashboard',
            str_starts_with((string) $routeName, 'admin.employees.') => 'employees',
            str_starts_with((string) $routeName, 'account.password') => 'password',
            default => null,
        };
    }
}
