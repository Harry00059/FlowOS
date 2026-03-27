<?php

namespace App\Support;

/**
 * HR shell navigation (same item shape as admin / employee sidebars).
 */
class HrSidebarNav
{
    /**
     * @param  'dashboard'|'employees'|'password'|null  $active
     * @return list<array{href: string, label: string, active: bool, icon: string}>
     */
    public static function items(?string $active = null): array
    {
        return [
            [
                'href' => route('hr.dashboard'),
                'label' => 'Dashboard',
                'active' => $active === 'dashboard',
                'icon' => 'dashboard',
            ],
            [
                'href' => route('admin.employees.index'),
                'label' => 'Employees',
                'active' => $active === 'employees',
                'icon' => 'employees',
            ],
            [
                'href' => route('account.password.edit'),
                'label' => 'Change password',
                'active' => $active === 'password',
                'icon' => 'key',
            ],
        ];
    }
}
