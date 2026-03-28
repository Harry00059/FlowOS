<aside
    id="shell-main-sidebar"
    class="{{ trim('admin-sidebar shell-sidebar '.($shellSidebarAsideClass ?? '')) }}"
    aria-label="{{ $shellSidebarAsideLabel ?? 'Main navigation' }}"
>
    <div class="admin-sidebar-brand">
        <div class="admin-sidebar-logo{{ ($brandLogoUrl ?? '') !== '' ? ' admin-sidebar-logo--image' : '' }}">
            @if (($brandLogoUrl ?? '') !== '')
                <img src="{{ $brandLogoUrl }}" alt="" width="36" height="36" decoding="async">
            @else
                S
            @endif
        </div>
        <div class="shell-sidebar-label shell-sidebar-label--brand">
            <div class="admin-sidebar-title">SST Ventures</div>
            <div class="admin-sidebar-sub">{{ $shellSidebarSubtitle ?? 'Operations' }}</div>
        </div>
    </div>
    <nav class="admin-sidebar-nav" aria-label="{{ $shellSidebarNavLabel ?? 'Admin' }}">
        @foreach (($shellNav ?? $adminNav ?? []) as $item)
            <a href="{{ $item['href'] }}" class="admin-nav-link shell-sidebar__item {{ $item['active'] ? 'active' : '' }}">
                @include('admin.partials.sidebar_icon', ['icon' => $item['icon']])
                <span class="shell-sidebar-label">{{ $item['label'] }}</span>
            </a>
        @endforeach
    </nav>
    <div class="admin-sidebar-footer">
        <div class="admin-sidebar-user" role="group" aria-label="Signed in as">
            <div class="admin-sidebar-avatar">{{ $shellUserInitials }}</div>
            <div class="admin-sidebar-user-text shell-sidebar-label shell-sidebar-label--user">
                <div class="admin-sidebar-user-name">{{ $shellUserName }}</div>
                <div class="admin-sidebar-user-role">{{ $shellUserRoleLabel }}</div>
            </div>
        </div>
        <x-logout-button variant="sidebar">
            <svg class="admin-nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <path d="M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/>
            </svg>
            <span class="shell-sidebar-label">Sign out</span>
        </x-logout-button>
    </div>
</aside>
