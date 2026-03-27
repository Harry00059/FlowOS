@php
    use App\Support\HrSidebarNav;

    $active = $active ?? 'dashboard';
    $shellNav = HrSidebarNav::items($active);
@endphp
@include('layouts.partials.shell-sidebar', [
    'shellSidebarSubtitle' => 'HR Panel',
    'shellSidebarAsideLabel' => 'HR navigation',
    'shellSidebarNavLabel' => 'HR',
])
