@include('layouts.partials.shell-sidebar', [
    'shellNav' => \App\Support\AccountantSidebarNav::items($active ?? 'dashboard'),
    'shellSidebarSubtitle' => 'Finance',
    'shellSidebarAsideLabel' => 'Accountant navigation',
    'shellSidebarNavLabel' => 'Accountant',
])
