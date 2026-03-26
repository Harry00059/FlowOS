<aside class="admin-sidebar" aria-label="Main navigation">
    <div class="admin-sidebar-brand">
        <div class="admin-sidebar-logo">S</div>
        <div>
            <div class="admin-sidebar-title">SST Ventures</div>
            <div class="admin-sidebar-sub">Operations</div>
        </div>
    </div>
    <nav class="admin-sidebar-nav" aria-label="Admin">
        @foreach ($adminNav as $item)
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
        <a href="{{ url('/logout') }}" class="admin-nav-link">
            <svg class="admin-nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <path d="M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/>
            </svg>
            Sign out
        </a>
    </div>
</aside>
