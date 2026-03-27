<header class="admin-topbar accountant-topbar" role="banner">
    <div class="admin-topbar-titles">
        <div class="admin-topbar-title">
            Finance · {{ auth()->user()->name }}
        </div>
        <div class="admin-topbar-sub">
            <span class="admin-live-dot" aria-hidden="true"></span>
            {{ now()->format('l, d F Y') }} · totals &amp; collections
        </div>
    </div>
    <div class="admin-topbar-center">
        <div
            class="command-center-wrap"
            data-api-url="{{ route('command.search') }}"
            role="search"
        >
            <div class="command-center-bar">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>
                </svg>
                <input
                    type="search"
                    class="command-input"
                    id="commandCenterInput"
                    name="q"
                    placeholder="Search invoices, customers, jobs…"
                    autocomplete="off"
                    data-api-url="{{ route('command.search') }}"
                    data-role="{{ auth()->user()->role ?? 'accountant' }}"
                    aria-label="Command search"
                    aria-controls="commandResults"
                />
                <span class="command-kbd" aria-hidden="true">⌘K</span>
            </div>
            <div id="commandResults" class="command-results" role="listbox" aria-label="Search results"></div>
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
