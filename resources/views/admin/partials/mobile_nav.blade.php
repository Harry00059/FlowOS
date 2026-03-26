@php
    $active = $active ?? 'dashboard';
@endphp
<nav class="mobile-bottom-nav" aria-label="Mobile primary">
    <a href="{{ route('admin.dashboard') }}" class="mob-nav-item {{ $active === 'dashboard' ? 'active' : '' }}">
        <svg class="mob-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
            <path d="M3 9l9-7 9 7v11a2 2 0 01-2 2H5a2 2 0 01-2-2z"/><path d="M9 22V12h6v10"/>
        </svg>
        Home
    </a>
    <a href="{{ url('/admin/jobs') }}" class="mob-nav-item {{ $active === 'jobs' ? 'active' : '' }}">
        <svg class="mob-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
            <path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 01-2 2H5a2 2 0 01-2-2V5a2 2 0 012-2h11"/>
        </svg>
        Jobs
    </a>
    <a href="{{ url('/admin/approve-day') }}" class="mob-nav-item {{ $active === 'approve-day' ? 'active' : '' }}">
        <svg class="mob-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
            <path d="M22 11.08V12a10 10 0 11-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/>
        </svg>
        Approve
    </a>
    <a href="{{ route('admin.employees.index') }}" class="mob-nav-item {{ $active === 'employees' ? 'active' : '' }}">
        <svg class="mob-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
            <path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/>
            <path d="M23 21v-2a4 4 0 00-3-3.87"/><path d="M16 3.13a4 4 0 010 7.75"/>
        </svg>
        Team
    </a>
    <a href="{{ url('/logout') }}" class="mob-nav-item">
        <svg class="mob-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
            <path d="M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/>
        </svg>
        Out
    </a>
</nav>
