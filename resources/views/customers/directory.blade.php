@extends('layouts.shell', [
    'mobileNavActive' => $mobileNavActive,
])

@section('title', 'Customers — SST Ventures OS')

@php
    use App\Support\WhatsAppNumber;
    use Illuminate\Support\Str;

    /** @var array<string, array{label: string, color: string, bg: string, id: int}> */
    $divMeta = [
        'GC' => ['label' => 'Greenchip Solutions', 'color' => '#FFEE32', 'bg' => 'rgba(255,238,50,.15)', 'id' => 1],
        'CP' => ['label' => 'Cards & Printers', 'color' => '#7C3AED', 'bg' => 'rgba(124,58,237,.15)', 'id' => 2],
        'DC' => ['label' => 'Digital Copier', 'color' => '#059669', 'bg' => 'rgba(5,150,105,.15)', 'id' => 3],
        'AU' => ['label' => 'Automation', 'color' => '#D97706', 'bg' => 'rgba(217,119,6,.15)', 'id' => 4],
    ];

    $crmUrl = fn (int $id): string => route('crm.customers.show', $id);
    $adminProfileUrl = fn (int $id): string => route('admin.customers.show', $id);
    $jobCreateUrl = fn (object $c): string => route('employee.jobs.create', [
        'customer_id' => $c->id,
        'customer_name' => $c->name ?? '',
    ]);

    $sortLabels = ['name' => 'Name A–Z', 'jobs' => 'Most jobs', 'created' => 'Newest first'];
    $focus = $focus ?? '';

    $statLink = function (?string $statFocus) use ($routeName, $search, $division, $sort): string {
        return route($routeName, array_filter([
            'q' => $search !== '' ? $search : null,
            'div' => $division !== '' ? $division : null,
            'sort' => $sort !== 'name' ? $sort : null,
            'focus' => $statFocus,
            'page' => 1,
        ], fn ($v) => $v !== null && $v !== ''));
    };

    $rowNavigateUrl = fn (object $c): string => ($role === 'admin')
        ? $adminProfileUrl((int) $c->id)
        : $crmUrl((int) $c->id);
@endphp

@push('styles')
    <style>
        .cust-dir-enhanced { --cd-radius: 14px; }
        @keyframes cust-dir-fade-in {
            from { opacity: 0; transform: translateY(6px); }
            to { opacity: 1; transform: translateY(0); }
        }
        @keyframes cust-dir-stat-in {
            from { opacity: 0; transform: translateY(8px); }
            to { opacity: 1; transform: translateY(0); }
        }
        @media (prefers-reduced-motion: reduce) {
            .cust-dir-enhanced .cd-animate-in,
            .cust-dir-enhanced .cd-stat-animate { animation: none !important; }
        }
        .cust-dir-enhanced .cd-animate-in { animation: cust-dir-fade-in .45s ease-out both; }
        .cust-dir-enhanced .cd-stat-animate { animation: cust-dir-stat-in .4s ease-out both; }
        .cust-dir-enhanced .cd-stat-animate:nth-child(1) { animation-delay: .03s; }
        .cust-dir-enhanced .cd-stat-animate:nth-child(2) { animation-delay: .08s; }
        .cust-dir-enhanced .cd-stat-animate:nth-child(3) { animation-delay: .13s; }

        .cust-dir-enhanced .cd-filter-bar {
            display: flex;
            gap: 10px;
            margin-bottom: 16px;
            flex-wrap: wrap;
            align-items: center;
        }
        .cust-dir-enhanced .cd-search-wrap { position: relative; flex: 1; min-width: 200px; display: flex; align-items: center; gap: 8px; }
        .cust-dir-enhanced .cd-search-wrap input {
            flex: 1;
            min-width: 100px;
            padding: 9px 14px;
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 8px;
            color: var(--text);
            font-size: .85rem;
            font-family: inherit;
        }
        .cust-dir-enhanced .cd-search-wrap input:focus { outline: none; border-color: var(--accent); box-shadow: 0 0 0 2px var(--accent-bg); }
        .cust-dir-enhanced .cd-search-wrap input:focus-visible { outline: 2px solid var(--accent); outline-offset: 2px; }
        .cust-dir-enhanced .cd-search-wrap .cd-search-icon { color: var(--muted); flex-shrink: 0; }
        .cust-dir-enhanced .cd-filter-chips { display: flex; gap: 8px; flex-wrap: wrap; }
        .cust-dir-enhanced .cd-chip {
            padding: 7px 14px;
            border-radius: 20px;
            font-size: .78rem;
            font-weight: 600;
            cursor: pointer;
            border: 1px solid var(--border);
            background: var(--surface);
            color: var(--muted);
            text-decoration: none;
            transition: border-color .15s, color .15s, background .15s;
        }
        .cust-dir-enhanced .cd-chip:hover, .cust-dir-enhanced .cd-chip.active { border-color: var(--accent); color: var(--accent); background: var(--accent-bg); }
        .cust-dir-enhanced .cd-chip.cp.active { border-color: #7C3AED; color: #a78bfa; background: rgba(124,58,237,.1); }
        .cust-dir-enhanced .cd-chip.dc.active { border-color: #059669; color: #34d399; background: rgba(5,150,105,.1); }
        .cust-dir-enhanced .cd-chip.au.active { border-color: #D97706; color: #fbbf24; background: rgba(217,119,6,.1); }
        .cust-dir-enhanced .cd-sort-select {
            padding: 8px 12px;
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 8px;
            color: var(--text);
            font-size: .82rem;
            font-family: inherit;
            cursor: pointer;
        }
        .cust-dir-enhanced .cd-sort-select:focus { outline: none; border-color: var(--accent); }

        .cust-dir-enhanced .cd-stats-row {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 14px;
            margin-bottom: 20px;
        }
        .cust-dir-enhanced .cd-stat-card {
            display: block;
            text-decoration: none;
            color: inherit;
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 14px;
            padding: 18px;
            position: relative;
            overflow: hidden;
            transition: border-color .2s, transform .2s;
        }
        .cust-dir-enhanced .cd-stat-card:hover { border-color: rgba(255,255,255,0.12); transform: translateY(-2px); }
        .cust-dir-enhanced .cd-stat-card.cd-stat-active { border-color: var(--accent); box-shadow: 0 0 0 1px var(--accent-border); }
        .cust-dir-enhanced .cd-stat-card::after {
            content: '';
            position: absolute;
            top: 0; left: 0; right: 0;
            height: 3px;
            border-radius: 14px 14px 0 0;
        }
        .cust-dir-enhanced .cd-stat-card.cd-stat-blue::after  { background: linear-gradient(90deg,var(--accent-secondary),var(--accent)); }
        .cust-dir-enhanced .cd-stat-card.cd-stat-green::after { background: linear-gradient(90deg,#059669,var(--accent)); }
        .cust-dir-enhanced .cd-stat-card.cd-stat-amber::after { background: linear-gradient(90deg,#D97706,#DB2777); }
        .cust-dir-enhanced .cd-stat-top { display: flex; align-items: flex-start; justify-content: space-between; margin-bottom: 12px; }
        .cust-dir-enhanced .cd-stat-icon { width: 38px; height: 38px; border-radius: 9px; display: flex; align-items: center; justify-content: center; }
        .cust-dir-enhanced .cd-stat-icon svg { width: 17px; height: 17px; }
        .cust-dir-enhanced .cd-stat-icon.blue  { background: var(--accent-bg); color: var(--accent); }
        .cust-dir-enhanced .cd-stat-icon.green { background: rgba(5,150,105,.12); color: #059669; }
        .cust-dir-enhanced .cd-stat-icon.amber { background: rgba(217,119,6,.12); color: #D97706; }
        .cust-dir-enhanced .cd-stat-num   { font-size: 26px; font-weight: 800; color: var(--text); letter-spacing: -.4px; }
        .cust-dir-enhanced .cd-stat-label { font-size: 11px; font-weight: 600; color: var(--muted); text-transform: uppercase; letter-spacing: .5px; margin-bottom: 3px; }
        .cust-dir-enhanced .cd-stat-hint { font-size: 10px; color: var(--muted); margin-top: 6px; opacity: .85; }

        .cust-dir-enhanced .cd-summary {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            align-items: center;
            margin-bottom: 14px;
            font-size: 12px;
            color: var(--muted);
        }
        .cust-dir-enhanced .cd-pill {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 4px 10px;
            border-radius: 999px;
            background: var(--surface2);
            border: 1px solid var(--border);
            color: var(--text);
            font-weight: 600;
            font-size: 11px;
        }

        .cust-dir-enhanced .cd-table-wrap.flowos-data-table { border-radius: 14px; }
        .cust-dir-enhanced .cd-table-head.flowos-data-table__toolbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 14px 20px;
        }
        .cust-dir-enhanced .cd-table-head-label { font-size: .8rem; color: var(--muted); font-weight: 600; }

        .cust-dir-enhanced .cd-table-scroll.flowos-data-table__scroll {
            overflow-x: auto;
            max-height: 65vh;
            overflow-y: auto;
        }
        .cust-dir-enhanced .cd-table-scroll table { width: 100%; border-collapse: collapse; }
        .cust-dir-enhanced .cd-table-scroll thead th {
            padding: 12px 16px;
            font-size: .75rem;
            font-weight: 700;
            color: var(--muted);
            text-transform: uppercase;
            letter-spacing: .06em;
            text-align: left;
            border-bottom: 1px solid var(--border);
            position: sticky;
            top: 0;
            background: var(--surface2);
            z-index: 10;
        }
        .cust-dir-enhanced .cd-table-scroll tbody tr.cd-row-nav {
            border-bottom: 1px solid var(--border);
            transition: background .15s;
        }
        .cust-dir-enhanced .cd-table-scroll tbody tr.cd-row-nav:last-child { border-bottom: none; }
        .cust-dir-enhanced .cd-table-scroll tbody tr.cd-row-nav:hover { background: rgba(255,255,255,.04); }
        .cust-dir-enhanced .cd-table-scroll td { padding: 14px 16px; font-size: .85rem; vertical-align: middle; }

        .cust-dir-enhanced .cd-customer-name { font-weight: 700; }
        .cust-dir-enhanced .cd-customer-sub  { font-size: .75rem; color: var(--muted); margin-top: 2px; }

        .cust-dir-enhanced .cd-job-badge {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            padding: 4px 10px;
            border-radius: 20px;
            font-size: .75rem;
            font-weight: 600;
        }
        .cust-dir-enhanced .cd-job-badge.cd-has-active { background: var(--accent-bg); color: var(--accent); }
        .cust-dir-enhanced .cd-job-badge.cd-no-active  { background: var(--surface2); color: var(--muted); }

        .cust-dir-enhanced .cd-dot-pulse {
            width: 6px; height: 6px;
            border-radius: 50%;
            background: var(--accent);
            animation: cd-pulse 1.4s infinite;
            flex-shrink: 0;
        }
        @keyframes cd-pulse { 0%,100%{opacity:1} 50%{opacity:.3} }
        @media (prefers-reduced-motion: reduce) {
            .cust-dir-enhanced .cd-dot-pulse { animation: none; }
        }

        .cust-dir-enhanced .cd-action-group { display: flex; gap: 6px; flex-wrap: wrap; }
        .cust-dir-enhanced .cd-act-btn {
            padding: 5px 12px;
            border-radius: 6px;
            font-size: .75rem;
            font-weight: 600;
            text-decoration: none;
            border: 1px solid;
            transition: .15s;
            white-space: nowrap;
        }
        .cust-dir-enhanced .cd-act-primary { background: var(--accent-bg);  border-color: var(--accent-border);  color: var(--accent);  }
        .cust-dir-enhanced .cd-act-primary:hover { filter: brightness(1.08); }
        .cust-dir-enhanced .cd-act-crm { background: var(--surface2); border-color: var(--border); color: var(--text); }
        .cust-dir-enhanced .cd-act-crm:hover { border-color: var(--accent-border); color: var(--accent); }
        .cust-dir-enhanced .cd-act-job  { background: rgba(16,185,129,.1);  border-color: rgba(16,185,129,.3);  color: var(--green); }
        .cust-dir-enhanced .cd-act-job:hover  { background: rgba(16,185,129,.2); }
        .cust-dir-enhanced .cd-act-wa   { background: rgba(37,211,102,.1);  border-color: rgba(37,211,102,.3);  color: #25D366; }
        .cust-dir-enhanced .cd-act-wa:hover   { background: rgba(37,211,102,.2); }
        .cust-dir-enhanced .cd-act-disabled { opacity: .3; cursor: default; border-color: var(--border); color: var(--muted); pointer-events: none; }

        .cust-dir-enhanced .cd-empty-state { text-align: center; padding: 48px 20px; }
        .cust-dir-enhanced .cd-empty-icon  { margin: 0 auto 12px; width: 48px; height: 48px; color: var(--muted); opacity: .45; }
        .cust-dir-enhanced .cd-empty-text  { color: var(--muted); font-size: .9rem; max-width: 320px; margin: 0 auto; }

        .cust-dir-enhanced .cd-pagination {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 16px 20px;
            border-top: 1px solid var(--border);
            flex-wrap: wrap;
            gap: 10px;
        }
        .cust-dir-enhanced .cd-page-info  { font-size: .8rem; color: var(--muted); }

        .cust-dir-enhanced .cd-btn {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            padding: 10px 18px;
            border-radius: 8px;
            font-size: .85rem;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
            border: none;
            transition: .2s;
            font-family: inherit;
        }
        .cust-dir-enhanced .cd-btn-primary { background: var(--accent-secondary); color: var(--bg); }
        .cust-dir-enhanced .cd-btn-primary:hover { background: var(--accent); }
        .cust-dir-enhanced .cd-btn-outline { background: transparent; color: var(--text); border: 1px solid var(--border); }
        .cust-dir-enhanced .cd-btn-outline:hover { background: var(--surface2); }

        @media (max-width: 900px) {
            .cust-dir-enhanced .cd-stats-row { grid-template-columns: repeat(auto-fit, minmax(140px, 1fr)); }
            .cust-dir-enhanced .cd-table-scroll { max-height: none; overflow-x: auto; }
            .cust-dir-enhanced table thead { display: none; }
            .cust-dir-enhanced table, .cust-dir-enhanced tbody, .cust-dir-enhanced tr, .cust-dir-enhanced td { display: block; width: 100%; }
            .cust-dir-enhanced tbody tr.cd-row-nav {
                background: var(--surface);
                border: 1px solid var(--border);
                border-radius: var(--cd-radius);
                margin-bottom: 10px;
                padding: 14px;
            }
            .cust-dir-enhanced td {
                padding: 4px 0;
                border: none;
                display: flex;
                justify-content: space-between;
                align-items: center;
                gap: 8px;
            }
            .cust-dir-enhanced td::before {
                content: attr(data-label);
                font-size: .72rem;
                color: var(--muted);
                font-weight: 600;
                text-transform: uppercase;
                flex-shrink: 0;
            }
            .cust-dir-enhanced td:first-child::before { display: none; }
            .cust-dir-enhanced td:first-child { display: block; }
        }
    </style>
@endpush

@section('content')
    <div class="cust-dir-enhanced">
        @if (! $hasTable)
            <x-page class="cd-animate-in" fullWidth>
                <div class="rounded-xl border border-[var(--border)] bg-[var(--surface)] p-6">
                    <p class="text-[13px] text-amber-100" role="status">
                        The <code class="rounded bg-black/20 px-1.5 py-0.5 text-[12px]">customers</code> table is missing. Import the legacy schema or run migrations.
                    </p>
                </div>
            </x-page>
        @else
            <x-page class="cd-animate-in" fullWidth>
                @if ($role === 'admin')
                    @include('admin.partials.breadcrumb', [
                        'breadcrumbRootUrl' => $breadcrumbRootUrl,
                        'breadcrumbRootLabel' => $breadcrumbRootLabel,
                        'segments' => [
                            ['label' => 'Customers'],
                        ],
                    ])
                @endif

                <x-page-header
                    title="Customers"
                    :subtitle="number_format($stats['all_total']).' on file — search, filter by division, or use the overview cards below.'"
                >
                    <x-slot name="actions">
                        @if ($role === 'employee')
                            <a href="{{ route('employee.customers.create') }}" class="cd-btn cd-btn-primary">+ Add customer</a>
                        @endif
                    </x-slot>
                </x-page-header>

                @php
                    $hasFilters = $search !== '' || $division !== '' || $focus !== '' || $sort !== 'name';
                @endphp

                <form method="get" action="{{ route($routeName) }}" id="cd-filterForm">
                    <input type="hidden" name="focus" value="{{ $focus }}">
                    <div class="cd-filter-bar">
                        <div class="cd-search-wrap">
                            <svg class="cd-search-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="18" height="18" aria-hidden="true"><circle cx="11" cy="11" r="8"/><path d="M21 21l-4.35-4.35"/></svg>
                            <input
                                type="text"
                                name="q"
                                id="cd-searchInput"
                                aria-label="Search customers"
                                value="{{ $search }}"
                                placeholder="Search name, phone, email…"
                                autocomplete="off"
                            >
                            <button type="submit" class="cd-btn cd-btn-outline" style="padding:8px 16px;">Search</button>
                        </div>

                        <div class="cd-filter-chips">
                            <a
                                href="{{ request()->fullUrlWithQuery(['div' => '', 'page' => 1]) }}"
                                class="cd-chip {{ $division === '' ? 'active' : '' }}"
                            >All divisions</a>
                            @foreach ($divMeta as $code => $_m)
                                <a
                                    href="{{ request()->fullUrlWithQuery(['div' => $code, 'page' => 1]) }}"
                                    class="cd-chip {{ strtolower($code) }} {{ $division === $code ? 'active' : '' }}"
                                >{{ $code }}</a>
                            @endforeach
                        </div>

                        <label class="sr-only" for="cd-sort">Sort list</label>
                        <select name="sort" id="cd-sort" class="cd-sort-select" onchange="this.form.submit()">
                            <option value="name" @selected($sort === 'name')>Sort: {{ $sortLabels['name'] }}</option>
                            <option value="jobs" @selected($sort === 'jobs')>Sort: {{ $sortLabels['jobs'] }}</option>
                            <option value="created" @selected($sort === 'created')>Sort: {{ $sortLabels['created'] }}</option>
                        </select>

                        <input type="hidden" name="div" value="{{ $division }}">
                        <input type="hidden" name="page" value="1">
                    </div>
                </form>

                @if ($hasFilters)
                    <div class="cd-summary" role="status">
                        <span>Active filters:</span>
                        @if ($search !== '')
                            <span class="cd-pill">Search: “{{ Str::limit($search, 32) }}”</span>
                        @endif
                        @if ($division !== '')
                            <span class="cd-pill">Division: {{ $division }}</span>
                        @endif
                        @if ($focus === 'active')
                            <span class="cd-pill">With active jobs</span>
                        @elseif ($focus === 'new_month')
                            <span class="cd-pill">New activity this month</span>
                        @endif
                        @if ($sort !== 'name')
                            <span class="cd-pill">{{ $sortLabels[$sort] ?? $sort }}</span>
                        @endif
                        <a href="{{ route($routeName) }}" class="text-[12px] font-semibold text-[var(--accent)] underline-offset-2 hover:underline">Clear all</a>
                    </div>
                @endif

                <div class="cd-stats-row">
                    <a href="{{ $statLink(null) }}" class="cd-stat-card cd-stat-blue cd-stat-animate {{ $focus === '' ? 'cd-stat-active' : '' }}" aria-current="{{ $focus === '' ? 'true' : 'false' }}">
                        <div class="cd-stat-top">
                            <div class="cd-stat-icon blue">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 00-3-3.87"/><path d="M16 3.13a4 4 0 010 7.75"/></svg>
                            </div>
                        </div>
                        <div class="cd-stat-label">Total customers</div>
                        <div class="cd-stat-num">{{ number_format($stats['all_total']) }}</div>
                        <div class="cd-stat-hint">Full directory</div>
                    </a>
                    <a href="{{ $statLink('active') }}" class="cd-stat-card cd-stat-green cd-stat-animate {{ $focus === 'active' ? 'cd-stat-active' : '' }}" aria-current="{{ $focus === 'active' ? 'true' : 'false' }}">
                        <div class="cd-stat-top">
                            <div class="cd-stat-icon green">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 01-2 2H5a2 2 0 01-2-2V5a2 2 0 012-2h11"/></svg>
                            </div>
                        </div>
                        <div class="cd-stat-label">With active jobs</div>
                        <div class="cd-stat-num">{{ number_format($stats['active_cust']) }}</div>
                        <div class="cd-stat-hint">Tap to filter list</div>
                    </a>
                    <a href="{{ $statLink('new_month') }}" class="cd-stat-card cd-stat-amber cd-stat-animate {{ $focus === 'new_month' ? 'cd-stat-active' : '' }}" aria-current="{{ $focus === 'new_month' ? 'true' : 'false' }}">
                        <div class="cd-stat-top">
                            <div class="cd-stat-icon amber">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                            </div>
                        </div>
                        <div class="cd-stat-label">Active this month</div>
                        <div class="cd-stat-num">{{ number_format($stats['new_this_month']) }}</div>
                        <div class="cd-stat-hint">Customers with jobs (this month)</div>
                    </a>
                </div>

                <div class="flowos-data-table cd-table-wrap">
                    <div class="flowos-data-table__toolbar cd-table-head">
                        <span class="cd-table-head-label">
                            @if ($search !== '' || $division !== '' || $focus !== '')
                                Showing {{ $customers->count() }} of {{ $customers->total() }} results
                            @else
                                All customers
                            @endif
                        </span>
                        @if ($search !== '' || $division !== '' || $focus !== '')
                            <a href="{{ route($routeName) }}" class="cd-btn cd-btn-outline" style="padding:6px 14px;font-size:.78rem;">Clear filters</a>
                        @endif
                    </div>

                    @if ($customers->isEmpty())
                        <div class="cd-empty-state">
                            <svg class="cd-empty-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                                <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>
                            </svg>
                            <div class="cd-empty-text">
                                @if ($search !== '' || $division !== '' || $focus !== '')
                                    No customers match your filters. Try clearing search or switching the overview card.
                                @else
                                    No customers yet.
                                @endif
                            </div>
                            @if ($role === 'employee' && $search === '' && $division === '' && $focus === '')
                                <a href="{{ route('employee.customers.create') }}" class="cd-btn cd-btn-primary" style="margin-top:16px;">+ Add customer</a>
                            @endif
                        </div>
                    @else
                        <div class="flowos-data-table__scroll cd-table-scroll">
                            <table>
                                <thead>
                                    <tr>
                                        <th>Customer</th>
                                        <th>Phone</th>
                                        <th>Division</th>
                                        <th>Jobs</th>
                                        <th>Last job</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($customers as $c)
                                        @php
                                            $divCode = $idToCode[(int) ($c->division_id ?? 0)] ?? '';
                                            $hasActive = (int) ($c->active_jobs ?? 0) > 0;
                                            $lastJob = ! empty($c->last_job_date)
                                                ? \Illuminate\Support\Carbon::parse($c->last_job_date)->format('d M Y')
                                                : '—';
                                            $wa = WhatsAppNumber::forUrl($c->mobile ?? '');
                                        @endphp
                                        <tr
                                            class="cd-row-nav"
                                            data-row-nav="{{ $rowNavigateUrl($c) }}"
                                            role="button"
                                            tabindex="0"
                                            aria-label="Open {{ $c->name ?? 'customer' }}"
                                        >
                                            <td data-label="Customer">
                                                <div class="cd-customer-name">{{ $c->name ?? '—' }}</div>
                                                @if (! empty($c->email))
                                                    <div class="cd-customer-sub">{{ $c->email }}</div>
                                                @endif
                                                @if (! empty($c->area))
                                                    <div class="cd-customer-sub">{{ $c->area }}</div>
                                                @endif
                                            </td>

                                            <td data-label="Phone">
                                                @if (! empty($c->mobile))
                                                    <a href="tel:{{ preg_replace('/\s+/', '', $c->mobile) }}" class="text-[var(--text)] no-underline hover:underline" data-stop-row-nav>
                                                        {{ $c->mobile }}
                                                    </a>
                                                    @if (! empty($c->mobile2))
                                                        <div class="text-[.75rem] text-[var(--muted)] mt-0.5">
                                                            {{ $c->mobile2 }}
                                                        </div>
                                                    @endif
                                                @else
                                                    <span class="text-[var(--muted)]">&mdash;</span>
                                                @endif
                                            </td>

                                            <td data-label="Division">
                                                @if ($divCode !== '' && isset($divMeta[$divCode]))
                                                    @php $m = $divMeta[$divCode]; @endphp
                                                    <span class="inline-block rounded-full border px-2 py-0.5 text-[.68rem] font-semibold tracking-wide" style="background:{{ $m['bg'] }};color:{{ $m['color'] }};border-color:{{ $m['color'] }}44;">{{ $divCode }}</span>
                                                @else
                                                    <span class="text-[.7rem] text-[var(--muted)]">&mdash;</span>
                                                @endif
                                            </td>

                                            <td data-label="Jobs">
                                                <span class="cd-job-badge {{ $hasActive ? 'cd-has-active' : 'cd-no-active' }}">
                                                    @if ($hasActive)
                                                        <span class="cd-dot-pulse" aria-hidden="true"></span>
                                                    @endif
                                                    {{ (int) ($c->job_count ?? 0) }} job{{ (int) ($c->job_count ?? 0) !== 1 ? 's' : '' }}
                                                    @if ($hasActive)
                                                        &nbsp;({{ (int) $c->active_jobs }} active)
                                                    @endif
                                                </span>
                                            </td>

                                            <td data-label="Last job" class="text-[var(--muted)] text-[.8rem]">{{ $lastJob }}</td>

                                            <td data-label="Actions">
                                                <div class="cd-action-group">
                                                    @if ($role === 'admin')
                                                        <a href="{{ $adminProfileUrl((int) $c->id) }}" class="cd-act-btn cd-act-primary" data-stop-row-nav>Profile</a>
                                                        <a href="{{ $crmUrl((int) $c->id) }}" class="cd-act-btn cd-act-crm" data-stop-row-nav>CRM</a>
                                                    @else
                                                        <a href="{{ $crmUrl((int) $c->id) }}" class="cd-act-btn cd-act-primary" data-stop-row-nav>Open</a>
                                                        <a href="{{ $jobCreateUrl($c) }}" class="cd-act-btn cd-act-job" data-stop-row-nav>+ Job</a>
                                                    @endif
                                                    @if ($wa !== '')
                                                        <a href="https://wa.me/{{ $wa }}" target="_blank" rel="noopener" class="cd-act-btn cd-act-wa" data-stop-row-nav>WhatsApp</a>
                                                    @else
                                                        <span class="cd-act-btn cd-act-disabled">WA</span>
                                                    @endif
                                                </div>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>

                        @if ($customers->hasPages())
                            <div class="cd-pagination flowos-pagination-bar">
                                <div class="cd-page-info flowos-pagination-bar__meta">
                                    Page {{ $customers->currentPage() }} of {{ $customers->lastPage() }} &middot; {{ $customers->total() }} customers
                                </div>
                                <div class="flowos-pagination-wrap">{{ $customers->links() }}</div>
                            </div>
                        @endif
                    @endif
                </div>
            </x-page>
        @endif
    </div>
@endsection

@push('scripts')
    <script>
        (function () {
            document.querySelectorAll('.cust-dir-enhanced tr[data-row-nav]').forEach(function (row) {
                var url = row.getAttribute('data-row-nav');
                if (!url) return;
                row.addEventListener('click', function (e) {
                    if (e.target.closest('[data-stop-row-nav]')) return;
                    window.location.href = url;
                });
                row.addEventListener('keydown', function (e) {
                    if (e.key === 'Enter' || e.key === ' ') {
                        e.preventDefault();
                        if (!e.target.closest('[data-stop-row-nav]')) window.location.href = url;
                    }
                });
            });
        })();
    </script>
@endpush
