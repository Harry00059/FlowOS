{{--
  Shell topbar layers. Command zone reserved (empty) for Step 6 ⌘K; sidebar mode from body[data-sidebar] only.
--}}
<header class="admin-topbar employee-topbar shell-topbar" data-shell-topbar role="banner">
    <div class="shell-topbar__titles admin-topbar-titles">
        <div class="admin-topbar-title">
            {{ $employeeTopbarTitle ?? 'My tasks' }}
        </div>
        <div class="admin-topbar-sub">
            <span class="admin-live-dot" aria-hidden="true"></span>
            {{ now()->format('l, d F Y') }}
        </div>
    </div>
    @include('layouts.partials.shell-topbar-command-slot')
    <div class="shell-topbar__actions admin-topbar-right">
        <x-logout-button variant="topbar" title="Sign out" aria-label="Sign out">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <path d="M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/>
            </svg>
        </x-logout-button>
    </div>
</header>
