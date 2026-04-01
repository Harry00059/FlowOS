<?php

namespace App\Support;

/**
 * Accountant shell navigation (minimal until full finance UI is migrated).
 */
class AccountantSidebarNav
{
    /**
     * @param  'dashboard'|'flowos'|'customers'|'invoices'|null  $active
     * @return list<array{href: string, label: string, active: bool, icon: string}>
     */
    public static function items(?string $active = null): array
    {
        return [
            [
                'href' => route('accountant.dashboard'),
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
                'href' => route('accountant.customers.index'),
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
        ];
    }
}
