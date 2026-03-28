@include('layouts.partials.shell-sidebar', [
    'shellNav' => \App\Support\HrSidebarNav::items($active ?? 'dashboard'),
    'shellSidebarSubtitle' => 'HR Panel',
    'shellSidebarAsideLabel' => 'HR navigation',
    'shellSidebarNavLabel' => 'HR',
])
