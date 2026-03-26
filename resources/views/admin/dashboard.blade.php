<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard — SST Ventures OS</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="{{ asset('assets/js/theme-init.js') }}"></script>
    <link rel="stylesheet" href="{{ asset('assets/css/theme.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/admin-dashboard.css') }}">
</head>
<body class="admin-app app-shell has-mobile-nav">

@include('admin.partials.sidebar')

<div class="admin-main">
    @include('admin.partials.topbar')

    <div class="admin-page">
        <div class="admin-breadcrumb">
            <span>Dashboard</span>
        </div>

        <section class="briefing-pulse" aria-labelledby="briefing-heading">
            <div class="briefing-header">
                <div class="briefing-greeting">
                    <div class="briefing-orb" aria-hidden="true">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" width="24" height="24" style="color:rgba(255,255,255,.95)">
                            <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10"/>
                            <path d="m9 12 2 2 4-4"/>
                        </svg>
                    </div>
                    <div>
                        <h2 id="briefing-heading">Good {{ $greetingPeriod }}, {{ auth()->user()->name }}.</h2>
                        <p>Here's your briefing for {{ now()->format('l, j F Y') }}</p>
                    </div>
                </div>
                <div class="pulse-badge {{ $pulseStatus }}" role="status">
                    <span class="pulse-dot" aria-hidden="true"></span>
                    {{ $pulseMessage }}
                </div>
            </div>
            <div class="briefing-body">
                <div>
                    <div class="briefing-insights">
                        <div class="briefing-insight">
                            <span class="bullet" aria-hidden="true">•</span>
                            <span>
                                <strong>Today:</strong> {{ $jobsToday }} job{{ $jobsToday === 1 ? '' : 's' }} created,
                                {{ $unapprovedToday }} awaiting approval
                                @if ($pendingResetCount > 0)
                                    , {{ $pendingResetCount }} password reset{{ $pendingResetCount === 1 ? '' : 's' }} pending
                                @endif
                                .
                            </span>
                        </div>
                        <div class="briefing-insight">
                            <span class="bullet" aria-hidden="true">•</span>
                            <span>
                                <strong>This week:</strong> {{ $jobsCompletedWeek }} job{{ $jobsCompletedWeek === 1 ? '' : 's' }} completed,
                                {{ $customersWeek }} customer{{ $customersWeek === 1 ? '' : 's' }} with jobs.
                            </span>
                        </div>
                        @if ($divisionAlert)
                            <div class="briefing-insight">
                                <span class="bullet" aria-hidden="true">•</span>
                                <span><strong>Attention:</strong> {{ $divisionAlert }} has the most pending work.</span>
                            </div>
                        @endif
                    </div>
                    <div class="briefing-actions">
                        @if ($unapprovedToday > 0)
                            <a href="{{ url('/admin/approve-day') }}" class="briefing-btn primary">Review approvals →</a>
                        @endif
                        @if ($pendingResetCount > 0)
                            <a href="{{ url('/admin/employees') }}" class="briefing-btn primary">Password resets →</a>
                        @endif
                        <a href="{{ url('/admin/jobs') }}" class="briefing-btn secondary">View all jobs</a>
                        <a href="{{ url('/admin/reports') }}" class="briefing-btn secondary">Reports</a>
                    </div>
                    @if (! empty($upcomingFollowups))
                        <div class="briefing-insights briefing-followups">
                            <div class="briefing-insight">
                                <span class="bullet" aria-hidden="true">📋</span>
                                <span><strong>Upcoming follow-ups (7 days)</strong></span>
                            </div>
                            @foreach ($upcomingFollowups as $fu)
                                <div class="briefing-insight link-row">
                                    <a href="{{ url('/flowchat/#job-'.(int)($fu['job_id'] ?? 0)) }}" class="briefing-link">{{ $fu['job_number'] ?? '' }}</a>
                                    · {{ $fu['customer_name'] ?? '' }}
                                    · {{ $fu['followup_type'] ?? '' }}
                                    · due {{ $fu['due_date'] ?? '' }}
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
                <div class="pulse-panel">
                    <div class="pulse-panel-title">Live Ops Pulse</div>
                    <div class="div-pulse-row">
                        @foreach ($divisionPulse as $dp)
                            <div class="div-pulse-item {{ $dp['pending'] > 0 ? 'has-pending' : '' }}">
                                <span class="dot" aria-hidden="true"></span>
                                {{ $dp['code'] }}
                                @if ($dp['pending'] > 0)
                                    <span class="cnt">{{ $dp['pending'] }} pending</span>
                                @endif
                            </div>
                        @endforeach
                    </div>
                    <div class="pulse-metrics">
                        <div class="pulse-metric">
                            <div class="pulse-metric-val">{{ $jobsToday }}</div>
                            <div class="pulse-metric-lbl">Jobs today</div>
                        </div>
                        <div class="pulse-metric">
                            <div class="pulse-metric-val">{{ $activeEmployeesToday }}</div>
                            <div class="pulse-metric-lbl">Active today</div>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <section class="admin-card" aria-labelledby="review-heading">
            <div class="card-head flex-wrap">
                <div>
                    <div class="card-title" id="review-heading">📋 Today's Review</div>
                    <div class="card-sub">End-of-day job approval</div>
                </div>
                @if ($unapprovedToday > 0)
                    <a href="{{ url('/admin/approve-day') }}" class="card-btn">Review Now →</a>
                @endif
            </div>
            <div class="review-card-body">
                <div class="review-count {{ $unapprovedToday > 0 ? 'alert' : 'ok' }}">{{ $unapprovedToday }}</div>
                <div class="review-text-wrap">
                    <div class="review-title">
                        @if ($unapprovedToday === 0)
                            All caught up!
                        @else
                            job{{ $unapprovedToday === 1 ? '' : 's' }} pending approval
                        @endif
                    </div>
                    <div class="review-sub">Jobs created today awaiting admin approval</div>
                </div>
                @if ($unapprovedToday > 0)
                    <span class="badge badge-pending badge-pending-lg">⏳ Pending</span>
                @else
                    <span class="review-ok-emoji" aria-hidden="true">✅</span>
                @endif
            </div>
        </section>

        <div class="stats-grid" role="list">
            <div class="stat-card blue" role="listitem">
                <div class="stat-top">
                    <div class="stat-icon blue" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 01-2 2H5a2 2 0 01-2-2V5a2 2 0 012-2h11"/></svg>
                    </div>
                </div>
                <div class="stat-label">Total Jobs</div>
                <div class="stat-value">{{ $total_jobs }}</div>
                <div class="stat-sub">Across all divisions</div>
            </div>
            <div class="stat-card green" role="listitem">
                <div class="stat-top">
                    <div class="stat-icon green" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/></svg>
                    </div>
                </div>
                <div class="stat-label">Customers</div>
                <div class="stat-value">{{ $total_customers }}</div>
                <div class="stat-sub">Registered customers</div>
            </div>
            <div class="stat-card amber" role="listitem">
                <div class="stat-top">
                    <div class="stat-icon amber" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="1" y="4" width="22" height="16" rx="2"/><line x1="1" y1="10" x2="23" y2="10"/></svg>
                    </div>
                </div>
                <div class="stat-label">Invoices</div>
                <div class="stat-value">{{ $total_invoices }}</div>
                <div class="stat-sub">Total invoices</div>
            </div>
            <div class="stat-card red" role="listitem">
                <div class="stat-top">
                    <div class="stat-icon red" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 00-4-4H8a4 4 0 00-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                    </div>
                </div>
                <div class="stat-label">Employees</div>
                <div class="stat-value">{{ $total_employees }}</div>
                <div class="stat-sub">Active team members</div>
            </div>
        </div>

        <div class="div-grid" role="list">
            @foreach ($divisionCards as $div)
                <article class="div-card" role="listitem">
                    <div class="div-head">
                        <span class="div-code {{ $div['badge_class'] }}">{{ $div['short_code'] }}</span>
                        <span class="div-status">● Active</span>
                    </div>
                    <div class="div-name">{{ $div['name'] }}</div>
                    <div class="div-desc">{{ $div['description'] ?? '—' }}</div>
                    <div class="div-stat">
                        <div class="div-stat-item">
                            <span>{{ $div['job_count'] }}</span>
                            Total Jobs
                        </div>
                        <div class="div-stat-item">
                            <span>{{ $div['pending_count'] }}</span>
                            Pending
                        </div>
                    </div>
                </article>
            @endforeach
        </div>

        <section class="recent-jobs-section" aria-labelledby="recent-jobs-heading">
            <div class="recent-jobs-header">
                <h2 class="recent-jobs-title" id="recent-jobs-heading">Recent Jobs</h2>
                <p class="recent-jobs-sub">Latest activity by department</p>
            </div>
            <div class="recent-jobs-grid">
                @foreach ($recentByDivision as $code => $data)
                    <div class="recent-panel recent-panel-{{ $code }}" style="--panel-border:{{ $data['accent']['border'] }};--panel-bg:{{ $data['accent']['bg'] }};--panel-head:{{ $data['accent']['head'] }}">
                        <div class="recent-panel-head">
                            <span class="recent-panel-badge">{{ strtoupper($code) }}</span>
                            <span class="recent-panel-name">{{ $data['name'] }}</span>
                            <span class="recent-panel-count">{{ count($data['jobs']) }}</span>
                        </div>
                        <div class="recent-panel-body">
                            @if (! empty($data['jobs']))
                                <ul class="recent-job-list">
                                    @foreach ($data['jobs'] as $job)
                                        <li class="recent-job-item">
                                            <a href="{{ url('/jobs/'.$job['id']) }}" class="recent-job-link">
                                                <span class="recent-job-num">{{ $job['job_number'] }}</span>
                                                <span class="recent-job-cust">{{ $job['customer_name'] ?? '—' }}</span>
                                                <span class="recent-job-meta">
                                                    <span class="badge {{ $job['_status_class'] }}">{{ $job['status'] }}</span>
                                                    <span class="recent-job-date">{{ $job['_date_label'] }}</span>
                                                </span>
                                            </a>
                                        </li>
                                    @endforeach
                                </ul>
                            @else
                                <div class="recent-panel-empty">
                                    <span class="recent-empty-icon" aria-hidden="true">—</span>
                                    <span>No jobs yet</span>
                                </div>
                            @endif
                        </div>
                        <a href="{{ url('/admin/jobs?div='.urlencode(strtoupper($code))) }}" class="recent-panel-footer">View all {{ strtoupper($code) }} jobs →</a>
                    </div>
                @endforeach
            </div>
        </section>
    </div>
</div>

@include('admin.partials.mobile_nav', ['active' => 'dashboard'])

</body>
</html>
