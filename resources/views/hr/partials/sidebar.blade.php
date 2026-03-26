@php
    $active = $active ?? '';
@endphp

<aside class="hr-sidebar" aria-label="HR navigation">
    <div class="hr-sb-brand">
        <div class="hr-sb-logo">S</div>
        <div>
            <div class="hr-sb-title">SST Ventures</div>
            <div class="hr-sb-sub">HR Panel</div>
        </div>
    </div>
    <div class="hr-sb-section">
        <div class="hr-sb-label">Navigation</div>
        <a href="{{ route('hr.dashboard') }}" class="hr-sb-item {{ $active === 'dashboard' ? 'active' : '' }}">
            <svg class="hr-sb-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/>
                <rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>
            </svg>
            Dashboard
        </a>
        <a href="{{ route('admin.employees.index') }}" class="hr-sb-item {{ $active === 'employees' ? 'active' : '' }}">
            <svg class="hr-sb-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/>
                <path d="M23 21v-2a4 4 0 00-3-3.87"/><path d="M16 3.13a4 4 0 010 7.75"/>
            </svg>
            Employees
        </a>
    </div>
    <a href="{{ route('account.password.edit') }}" class="hr-sb-password {{ $active === 'password' ? 'active' : '' }}">
        <svg class="hr-sb-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="16" height="16" aria-hidden="true">
            <rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0110 0v4"/>
        </svg>
        Change Password
    </a>
    <div class="hr-sb-footer">
        <div class="hr-sb-user">
            <div class="hr-sb-avatar">{{ strtoupper(substr(auth()->user()->name, 0, 2)) }}</div>
            <div>
                <div class="hr-sb-user-name">{{ auth()->user()->name }}</div>
                <div class="hr-sb-sub">HR</div>
            </div>
            <a href="{{ url('/logout') }}" class="hr-sb-logout">Logout</a>
        </div>
    </div>
</aside>
