<?php

namespace App\Support;

/**
 * Main admin shell navigation (shared dashboard + inner pages).
 */
class AdminSidebarNav
{
    /**
     * @param  'dashboard'|'flowos'|'customers'|'employees'|'password-resets'|'expenses'|'invoices'|'jobs'|'approve-day'|'checklists'|'reports'|'settings'|null  $active
     * @return list<array{href: string, label: string, active: bool, icon: string}>
     */
    public static function items(?string $active = null): array
    {
        return [
            [
                'href' => route('admin.dashboard'),
                'label' => 'Dashboard',
                'active' => $active === 'dashboard',
                'icon' => 'dashboard',
            ],
            [
                'href' => route('flowos.oracle'),
                'label' => 'Flow OS',
                'active' => $active === 'flowos',
                'icon' => 'oracle',
            ],
            [
                'href' => route('admin.jobs.index'),
                'label' => 'Jobs',
                'active' => $active === 'jobs',
                'icon' => 'jobs',
            ],
            [
                'href' => route('admin.customers.index'),
                'label' => 'Customers',
                'active' => $active === 'customers',
                'icon' => 'customers',
            ],
            [
                'href' => route('invoices.index'),
                'label' => 'Invoices',
                'active' => $active === 'invoices',
                'icon' => 'invoices',
            ],
            [
                'href' => route('admin.approve-day'),
                'label' => "Today's approval",
                'active' => $active === 'approve-day',
                'icon' => 'approve',
            ],
            [
                'href' => route('admin.checklists.index'),
                'label' => 'Job checklists',
                'active' => $active === 'checklists',
                'icon' => 'checklist',
            ],
            [
                'href' => route('admin.employees.index'),
                'label' => 'Employees',
                'active' => $active === 'employees',
                'icon' => 'employees',
            ],
            [
                'href' => route('admin.password-reset-requests.index'),
                'label' => 'Password resets',
                'active' => $active === 'password-resets',
                'icon' => 'key',
            ],
            [
                'href' => route('admin.reports.index'),
                'label' => 'Reports',
                'active' => $active === 'reports',
                'icon' => 'reports',
            ],
            [
                'href' => route('admin.expenses.index'),
                'label' => 'Expenses',
                'active' => $active === 'expenses',
                'icon' => 'expenses',
            ],
            [
                'href' => route('admin.settings.index'),
                'label' => 'Settings',
                'active' => $active === 'settings',
                'icon' => 'settings',
            ],
        ];
    }
}
