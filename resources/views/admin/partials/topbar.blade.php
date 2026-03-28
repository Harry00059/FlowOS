{{--
  Shell topbar layers: shell-topbar (chrome) | shell-topbar__titles | shell-topbar__command | shell-topbar__actions.
  Layout mode: read document.body[data-sidebar] only — topbar does not own sidebar state.
  Step 6: ⌘K command palette attaches under data-shell-command-root.
--}}
<header class="admin-topbar shell-topbar" data-shell-topbar role="banner">
    <div class="shell-topbar__titles admin-topbar-titles">
        <div class="admin-topbar-title">
            Good {{ $greetingPeriod ?? \App\Support\AdminGreeting::period() }}, {{ $shellUserName }} 👋
        </div>
        <div class="admin-topbar-sub">
            <span class="admin-live-dot" aria-hidden="true"></span>
            Live · {{ now()->format('l, d F Y') }}
        </div>
    </div>
    @include('layouts.partials.shell-topbar-command-inline', [
        'searchPlaceholder' => 'Search jobs, customers…',
    ])
    <div class="shell-topbar__actions admin-topbar-right">
        <x-logout-button variant="topbar" title="Sign out" aria-label="Sign out">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <path d="M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/>
            </svg>
        </x-logout-button>
    </div>
</header>
