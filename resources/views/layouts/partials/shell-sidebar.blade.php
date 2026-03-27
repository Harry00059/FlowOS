@php
    /** @var list<array{href: string, label: string, active: bool, icon: string}> $navItems */
    $navItems = $shellNav ?? $adminNav ?? [];
    $asideClass = trim('admin-sidebar '.($shellSidebarAsideClass ?? ''));
    $subtitle = $shellSidebarSubtitle ?? 'Operations';
    $asideAria = $shellSidebarAsideLabel ?? 'Main navigation';
    $navAria = $shellSidebarNavLabel ?? 'Admin';
@endphp
<aside class="{{ $asideClass }}" aria-label="{{ $asideAria }}">
    <div class="admin-sidebar-brand">
        <div class="admin-sidebar-logo{{ ($brandLogoUrl ?? '') !== '' ? ' admin-sidebar-logo--image' : '' }}">
            @if (($brandLogoUrl ?? '') !== '')
                <img src="{{ $brandLogoUrl }}" alt="" width="36" height="36" decoding="async">
            @else
                S
            @endif
        </div>
        <div>
            <div class="admin-sidebar-title">SST Ventures</div>
            <div class="admin-sidebar-sub">{{ $subtitle }}</div>
        </div>
    </div>
    <nav class="admin-sidebar-nav" aria-label="{{ $navAria }}">
        @foreach ($navItems as $item)
            <a href="{{ $item['href'] }}" class="admin-nav-link {{ $item['active'] ? 'active' : '' }}">
                @include('admin.partials.sidebar_icon', ['icon' => $item['icon']])
                {{ $item['label'] }}
            </a>
        @endforeach
    </nav>
    <div class="admin-sidebar-footer">
        <div class="admin-sidebar-user" role="group" aria-label="Signed in as">
            <div class="admin-sidebar-avatar">{{ strtoupper(substr(auth()->user()->name, 0, 2)) }}</div>
            <div class="admin-sidebar-user-text">
                <div class="admin-sidebar-user-name">{{ auth()->user()->name }}</div>
                <div class="admin-sidebar-user-role">{{ ucfirst(auth()->user()->role ?? '') }}</div>
            </div>
        </div>
        <x-logout-button variant="sidebar">
            <svg class="admin-nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <path d="M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/>
            </svg>
            Sign out
        </x-logout-button>
    </div>
</aside>
