@extends('layouts.shell', ['mobileNavActive' => 'jobs'])

@section('title', 'All Jobs — SST Ventures OS')

@push('styles')
<style>
/* Admin jobs list — legacy UI parity (scoped) */
.admin-jobs-page { width: 100%; }
@keyframes admin-jobs-pulse { 0%, 100% { opacity: 1; } 50% { opacity: 0.4; } }

.admin-jobs-page .stats-row {
    display: grid;
    grid-template-columns: repeat(5, 1fr);
    gap: 12px;
    margin-bottom: 20px;
}
.admin-jobs-page .stat-box {
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: var(--radius);
    padding: 16px;
    position: relative;
    overflow: hidden;
}
.admin-jobs-page .stat-box::after {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    height: 3px;
}
.admin-jobs-page .stat-box.all::after {
    background: linear-gradient(90deg, var(--accent-secondary), var(--accent));
}
.admin-jobs-page .stat-box.pend::after {
    background: linear-gradient(90deg, var(--amber), #ea580c);
}
.admin-jobs-page .stat-box.prog::after {
    background: linear-gradient(90deg, var(--accent), #ffd100);
}
.admin-jobs-page .stat-box.hold::after {
    background: linear-gradient(90deg, var(--red), #db2777);
}
.admin-jobs-page .stat-box.done::after {
    background: linear-gradient(90deg, var(--green), var(--accent));
}
.admin-jobs-page .stat-num {
    font-size: 26px;
    font-weight: 800;
    letter-spacing: -0.4px;
}
.admin-jobs-page .stat-lbl {
    font-size: 11px;
    color: var(--muted);
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.4px;
    margin-top: 4px;
}

.admin-jobs-page .filter-bar {
    display: flex;
    gap: 8px;
    margin-bottom: 20px;
    flex-wrap: wrap;
    align-items: center;
}
.admin-jobs-page .search-wrap {
    position: relative;
    flex: 1;
    min-width: 200px;
}
.admin-jobs-page .search-wrap input {
    width: 100%;
    padding: 9px 12px 9px 36px;
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: 8px;
    color: var(--text);
    font-size: 13px;
    font-family: inherit;
}
.admin-jobs-page .search-wrap input:focus {
    outline: none;
    border-color: var(--accent);
}
.admin-jobs-page .search-icon {
    position: absolute;
    left: 11px;
    top: 50%;
    transform: translateY(-50%);
    color: var(--muted);
    font-size: 0.85rem;
}
.admin-jobs-page .filter-select {
    padding: 8px 12px;
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: 8px;
    color: var(--text);
    font-size: 12px;
    font-family: inherit;
    cursor: pointer;
}
.admin-jobs-page .filter-select:focus {
    outline: none;
    border-color: var(--accent);
}
.admin-jobs-page .chip {
    padding: 7px 13px;
    border-radius: 20px;
    font-size: 0.75rem;
    font-weight: 600;
    border: 1px solid var(--border);
    background: var(--surface);
    color: var(--muted);
    text-decoration: none;
    transition: 0.15s;
}
.admin-jobs-page .chip:hover,
.admin-jobs-page .chip.active {
    border-color: var(--accent);
    color: var(--accent);
    background: var(--accent-bg);
}
.admin-jobs-page .btn {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 8px 16px;
    border-radius: 8px;
    font-size: 12px;
    font-weight: 700;
    text-decoration: none;
    border: none;
    cursor: pointer;
    transition: 0.2s;
    font-family: inherit;
}
.admin-jobs-page .btn-outline {
    background: transparent;
    color: var(--text);
    border: 1px solid var(--border);
}
.admin-jobs-page .btn-outline:hover {
    background: var(--surface);
}

.admin-jobs-page .table-count {
    font-size: 0.8rem;
    color: var(--muted);
    font-weight: 600;
}
.admin-jobs-page .flowos-data-table thead th {
    position: sticky;
    top: 0;
    z-index: 5;
}
.admin-jobs-page .flowos-data-table tbody tr {
    transition: 0.15s;
    cursor: pointer;
}
.admin-jobs-page .flowos-data-table td {
    font-size: 0.83rem;
}
.admin-jobs-page .job-num {
    font-weight: 700;
    color: var(--accent);
    font-family: ui-monospace, monospace;
    font-size: 0.85rem;
}
.admin-jobs-page .customer-name {
    font-weight: 600;
}
.admin-jobs-page .customer-sub {
    font-size: 0.72rem;
    color: var(--muted);
    margin-top: 2px;
}
.admin-jobs-page .badge {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 3px 10px;
    border-radius: 20px;
    font-size: 0.7rem;
    font-weight: 700;
    white-space: nowrap;
}
.admin-jobs-page .dot {
    width: 5px;
    height: 5px;
    border-radius: 50%;
    flex-shrink: 0;
}
.admin-jobs-page .dot.pulse {
    animation: admin-jobs-pulse 1.4s infinite;
}

.admin-jobs-page .empty-state {
    text-align: center;
    padding: 60px 20px;
}
.admin-jobs-page .empty-icon {
    font-size: 2.5rem;
    opacity: 0.3;
    margin-bottom: 12px;
}
.admin-jobs-page .empty-text {
    color: var(--muted);
    font-size: 0.9rem;
}

.admin-jobs-page .flowos-data-table__scroll table {
    min-width: 760px;
}

@media (max-width: 900px) {
    .admin-jobs-page .stats-row {
        grid-template-columns: repeat(3, 1fr);
    }
}
@media (max-width: 600px) {
    .admin-jobs-page .stats-row {
        grid-template-columns: repeat(2, 1fr);
    }
}
</style>
@endpush

@section('content')
    @php
        $divisionColors = ['GC' => '#FFEE32', 'CP' => '#7C3AED', 'DC' => '#059669', 'AU' => '#D97706'];
        $jobShowUrl = fn ($id) => route('employee.jobs.show', $id);
    @endphp

    <div class="admin-jobs-page">
        <div class="breadcrumb">
            <a href="{{ route('admin.dashboard') }}">Dashboard</a>
            <span class="bc-sep">›</span>
            <span>Jobs</span>
        </div>

        <div class="stats-row">
            <div class="stat-box all">
                <div class="stat-num">{{ $stats['total'] ?? 0 }}</div>
                <div class="stat-lbl">Total Jobs</div>
            </div>
            <div class="stat-box pend">
                <div class="stat-num" style="color: var(--amber)">{{ (int) ($stats['pending'] ?? 0) }}</div>
                <div class="stat-lbl">Pending</div>
            </div>
            <div class="stat-box prog">
                <div class="stat-num" style="color: var(--accent)">{{ (int) ($stats['in_progress'] ?? 0) }}</div>
                <div class="stat-lbl">In Progress</div>
            </div>
            <div class="stat-box hold">
                <div class="stat-num" style="color: var(--red)">{{ (int) ($stats['on_hold'] ?? 0) }}</div>
                <div class="stat-lbl">On Hold</div>
            </div>
            <div class="stat-box done">
                <div class="stat-num" style="color: var(--green)">{{ (int) ($stats['completed'] ?? 0) }}</div>
                <div class="stat-lbl">Completed</div>
            </div>
            <div class="stat-box">
                <div class="stat-num" style="color: #14b8a6">{{ (int) ($stats['delivered'] ?? 0) }}</div>
                <div class="stat-lbl">Delivered</div>
            </div>
        </div>

        <form method="get" action="{{ route('admin.jobs.index') }}" id="filterForm">
            <div class="filter-bar">
                <div class="search-wrap">
                    <span class="search-icon" aria-hidden="true">🔍</span>
                    <input
                        type="text"
                        name="q"
                        value="{{ $search }}"
                        placeholder="Search job, customer, service…"
                        autocomplete="off"
                        onchange="this.form.submit()"
                    >
                </div>

                <a href="{{ route('admin.jobs.index', array_merge(request()->query(), ['div' => '', 'page' => 1])) }}"
                   class="chip {{ $division === '' ? 'active' : '' }}">All Divisions</a>
                @foreach ($divisionColors as $code => $clr)
                    <a href="{{ route('admin.jobs.index', array_merge(request()->query(), ['div' => $code, 'page' => 1])) }}"
                       class="chip {{ $division === $code ? 'active' : '' }}"
                       @if ($division === $code) style="border-color: {{ $clr }}; color: {{ $clr }}; background: {{ $clr }}18" @endif>{{ $code }}</a>
                @endforeach

                <select name="status" class="filter-select" onchange="this.form.submit()">
                    <option value="">All Status</option>
                    @foreach ($allowedStatuses as $s)
                        <option value="{{ $s }}" @selected($status === $s)>{{ $s }}</option>
                    @endforeach
                </select>

                <select name="priority" class="filter-select" onchange="this.form.submit()">
                    <option value="">All Priority</option>
                    <option value="urgent" @selected($priority === 'urgent')>🔴 Urgent</option>
                    <option value="high" @selected($priority === 'high')>🟡 High</option>
                    <option value="normal" @selected($priority === 'normal')>Normal</option>
                    <option value="low" @selected($priority === 'low')>Low</option>
                </select>

                <select name="sort" class="filter-select" onchange="this.form.submit()">
                    <option value="newest" @selected($sort === 'newest')>Newest First</option>
                    <option value="oldest" @selected($sort === 'oldest')>Oldest First</option>
                    <option value="status" @selected($sort === 'status')>By Status</option>
                    <option value="priority" @selected($sort === 'priority')>By Priority</option>
                </select>

                <input type="hidden" name="page" value="1">

                @if ($hasActiveFilters)
                    <a href="{{ route('admin.jobs.index') }}" class="btn btn-outline" style="padding: 7px 14px; font-size: 0.75rem">✕ Clear</a>
                @endif
            </div>
        </form>

        <div class="flowos-data-table">
            <div class="flowos-data-table__toolbar">
                <span class="table-count">
                    @if ($hasActiveFilters)
                        Showing {{ $jobs->total() }} result{{ $jobs->total() !== 1 ? 's' : '' }}
                    @else
                        All {{ $jobs->total() }} job{{ $jobs->total() !== 1 ? 's' : '' }}
                    @endif
                </span>
            </div>

            @if ($jobs->isEmpty())
                <div class="empty-state">
                    <div class="empty-icon flex justify-center text-[var(--muted)]" aria-hidden="true">
                        <x-flowos-icon name="clipboard" class="h-12 w-12 opacity-60" />
                    </div>
                    <div class="empty-text">
                        {{ $hasActiveFilters ? 'No jobs match your filters.' : 'No jobs yet.' }}
                    </div>
                </div>
            @else
                <div class="flowos-data-table__scroll">
                    <table>
                        <thead>
                            <tr>
                                <th>Job No</th>
                                <th>Customer</th>
                                <th>Service</th>
                                <th>Division</th>
                                <th>Status</th>
                                <th>Priority</th>
                                <th>Assigned</th>
                                <th>Amount</th>
                                <th>Date</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($jobs as $j)
                                @php
                                    $sc = $statusCfg[$j->status] ?? ['color' => '#6B7280', 'bg' => 'rgba(107,114,128,.12)', 'pulse' => false];
                                    $pc = $priorityCfg[$j->priority] ?? $priorityCfg['normal'];
                                    $dc = $divisionCfg[(int) $j->division_id] ?? ['code' => '?', 'color' => '#6B7280'];
                                    $desc = (string) ($j->description ?? '');
                                    $descShort = strlen($desc) > 40 ? substr($desc, 0, 40).'…' : $desc;
                                    $dateSrc = ! empty($j->start_time) ? $j->start_time : $j->created_at;
                                @endphp
                                <tr data-href="{{ $jobShowUrl($j->id) }}">
                                    <td><span class="job-num">{{ $j->job_number }}</span></td>
                                    <td>
                                        <div class="customer-name">
                                            @if (! empty($j->customer_id))
                                                <a href="{{ route('admin.customers.show', (int) $j->customer_id) }}"
                                                   style="color: inherit; text-decoration: none; font-weight: 600"
                                                   onclick="event.stopPropagation()">{{ $j->customer_name ?? '—' }}</a>
                                            @else
                                                {{ $j->customer_name ?? '—' }}
                                            @endif
                                        </div>
                                        @if ($j->area || $j->mobile)
                                            <div class="customer-sub">
                                                @if ($j->area)
                                                    📍 {{ $j->area }}
                                                @endif
                                                @if ($j->area && $j->mobile)
                                                    ·
                                                @endif
                                                @if ($j->mobile)
                                                    📞 {{ $j->mobile }}
                                                @endif
                                            </div>
                                        @endif
                                    </td>
                                    <td>
                                        {{ $j->service_type }}
                                        @if ($j->description)
                                            <div class="customer-sub">{{ $descShort }}</div>
                                        @endif
                                    </td>
                                    <td>
                                        <span class="badge" style="background: {{ $dc['color'] }}18; color: {{ $dc['color'] }}; border: 1px solid {{ $dc['color'] }}44">
                                            {{ $dc['code'] }}
                                        </span>
                                    </td>
                                    <td>
                                        <span class="badge" style="background: {{ $sc['bg'] }}; color: {{ $sc['color'] }}; border: 1px solid {{ $sc['color'] }}33">
                                            @if ($sc['pulse'] ?? false)
                                                <span class="dot pulse" style="background: {{ $sc['color'] }}"></span>
                                            @endif
                                            {{ $j->status }}
                                        </span>
                                    </td>
                                    <td>
                                        <span style="font-size: 0.78rem; font-weight: 600; color: {{ $pc['color'] }}">{{ $pc['label'] }}</span>
                                    </td>
                                    <td style="color: var(--muted); font-size: 0.8rem">
                                        {{ $j->assigned_name ?? '—' }}
                                    </td>
                                    <td style="font-weight: 600">
                                        @if ((float) $j->total_amount > 0)
                                            ₹{{ number_format((float) $j->total_amount, 0) }}
                                        @else
                                            <span style="color: var(--muted)">—</span>
                                        @endif
                                    </td>
                                    <td style="color: var(--muted); font-size: 0.78rem; white-space: nowrap">
                                        {{ $dateSrc ? \Illuminate\Support\Carbon::parse($dateSrc)->format('d M Y') : '—' }}
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if ($jobs->hasPages())
                    <div class="flowos-data-table__footer admin-jobs-page__pager flowos-pagination-bar">
                        <div class="flowos-pagination-bar__meta">
                            Page {{ $jobs->currentPage() }} of {{ $jobs->lastPage() }} · {{ $jobs->total() }} jobs
                        </div>
                        <div class="flowos-pagination-wrap">{{ $jobs->links() }}</div>
                    </div>
                @endif
            @endif
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        document.querySelectorAll('.admin-jobs-page tr[data-href]').forEach(function (row) {
            row.addEventListener('click', function (e) {
                if (window.getSelection().toString()) return;
                if (e.target.closest('a, button, input, select')) return;
                window.location = row.getAttribute('data-href');
            });
        });
    </script>
@endpush
