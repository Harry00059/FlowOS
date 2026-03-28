{{--
  Invoice list (and related) — same global shell as layouts.shell (sidebar + app topbar + mobile nav),
  but content uses @yield only: no default breadcrumb. Inner chrome (legacy-style title bar) lives in the view.
--}}
<!DOCTYPE html>
<html lang="en">
<head>
    @include('layouts.partials.shell-head')
    <script>
        window.__FLOWOS_SHELL__ = @json($shellClientConfig ?? []);
    </script>
    @stack('styles')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="app-shell role-shell role-shell--{{ $shellRole }} has-mobile-nav min-h-dvh text-gray-200 antialiased @yield('body_class')" data-role="{{ $shellRole }}" data-sidebar="expanded" data-density="default" data-mobile-sidebar="closed">
@include('layouts.partials.shell-sidebar-state')
@include($shellSidebar, $shellSidebarData)
<div class="shell-mobile-sidebar-overlay" data-shell-mobile-overlay aria-hidden="true"></div>

<div class="admin-main">
    @include($shellTopbar)

    <div class="admin-page flowos-page inv-shell-page">
        @yield('content')
    </div>

    @include('layouts.partials.shell-footer')
</div>

<x-shell.mobile-nav :items="$mobileNavItems" />
<x-toast />
@stack('scripts')
</body>
</html>
