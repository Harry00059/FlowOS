<?php

namespace App\Support;

/**
 * Main admin shell navigation (shared dashboard + inner pages).
 */
class AdminSidebarNav
{
    /**
     * @param  'dashboard'|'employees'|'jobs'|'approve-day'|'reports'|null  $active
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
                'href' => url('/admin/jobs'),
                'label' => 'Jobs',
                'active' => $active === 'jobs',
                'icon' => 'jobs',
            ],
            [
                'href' => url('/admin/approve-day'),
                'label' => "Today's approval",
                'active' => $active === 'approve-day',
                'icon' => 'approve',
            ],
            [
                'href' => route('admin.employees.index'),
                'label' => 'Employees',
                'active' => $active === 'employees',
                'icon' => 'employees',
            ],
            [
                'href' => url('/admin/reports'),
                'label' => 'Reports',
                'active' => $active === 'reports',
                'icon' => 'reports',
            ],
        ];
    }
}
