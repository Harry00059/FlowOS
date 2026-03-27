@extends('layouts.shell', ['mobileNavActive' => 'reports'])

@section('title', 'Reports — SST Ventures OS')

@section('body_class', 'reports-legacy-scope')

@section('content')
    @php
        $money = static fn ($n) => '₹' . number_format((float) ($n ?? 0), 0);
        $qBase = ['period' => $filterPeriod];
        if ($filterDiv > 0) {
            $qBase['div'] = $filterDiv;
        }
        if ($filterPeriod === 'custom') {
            $qBase['from'] = $dateFrom;
            $qBase['to'] = $dateTo;
        }
        $reportDivChipTw = [
            'GC' => 'border-yellow-400/50 bg-yellow-400/10 text-yellow-300',
            'CP' => 'border-violet-500/50 bg-violet-500/10 text-violet-300',
            'DC' => 'border-emerald-500/50 bg-emerald-500/10 text-emerald-300',
            'AU' => 'border-amber-500/50 bg-amber-500/10 text-amber-300',
        ];
        $reportDivLabelTw = [
            'GC' => 'text-yellow-400',
            'CP' => 'text-violet-400',
            'DC' => 'text-emerald-400',
            'AU' => 'text-amber-400',
        ];
    @endphp

    @include('admin.partials.breadcrumb', ['segments' => [['label' => 'Reports']]])
    @include('admin.partials.page_heading', [
        'title' => 'Reports',
        'subtitle' => \Illuminate\Support\Carbon::parse($dateFrom)->format('F Y').' · '.$dateFrom.' to '.$dateTo,
    ])

    <div class="reports-legacy-inner">
        <form method="get" action="{{ route('admin.reports.index') }}" class="filter-bar" id="filterForm" x-data x-ref="filterForm">
            <div class="filter-row">
                <span class="filter-label">Period:</span>
                @php $q = $qBase; $q['period'] = 'today'; @endphp
                <a href="{{ route('admin.reports.index', $q) }}" class="chip {{ $filterPeriod === 'today' ? 'active' : '' }}">Today</a>
                @php $q['period'] = 'week'; @endphp
                <a href="{{ route('admin.reports.index', $q) }}" class="chip {{ $filterPeriod === 'week' ? 'active' : '' }}">This Week</a>
                @php $q['period'] = 'month'; @endphp
                <a href="{{ route('admin.reports.index', $q) }}" class="chip {{ $filterPeriod === 'month' ? 'active' : '' }}">This Month</a>
                @php $q['period'] = 'custom'; $q['from'] = $dateFrom; $q['to'] = $dateTo; @endphp
                <a href="{{ route('admin.reports.index', $q) }}" class="chip {{ $filterPeriod === 'custom' ? 'active' : '' }}">Custom</a>
            </div>
            @if ($filterPeriod === 'custom')
                <div class="filter-row custom-dates">
                    <label>From:</label>
                    <input type="date" name="from" class="finput-sm" value="{{ $dateFrom }}" @change="$refs.filterForm.submit()">
                    <label>To:</label>
                    <input type="date" name="to" class="finput-sm" value="{{ $dateTo }}" @change="$refs.filterForm.submit()">
                    <input type="hidden" name="period" value="custom">
                    @if ($filterDiv > 0)
                        <input type="hidden" name="div" value="{{ $filterDiv }}">
                    @endif
                    <button type="submit" class="btn-sm">Apply</button>
                </div>
            @endif
            <div class="filter-row">
                <span class="filter-label">Division:</span>
                @php $qd = $qBase; unset($qd['div']); @endphp
                <a href="{{ route('admin.reports.index', $qd) }}" class="chip chip-div {{ $filterDiv === 0 ? 'active' : '' }}">All</a>
                @foreach ($divMap as $id => $code)
                    @php $qd['div'] = $id; @endphp
                    <a href="{{ route('admin.reports.index', $qd) }}"
                       class="chip chip-div {{ $filterDiv === (int) $id ? 'active '.($reportDivChipTw[$code] ?? '') : '' }}">{{ $code }}</a>
                @endforeach
            </div>
        </form>

        @if ($filterPeriod === 'today' && $dailySummary)
            <div class="card daily-summary-card">
                <div class="card-head">
                    <x-flowos-icon name="calendar" class="h-4 w-4 shrink-0 text-[var(--muted)]" />
                    <span>Daily Summary — {{ \Illuminate\Support\Carbon::parse($dateFrom)->format('l, d F Y') }}</span>
                </div>
                <div class="card-body">
                    <div class="daily-kpi-row">
                        <div class="daily-kpi"><span class="dk-val">{{ (int) ($dailySummary->jobs_created ?? 0) }}</span><span class="dk-lbl">Jobs Created</span></div>
                        <div class="daily-kpi"><span class="dk-val">{{ (int) ($dailySummary->jobs_completed ?? 0) }}</span><span class="dk-lbl">Completed</span></div>
                        <div class="daily-kpi"><span class="dk-val dk-val-accent">{{ $money($dailySummary->revenue ?? 0) }}</span><span class="dk-lbl">Revenue</span></div>
                        <div class="daily-kpi"><span class="dk-val dk-val-green">{{ $money($dailySummary->payments ?? 0) }}</span><span class="dk-lbl">Payments</span></div>
                    </div>
                    @if (! empty($dailyEmployees))
                        <div class="daily-emp-section">
                            <div class="daily-emp-title">Employee Breakdown</div>
                            <table class="trend-table">
                                <thead><tr><th>Employee</th><th>Created</th><th>Completed</th><th>Revenue</th></tr></thead>
                                <tbody>
                                @foreach ($dailyEmployees as $emp)
                                    <tr>
                                        <td class="font-semibold">{{ $emp->emp_name ?? '—' }}</td>
                                        <td>{{ (int) $emp->jobs_created }}</td>
                                        <td>{{ (int) $emp->jobs_completed }}</td>
                                        <td class="trend-cell-accent">{{ $money($emp->revenue ?? 0) }}</td>
                                    </tr>
                                @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            </div>
        @endif

        <div class="kpi-grid">
            <div class="kpi-box k1">
                <div class="kpi-num">{{ $money($ms->total_revenue ?? 0) }}</div>
                <div class="kpi-lbl">Total Revenue</div>
                <div class="kpi-sub">{{ (int) ($ms->total_jobs ?? 0) }} jobs in period</div>
            </div>
            <div class="kpi-box k2">
                <div class="kpi-num kpi-num-green">{{ $money($ms->total_margin ?? 0) }}</div>
                <div class="kpi-lbl">Gross Profit</div>
                <div class="kpi-sub">Profit % of revenue: {{ $grossMarginPctRev }}%</div>
            </div>
            <div class="kpi-box k3">
                <div class="kpi-num kpi-num-amber">{{ $money($is->total_collected ?? 0) }}</div>
                <div class="kpi-lbl">Cash Collected</div>
                <div class="kpi-sub">{{ (int) ($is->total_invoices ?? 0) }} invoices</div>
            </div>
            <div class="kpi-box k4">
                <div class="kpi-num kpi-num-red">{{ $money($is->total_outstanding ?? 0) }}</div>
                <div class="kpi-lbl">Outstanding</div>
                <div class="kpi-sub">{{ (int) ($is->pending_payment ?? 0) }} unpaid invoices</div>
            </div>
            <div class="kpi-box k5">
                <div class="kpi-num kpi-num-amber">{{ (int) ($ms->pending ?? 0) }}</div>
                <div class="kpi-lbl">Pending Jobs</div>
            </div>
            <div class="kpi-box k6">
                <div class="kpi-num kpi-num-green">{{ (int) ($ms->completed ?? 0) }}</div>
                <div class="kpi-lbl">Completed Jobs</div>
            </div>
        </div>

        @if (($ratingsBlock['count'] ?? 0) > 0 || ! empty($ratingsBlock['rows']))
            <div class="card mb-5">
                <div class="card-head">
                    <x-flowos-icon name="star" class="h-4 w-4 shrink-0 text-[var(--muted)]" />
                    <span>Customer satisfaction (FlowChat)</span>
                </div>
                <div class="card-body">
                    <div class="ratings-head-row">
                        <div>
                            <div class="ratings-stat-big ratings-accent">{{ $ratingsBlock['avg'] !== null ? e((string) $ratingsBlock['avg']) : '—' }}</div>
                            <div class="ratings-stat-sub">Average rating (1–5)</div>
                        </div>
                        <div>
                            <div class="ratings-stat-big">{{ (int) ($ratingsBlock['count'] ?? 0) }}</div>
                            <div class="ratings-stat-sub">Ratings in period</div>
                        </div>
                    </div>
                    @if (! empty($ratingsBlock['rows']))
                        <div class="table-x-scroll">
                            <table class="trend-table">
                                <thead><tr><th>Date</th><th>Job</th><th>Customer</th><th>★</th><th>Note</th></tr></thead>
                                <tbody>
                                @foreach ($ratingsBlock['rows'] as $rw)
                                    <tr>
                                        <td class="whitespace-nowrap text-[12px]">{{ e(substr((string) ($rw->rating_received_at ?? ''), 0, 16)) }}</td>
                                        <td class="font-semibold">{{ e((string) ($rw->job_number ?? '')) }}</td>
                                        <td>{{ e((string) ($rw->customer_name ?? '—')) }}</td>
                                        <td class="font-bold">{{ (int) ($rw->customer_rating ?? 0) }}</td>
                                        <td class="max-w-[280px] text-[12px] text-[var(--muted)]">{{ e((string) ($rw->rating_note ?? '')) }}</td>
                                    </tr>
                                @endforeach
                                </tbody>
                            </table>
                        </div>
                    @else
                        <p class="ratings-empty-note">No individual rows in this view.</p>
                    @endif
                </div>
            </div>
        @endif

        <div class="section-grid">

            <div class="card">
                <div class="card-head">
                    <x-flowos-icon name="chart" class="h-4 w-4 shrink-0 text-[var(--muted)]" />
                    <span>Division Comparison</span>
                </div>
                <div class="card-body">
                    @php $totalRev = array_sum(array_map(fn ($d) => (float) ($d->revenue ?? 0), $divs)) ?: 1.0; @endphp
                    @foreach ($divs as $d)
                        @php
                            $color = $divColors[$d->short_code] ?? '#6B7280';
                            $pct = $totalRev > 0 ? ((float) ($d->revenue ?? 0) / $totalRev * 100) : 0;
                        @endphp
                        <div class="bar-row">
                            <div class="bar-label">
                                <span class="font-bold {{ $reportDivLabelTw[$d->short_code] ?? 'text-gray-400' }}">{{ $d->short_code }}</span>
                                <span class="text-[0.7rem] text-[var(--muted)]"> · {{ $d->jobs }} jobs</span>
                            </div>
                            <div class="bar-track">
                                <svg class="bar-svg" viewBox="0 0 100 8" preserveAspectRatio="none" aria-hidden="true">
                                    <rect x="0" y="0" width="{{ min(100, $pct) }}" height="8" rx="4" fill="{{ $color }}" />
                                </svg>
                            </div>
                            <div class="bar-val">{{ $money($d->revenue ?? 0) }}</div>
                        </div>
                    @endforeach
                </div>
            </div>

            <div class="card">
                <div class="card-head">
                    <x-flowos-icon name="credit-card" class="h-4 w-4 shrink-0 text-[var(--muted)]" />
                    <span>Payment Modes</span>
                </div>
                <div class="card-body">
                    @php $maxPay = max(array_map(fn ($p) => (float) ($p->total ?? 0), $payModes) ?: [1.0]); @endphp
                    @foreach ($payModes as $pm)
                        @php
                            $color = $payColors[$pm->payment_mode] ?? '#6B7280';
                            $pct = $maxPay > 0 ? ((float) $pm->total / $maxPay * 100) : 0;
                            $label = $pmLabels[$pm->payment_mode] ?? ucfirst((string) $pm->payment_mode);
                        @endphp
                        <div class="bar-row">
                            <div class="bar-label text-[11px]">{{ $label }}</div>
                            <div class="bar-track">
                                <svg class="bar-svg" viewBox="0 0 100 8" preserveAspectRatio="none" aria-hidden="true">
                                    <rect x="0" y="0" width="{{ min(100, $pct) }}" height="8" rx="4" fill="{{ $color }}" />
                                </svg>
                            </div>
                            <div class="bar-val">{{ $money($pm->total) }}</div>
                        </div>
                    @endforeach
                    @if (empty($payModes))
                        <div class="empty-period">No payments in period</div>
                    @endif
                </div>
            </div>

            <div class="card">
                <div class="card-head">
                    <x-flowos-icon name="trophy" class="h-4 w-4 shrink-0 text-[var(--muted)]" />
                    <span>Top Customers</span>
                </div>
                <div class="card-body">
                    @if (empty($topCustomers))
                        <div class="empty-period">No data in period</div>
                    @else
                        @foreach ($topCustomers as $i => $c)
                            <div class="cust-row">
                                <div class="cust-rank">{{ $i + 1 }}</div>
                                <div>
                                    <div class="cust-name">{{ e($c->name ?? '—') }}</div>
                                    <div class="cust-jobs">{{ $c->jobs }} job{{ (int) $c->jobs !== 1 ? 's' : '' }}</div>
                                </div>
                                <div class="cust-amt">{{ $money($c->revenue) }}</div>
                            </div>
                        @endforeach
                    @endif
                </div>
            </div>

            <div class="card">
                <div class="card-head">
                    <x-flowos-icon name="trending-up" class="h-4 w-4 shrink-0 text-[var(--muted)]" />
                    <span>6-Month Trend</span>
                </div>
                <div class="card-sub">Payment-date trend (with invoice-date fallback). Margin % = Margin ÷ Revenue.</div>
                <div class="card-body p-0">
                    <table class="trend-table">
                        <thead><tr><th>Month</th><th>Jobs</th><th>Revenue</th><th>Cost</th><th>Margin</th><th>Margin %</th><th>Cancelled</th></tr></thead>
                        <tbody>
                        @forelse ($trend as $t)
                            @php
                                $tp = $t->margin_pct ?? null;
                                $tpShow = ($tp !== null && $tp !== '' && is_numeric($tp)) ? (float) $tp : null;
                            @endphp
                            <tr>
                                <td class="font-semibold">{{ e($t->label) }}</td>
                                <td>{{ $t->jobs }}</td>
                                <td class="trend-cell-accent">{{ $money($t->revenue) }}</td>
                                <td class="trend-cell-amber">{{ $money($t->cost) }}</td>
                                <td class="trend-cell-green">{{ $money($t->margin) }}</td>
                                <td class="trend-cell-text">{{ $tpShow !== null ? e((string) $tpShow).'%' : '—' }}</td>
                                <td class="font-semibold">{{ (int) ($t->cancelled ?? 0) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="trend-empty">No data</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

        </div>

        @if (! empty($jobTypes))
            <div class="card">
                <div class="card-head">
                    <x-flowos-icon name="wrench" class="h-4 w-4 shrink-0 text-[var(--muted)]" />
                    <span>Job Types</span>
                </div>
                <div class="card-body">
                    @php $maxJt = max(array_map(fn ($jt) => (float) ($jt->revenue ?? 0), $jobTypes) ?: [1.0]); @endphp
                    @foreach ($jobTypes as $jt)
                        @php $pct = $maxJt > 0 ? ((float) $jt->revenue / $maxJt * 100) : 0; @endphp
                        <div class="bar-row">
                            <div class="bar-label">{{ e($jt->service_type) }} <span class="text-[0.7rem] text-[var(--muted)]">({{ $jt->cnt }})</span></div>
                            <div class="bar-track">
                                <svg class="bar-svg text-[var(--accent)]" viewBox="0 0 100 8" preserveAspectRatio="none" aria-hidden="true">
                                    <rect class="bar-fill-accent" x="0" y="0" width="{{ min(100, $pct) }}" height="8" rx="4" />
                                </svg>
                            </div>
                            <div class="bar-val">{{ $money($jt->revenue) }}</div>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

    </div>
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/transitions.js') }}"></script>
@endpush
