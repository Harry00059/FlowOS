<?php

/**
 * Role-driven shell: sidebar/topbar view names, feature flags, mobile nav items.
 * Route names must exist; ShellLayoutComposer resolves hrefs and active state.
 */
return [
    'admin' => [
        'sidebar' => 'admin.partials.sidebar',
        'topbar' => 'admin.partials.topbar',
        'sidebar_defaults' => [],
        'features' => [
            'command_center' => true,
            'shell_transitions' => true,
            'shell_animations' => true,
        ],
        'mobile_nav' => [
            ['key' => 'dashboard', 'route' => 'admin.dashboard', 'label' => 'Home', 'icon' => 'home'],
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
        'sidebar' => 'employee.partials.sidebar',
        'topbar' => 'employee.partials.topbar',
        'sidebar_defaults' => [],
        'features' => [
            'command_center' => false,
            'shell_transitions' => true,
            'shell_animations' => true,
        ],
        'mobile_nav' => [
            ['key' => 'dashboard', 'route' => 'employee.dashboard', 'label' => 'Home', 'icon' => 'home'],
            ['key' => 'jobs', 'route' => 'employee.jobs.index', 'label' => 'Jobs', 'icon' => 'jobs'],
            ['key' => 'invoices', 'route' => 'invoices.index', 'label' => 'Bills', 'icon' => 'bills'],
            ['key' => 'expenses', 'route' => 'employee.expenses.index', 'label' => 'Spend', 'icon' => 'spend'],
            ['key' => 'customers-directory', 'route' => 'employee.customers.index', 'label' => 'People', 'icon' => 'people'],
            ['type' => 'logout', 'label' => 'Out', 'icon' => 'logout'],
        ],
    ],
    'accountant' => [
        'sidebar' => 'accountant.partials.sidebar',
        'topbar' => 'accountant.partials.topbar',
        'sidebar_defaults' => [],
        'features' => [
            'command_center' => true,
            'shell_transitions' => true,
            'shell_animations' => true,
        ],
        'mobile_nav' => [
            ['key' => 'dashboard', 'route' => 'accountant.dashboard', 'label' => 'Home', 'icon' => 'grid'],
            ['key' => 'customers', 'route' => 'accountant.customers.index', 'label' => 'Customers', 'icon' => 'customers'],
            ['key' => 'invoices', 'route' => 'invoices.index', 'label' => 'Bills', 'icon' => 'bills_alt'],
            ['type' => 'logout', 'label' => 'Out', 'icon' => 'logout'],
        ],
    ],
    'hr' => [
        'sidebar' => 'hr.partials.sidebar',
        'topbar' => 'hr.partials.topbar',
        'sidebar_defaults' => ['active' => 'dashboard'],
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
