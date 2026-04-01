<?php

use App\Support\InertiaShellNav;

/**
 * Role-driven app chrome for Inertia: feature flags + mobile bottom nav.
 * Sidebar rail uses {@see InertiaShellNav} (shared) + per-page overrides.
 */
return [
    'admin' => [
        'features' => [
            'command_center' => true,
            'shell_transitions' => true,
            'shell_animations' => true,
        ],
        'mobile_nav' => [
            ['key' => 'dashboard', 'route' => 'admin.dashboard', 'label' => 'Home', 'icon' => 'home'],
            ['key' => 'flowos', 'route' => 'flowos.oracle', 'label' => 'Flow OS', 'icon' => 'oracle'],
            ['key' => 'jobs', 'route' => 'admin.jobs.index', 'label' => 'Jobs', 'icon' => 'jobs'],
            ['key' => 'invoices', 'route' => 'invoices.index', 'label' => 'Bills', 'icon' => 'bills'],
            ['key' => 'reports', 'route' => 'admin.reports.index', 'label' => 'Reports', 'icon' => 'reports'],
            ['key' => 'expenses', 'route' => 'admin.expenses.index', 'label' => 'Spend', 'icon' => 'spend'],
            ['key' => 'approve-day', 'route' => 'admin.approve-day', 'label' => 'Approve', 'icon' => 'approve'],
            ['key' => 'employees', 'route' => 'admin.employees.index', 'label' => 'Team', 'icon' => 'team'],
            ['key' => 'settings', 'route' => 'admin.settings.index', 'label' => 'Settings', 'icon' => 'settings'],
            ['type' => 'logout', 'label' => 'Out', 'icon' => 'logout'],
        ],
    ],
    'employee' => [
        'features' => [
            'command_center' => false,
            'shell_transitions' => true,
            'shell_animations' => true,
        ],
        'mobile_nav' => [
            ['key' => 'dashboard', 'route' => 'employee.dashboard', 'label' => 'Home', 'icon' => 'home'],
            ['key' => 'flowos', 'route' => 'flowos.oracle', 'label' => 'Flow OS', 'icon' => 'oracle'],
            ['key' => 'jobs', 'route' => 'employee.jobs.index', 'label' => 'Jobs', 'icon' => 'jobs'],
            ['key' => 'invoices', 'route' => 'invoices.index', 'label' => 'Bills', 'icon' => 'bills'],
            ['key' => 'expenses', 'route' => 'employee.expenses.index', 'label' => 'Spend', 'icon' => 'spend'],
            ['key' => 'customers-directory', 'route' => 'employee.customers.index', 'label' => 'People', 'icon' => 'people'],
            ['type' => 'logout', 'label' => 'Out', 'icon' => 'logout'],
        ],
    ],
    'accountant' => [
        'features' => [
            'command_center' => true,
            'shell_transitions' => true,
            'shell_animations' => true,
        ],
        'mobile_nav' => [
            ['key' => 'dashboard', 'route' => 'accountant.dashboard', 'label' => 'Home', 'icon' => 'grid'],
            ['key' => 'flowos', 'route' => 'flowos.oracle', 'label' => 'Flow OS', 'icon' => 'oracle'],
            ['key' => 'customers', 'route' => 'accountant.customers.index', 'label' => 'Customers', 'icon' => 'customers'],
            ['key' => 'invoices', 'route' => 'invoices.index', 'label' => 'Bills', 'icon' => 'bills_alt'],
            ['type' => 'logout', 'label' => 'Out', 'icon' => 'logout'],
        ],
    ],
    'hr' => [
        'features' => [
            'command_center' => false,
            'shell_transitions' => true,
            'shell_animations' => true,
        ],
        'mobile_nav' => [
            ['key' => 'dashboard', 'route' => 'hr.dashboard', 'label' => 'Home', 'icon' => 'grid'],
            ['key' => 'employees', 'route' => 'admin.employees.index', 'label' => 'Team', 'icon' => 'team'],
            ['key' => 'password', 'route' => 'account.password.edit', 'label' => 'Password', 'icon' => 'password'],
            ['type' => 'logout', 'label' => 'Out', 'icon' => 'logout'],
        ],
    ],
];
