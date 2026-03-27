@php
    use App\Support\AccountantSidebarNav;

    $active = $active ?? 'dashboard';
    $shellNav = AccountantSidebarNav::items($active);
@endphp
@include('layouts.partials.shell-sidebar', [
    'shellSidebarSubtitle' => 'Finance',
    'shellSidebarAsideLabel' => 'Accountant navigation',
    'shellSidebarNavLabel' => 'Accountant',
])
