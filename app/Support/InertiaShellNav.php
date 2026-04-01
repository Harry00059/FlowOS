<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Default sidebar rail for Inertia pages (Phase 2). Page-specific props named `shellNav` override this merge.
 *
 * `shellNavAi` — Optional secondary rail (e.g. future AI-only links). Oracle lives in the primary sidebar as “Flow OS”.
 */
final class InertiaShellNav
{
    /**
     * Secondary AI rail items. Empty by default so the shell is one nav story (Flow OS is on {@see AdminSidebarNav} / employee / accountant).
     *
     * @return list<array{href: string, label: string, active: bool, icon: string}>
     */
    public static function aiItemsForRequest(Request $request): array
    {
        unset($request);

        return [];
    }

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
            $routeName === 'flowos.oracle' => 'flowos',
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
            $routeName === 'flowos.oracle' => 'flowos',
            str_starts_with((string) $routeName, 'employee.jobs.') => 'jobs',
            $routeName === 'invoices.index' => 'invoices',
            str_starts_with((string) $routeName, 'employee.expenses.') => 'expenses',
            $routeName === 'employee.customers.index' => 'customers-directory',
            str_starts_with((string) $routeName, 'employee.customers.create')
                || str_starts_with((string) $routeName, 'employee.customers.edit') => 'customers',
            str_starts_with((string) $routeName, 'crm.customers.') => 'customers-directory',
            str_starts_with((string) $routeName, 'cctv-quotations.') => 'dashboard',
            str_starts_with((string) $routeName, 'account.password') => 'dashboard',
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
            $routeName === 'flowos.oracle' => 'flowos',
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

    /**
     * Active key for {@see RoleLayout::mobileNavItems()} (must match `roles.*.mobile_nav[].key`).
     */
    public static function mobileNavActiveKey(Request $request): string
    {
        $user = $request->user();
        if ($user === null) {
            return '';
        }

        $role = isset($user->role) ? (string) $user->role : 'employee';
        $role = in_array($role, ['admin', 'employee', 'accountant', 'hr'], true) ? $role : 'employee';
        $routeName = $request->route()?->getName();
        $sidebar = match ($role) {
            'admin' => self::adminActive($routeName),
            'employee' => self::employeeActive($routeName),
            'accountant' => self::accountantActive($routeName),
            'hr' => self::hrActive($routeName),
            default => null,
        };

        return self::mapSidebarKeyToMobileNavKey($role, $sidebar);
    }

    /**
     * Sidebar rail keys do not always match mobile_nav keys (e.g. employee customer forms).
     *
     * @param  string|null  $sidebar  Key from {@see adminActive()} / {@see employeeActive()}, etc.
     */
    private static function mapSidebarKeyToMobileNavKey(string $role, ?string $sidebar): string
    {
        if ($sidebar === null || $sidebar === '') {
            return '';
        }

        /** @var array<string, array<string, string>> */
        $map = [
            'employee' => [
                'customers' => 'customers-directory',
            ],
        ];

        return $map[$role][$sidebar] ?? $sidebar;
    }
}
