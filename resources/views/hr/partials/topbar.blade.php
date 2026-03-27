<header class="admin-topbar hr-topbar" role="banner">
    <div class="admin-topbar-titles">
        <div class="admin-topbar-title">
            People · {{ auth()->user()->name }}
        </div>
        <div class="admin-topbar-sub">
            <span class="admin-live-dot" aria-hidden="true"></span>
            HR workspace · {{ now()->format('l, d F Y') }}
        </div>
    </div>
    <div class="admin-topbar-right">
        <x-logout-button variant="topbar" title="Sign out" aria-label="Sign out">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <path d="M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/>
            </svg>
        </x-logout-button>
    </div>
</header>
