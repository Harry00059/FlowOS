<header class="admin-topbar">
    <div class="admin-topbar-titles">
        <div class="admin-topbar-title">
            Good {{ $greetingPeriod }}, {{ auth()->user()->name }} 👋
        </div>
        <div class="admin-topbar-sub">
            <span class="admin-live-dot" aria-hidden="true"></span>
            Live · {{ now()->format('l, d F Y') }}
        </div>
    </div>
    <div class="admin-topbar-center">
        <div class="admin-cmd-hint" role="search">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>
            </svg>
            <span>Search jobs, customers…</span>
            <span class="admin-cmd-kbd">⌘K</span>
        </div>
    </div>
    <div class="admin-topbar-right">
        <a href="{{ url('/logout') }}" class="admin-tb-btn" title="Sign out" aria-label="Sign out">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <path d="M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/>
            </svg>
        </a>
    </div>
</header>
