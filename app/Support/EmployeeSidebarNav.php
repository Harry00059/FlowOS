<?php

namespace App\Support;

/**
 * Employee shell navigation (field / operations roles).
 */
class EmployeeSidebarNav
{
    /**
     * @param  'dashboard'|'flowos'|'jobs'|'invoices'|'expenses'|'customers'|'customers-directory'|null  $active
     * @return list<array{href: string, label: string, active: bool, icon: string}>
     */
    public static function items(?string $active = null): array
    {
        return [
            [
                'href' => route('employee.dashboard'),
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
                'href' => route('employee.jobs.index'),
                'label' => 'My jobs',
                'active' => $active === 'jobs',
                'icon' => 'jobs',
            ],
            [
                'href' => route('invoices.index'),
                'label' => 'Invoices',
                'active' => $active === 'invoices',
                'icon' => 'invoices',
            ],
            [
                'href' => route('employee.expenses.index'),
                'label' => 'My expenses',
                'active' => $active === 'expenses',
                'icon' => 'expenses',
            ],
            [
                'href' => route('employee.customers.index'),
                'label' => 'Customers',
                'active' => $active === 'customers-directory',
                'icon' => 'customers',
            ],
            [
                'href' => route('employee.customers.create'),
                'label' => 'New customer',
                'active' => $active === 'customers',
                'icon' => 'customers',
            ],
        ];
    }
}
