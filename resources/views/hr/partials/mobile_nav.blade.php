@php
    $active = $active ?? 'dashboard';
@endphp
<nav class="mobile-bottom-nav hr-mobile-nav" aria-label="HR mobile">
    <a href="{{ route('hr.dashboard') }}" class="mob-nav-item {{ $active === 'dashboard' ? 'active' : '' }}">
        <svg class="mob-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
            <rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/>
            <rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>
        </svg>
        Home
    </a>
    <a href="{{ route('admin.employees.index') }}" class="mob-nav-item {{ $active === 'employees' ? 'active' : '' }}">
        <svg class="mob-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
            <path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/>
            <path d="M23 21v-2a4 4 0 00-3-3.87"/><path d="M16 3.13a4 4 0 010 7.75"/>
        </svg>
        Team
    </a>
    <a href="{{ route('account.password.edit') }}" class="mob-nav-item {{ $active === 'password' ? 'active' : '' }}">
        <svg class="mob-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
            <rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0110 0v4"/>
        </svg>
        Password
    </a>
    <a href="{{ url('/logout') }}" class="mob-nav-item">
        <svg class="mob-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
            <path d="M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/>
        </svg>
        Out
    </a>
</nav>
