@extends('layouts.shell', [
    'mobileNavActive' => $mobileNavActive,
])

@php
    use App\Support\WhatsAppNumber;
    $c = $customer;
    $name = (string) ($c->name ?? '');
    $parts = $name === '' ? [] : array_values(array_filter(preg_split('/\s+/u', trim($name)) ?: []));
    $initials = $name !== '' ? mb_strtoupper(mb_substr($name, 0, 1)) : '?';
    if (count($parts) >= 2) {
        $initials = mb_strtoupper(mb_substr($parts[0], 0, 1).mb_substr($parts[count($parts) - 1], 0, 1));
    }
    $avatarColor = $div['color'] ?? '#FFEE32';
    $statusChipClass = match ($crmStatus) {
        'new' => 'p-chip--status-new',
        'idle' => 'p-chip--status-idle',
        'risk' => 'p-chip--status-risk',
        default => 'p-chip--status-active',
    };
    $channelClass = function (?string $ch): string {
        return match (strtolower((string) $ch)) {
            'call' => 'crm-log-channel--call',
            'whatsapp' => 'crm-log-channel--whatsapp',
            'email' => 'crm-log-channel--email',
            'visit' => 'crm-log-channel--visit',
            default => 'crm-log-channel--default',
        };
    };
    $channelLabel = function (?string $ch): string {
        return match (strtolower((string) $ch)) {
            'call' => 'Call',
            'whatsapp' => 'WhatsApp',
            'email' => 'Email',
            'visit' => 'Visit',
            'other' => 'Other',
            default => ucfirst((string) $ch),
        };
    };
    $canRepeatJob = $role === 'employee';
    $invoiceListUrl = fn (?string $invoiceNumber = null): string => route('invoices.index', array_filter(
        ['customer_id' => $customerId, 'q' => $invoiceNumber],
        fn ($v) => $v !== null && $v !== ''
    ));
@endphp

@section('title', $name.' — CRM — SST Ventures OS')

@section('content')
    <div
        class="crm-customer-page"
        x-data="{
            openJobs: {},
            logUrl: @js(route('crm.customers.contact', $customerId)),
            logCh(channel) {
                const m = document.querySelector('meta[name=csrf-token]');
                const t = m ? m.getAttribute('content') : '';
                if (!t) return;
                const b = new URLSearchParams({ _token: t, channel: channel });
                fetch(this.logUrl, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': t,
                        Accept: 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: b,
                    keepalive: true,
                }).catch(() => {});
            },
            toggleJob(id) {
                this.openJobs[id] = !this.openJobs[id];
            },
        }"
    >
        @include('admin.partials.breadcrumb', [
            'segments' => [
                ['label' => 'Customers', 'url' => $crmUrls['customersBack']],
                ['label' => $name !== '' ? $name : 'Customer'],
                ['label' => 'CRM'],
            ],
        ])

        <div class="crm-topbar">
            <a href="{{ $crmUrls['customersBack'] }}" class="topbar-back" title="Back to customers">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><polyline points="15 18 9 12 15 6"/></svg>
            </a>
            <div>
                <div class="topbar-title">{{ $name !== '' ? $name : 'Customer #'.$customerId }}</div>
                <div class="topbar-sub">
                    {{ $totalJobs }} job{{ $totalJobs !== 1 ? 's' : '' }}
                    @if ($div)
                        · {{ $div['code'] }}
                    @endif
                    @if ($outstanding > 0.01)
                        · <span style="color:var(--red);font-weight:700;">Outstanding ₹{{ number_format($outstanding, 0) }}</span>
                    @endif
                </div>
            </div>
            <div class="topbar-right">
                @if ($role !== 'admin')
                    <a
                        href="{{ $crmUrls['newJob'] }}"
                        class="tb-btn-text"
                        style="background:var(--accent-bg);color:var(--accent);border-color:var(--accent-border);"
                        title="New Job"
                    >
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="16"/><line x1="8" y1="12" x2="16" y2="12"/></svg>
                        New Job
                    </a>
                @endif
            </div>
        </div>

        @if (session('crm_flash'))
            <div class="crm-flash" role="status">{{ session('crm_flash') }}</div>
        @endif

        @if (session('error'))
            <div class="mb-4 rounded-lg border border-red-500/35 bg-red-500/10 px-4 py-3 text-[13px] text-red-100" role="alert">
                {{ session('error') }}
            </div>
        @endif

        {{-- Profile banner (legacy: prominent name + badges) --}}
        <div class="profile-banner card--elevated section-gap">
            <div class="profile-header">
                <div class="profile-avatar" style="background:{{ $avatarColor }}22;border:2px solid {{ $avatarColor }}44;">
                    <span style="color:{{ $avatarColor }}">{{ $initials }}</span>
                </div>
                <div class="profile-info">
                    <div class="profile-name-row">
                        <div class="profile-name" style="margin-bottom:0;">{{ $name !== '' ? $name : 'Customer #'.$customerId }}</div>
                        <div class="profile-badges">
                            @if ($div)
                                <span class="div-badge" style="background:{{ $div['bg'] }};color:{{ $div['color'] }};border:1px solid {{ $div['color'] }}44;">{{ $div['code'] }}</span>
                            @endif
                            <span class="p-chip {{ $statusChipClass }}">{{ $crmStatusLabel }}</span>
                            <span class="p-chip p-chip--type">{{ $typeBadge }}</span>
                            @if ($loyaltyBadge !== '')
                                <span class="p-chip p-chip--loyalty">{{ $loyaltyBadge }}</span>
                            @endif
                            @if ($isTop10 && $invTotal > 0)
                                <span class="p-chip" style="background:rgba(255,238,50,.12);color:var(--accent);border:1px solid rgba(255,238,50,.35);">Top revenue band</span>
                            @endif
                        </div>
                    </div>
                    @if ($outstanding > 0.01)
                        <div style="font-size:.95rem;font-weight:800;color:var(--red);margin-bottom:8px;">Outstanding ₹{{ number_format($outstanding, 0) }} · follow up before new work</div>
                    @endif
                    <div class="profile-meta">
                        @if (! empty($c->mobile))
                            <span class="meta-item">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M22 16.92v3a2 2 0 01-2.18 2 19.79 19.79 0 01-8.63-3.07 19.5 19.5 0 01-6-6 19.79 19.79 0 01-3.07-8.67A2 2 0 014.11 2h3a2 2 0 012 1.72 12.84 12.84 0 00.7 2.81 2 2 0 01-.45 2.11L8.09 9.91a16 16 0 006 6l1.27-1.27a2 2 0 012.11-.45 12.84 12.84 0 002.81.7A2 2 0 0122 16.92z"/></svg>
                                <a href="tel:{{ $c->mobile }}" @click="logCh('call')">{{ $c->mobile }}</a>
                            </span>
                        @endif
                        @if (! empty($c->email))
                            <span class="meta-item">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/></svg>
                                <a href="mailto:{{ $c->email }}" @click="logCh('email')">{{ $c->email }}</a>
                            </span>
                        @endif
                        @if (! empty($c->area))
                            <span class="meta-item">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0118 0z"/><circle cx="12" cy="10" r="3"/></svg>
                                {{ $c->area }}
                            </span>
                        @endif
                        @if ($daysSinceActivity !== null)
                            <span class="meta-item">Last activity {{ (int) $daysSinceActivity }}d ago</span>
                        @endif
                    </div>
                    <div class="identity-strip">
                        <div class="id-cell"><span class="k">Lifetime invoiced</span><span class="v">₹{{ number_format($invTotal, 0) }}</span></div>
                        <div class="id-cell"><span class="k">Collected</span><span class="v">₹{{ number_format($invPaid, 0) }}</span></div>
                        <div class="id-cell"><span class="k">Job value (est.)</span><span class="v">₹{{ number_format($totalJobAmount, 0) }}</span></div>
                        <div class="id-cell"><span class="k">Avg order</span><span class="v">₹{{ number_format($aov, 0) }}</span></div>
                        <div class="id-cell"><span class="k">Last job</span><span class="v">{{ $lastJobTs ? date('d M Y', $lastJobTs) : '—' }}</span></div>
                        <div class="id-cell"><span class="k">Days since job</span><span class="v">{{ $daysSinceJob !== null ? (int) $daysSinceJob : '—' }}</span></div>
                        <div class="id-cell"><span class="k">Payment speed</span><span class="v">{{ $paySpeed !== null ? '~'.$paySpeed.'d after invoice' : '—' }}</span></div>
                    </div>
                    <div class="value-meter">
                        <div style="font-size:.72rem;font-weight:700;color:var(--muted);text-transform:uppercase;margin-bottom:6px;">Relationship strength</div>
                        <div class="value-meter-track"><div class="value-meter-fill" style="width:{{ min(100, (int) $valueScore) }}%"></div></div>
                        <div class="value-meter-meta"><span>Score {{ (int) $valueScore }}/100</span><span>Revenue · frequency · recency</span></div>
                    </div>
                    <div class="qa-panel">
                        @if ($role !== 'admin')
                            <a href="{{ $crmUrls['newJob'] }}" class="qa-link qa-link--primary">＋ New job</a>
                        @endif
                        <a href="{{ $crmUrls['invoices'] }}" class="qa-link">🧾 Invoices</a>
                        <a href="{{ $crmUrls['editCustomer'] }}" class="qa-link">✏️ {{ $role === 'employee' ? 'Edit customer' : 'View record' }}</a>
                        @if (! empty($c->mobile))
                            <a href="tel:{{ $c->mobile }}" class="qa-link" @click="logCh('call')">📞 Call</a>
                            <a href="https://wa.me/{{ WhatsAppNumber::forUrl($c->mobile) }}" target="_blank" rel="noopener noreferrer" class="qa-link" @click="logCh('whatsapp')">💬 WhatsApp</a>
                        @endif
                        @if (! empty($c->gps_lat) && ! empty($c->gps_lng))
                            <a href="https://maps.google.com/?q={{ $c->gps_lat }},{{ $c->gps_lng }}" target="_blank" rel="noopener noreferrer" class="qa-link" @click="logCh('visit')">📍 Map (GPS)</a>
                        @elseif ($mapsUrl !== '')
                            <a href="{{ $mapsUrl }}" target="_blank" rel="noopener noreferrer" class="qa-link" @click="logCh('visit')">📍 Map (address)</a>
                        @endif
                    </div>
                </div>
                <div class="profile-actions">
                    @if ($role !== 'admin')
                        <a href="{{ $crmUrls['newJob'] }}" class="btn btn-primary">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="16"/><line x1="8" y1="12" x2="16" y2="12"/></svg>
                            New Job
                        </a>
                    @endif
                    @if (! empty($c->mobile))
                        <a href="tel:{{ $c->mobile }}" class="btn btn-green" @click="logCh('call')">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M22 16.92v3a2 2 0 01-2.18 2 19.79 19.79 0 01-8.63-3.07 19.5 19.5 0 01-6-6 19.79 19.79 0 01-3.07-8.67A2 2 0 014.11 2h3a2 2 0 012 1.72 12.84 12.84 0 00.7 2.81 2 2 0 01-.45 2.11L8.09 9.91a16 16 0 006 6l1.27-1.27a2 2 0 012.11-.45 12.84 12.84 0 002.81.7A2 2 0 0122 16.92z"/></svg>
                            Call
                        </a>
                        <a href="https://wa.me/{{ WhatsAppNumber::forUrl($c->mobile) }}" target="_blank" rel="noopener noreferrer" class="btn btn-wa" @click="logCh('whatsapp')">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M21 11.5a8.38 8.38 0 01-.9 3.8 8.5 8.5 0 01-7.6 4.7 8.38 8.38 0 01-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 01-.9-3.8 8.5 8.5 0 014.7-7.6 8.38 8.38 0 013.8-.9h.5a8.48 8.48 0 018 8v.5z"/></svg>
                            WhatsApp
                        </a>
                    @endif
                    @if (! empty($c->gps_lat) && ! empty($c->gps_lng))
                        <a href="https://maps.google.com/?q={{ $c->gps_lat }},{{ $c->gps_lng }}" target="_blank" rel="noopener noreferrer" class="btn btn-outline" @click="logCh('visit')">📍 Map</a>
                    @elseif ($mapsUrl !== '')
                        <a href="{{ $mapsUrl }}" target="_blank" rel="noopener noreferrer" class="btn btn-outline" @click="logCh('visit')">📍 Map</a>
                    @endif
                </div>
            </div>
        </div>

        <div class="grid-2">
            {{-- Left column --}}
            <div>
                <div class="card card--elevated section-gap">
                    <div class="card-head">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/></svg>
                        <span class="card-title">Business insights</span>
                    </div>
                    <div class="stats-grid">
                        <div class="stat-box stat-blue">
                            <div class="stat-num" style="color:var(--accent)">{{ (int) $totalJobs }}</div>
                            <div class="stat-label">Total jobs</div>
                        </div>
                        <div class="stat-box stat-amber">
                            <div class="stat-num" style="color:var(--amber)">{{ (int) $activeJobs }}</div>
                            <div class="stat-label">In progress</div>
                        </div>
                        <div class="stat-box stat-green">
                            <div class="stat-num" style="color:var(--green)">{{ (int) $doneJobs }}</div>
                            <div class="stat-label">Completed</div>
                        </div>
                        <div class="stat-box stat-total" style="grid-column:span 2">
                            <div class="stat-num" style="color:var(--text)">₹{{ number_format($invTotal > 0 ? $invTotal : $totalJobAmount, 0) }}</div>
                            <div class="stat-label">Invoiced (lifetime)@if ($invTotal == 0 && $totalJobAmount > 0) *@endif</div>
                        </div>
                    </div>
                    <p class="insight-line">
                        @if ($jobsThisMonth === 0)
                            No jobs entered this month yet.
                        @elseif ($jobTrend > 0)
                            📈 {{ (int) $jobTrend }} more job{{ $jobTrend !== 1 ? 's' : '' }} this month vs last.
                        @elseif ($jobTrend < 0)
                            📉 {{ (int) abs($jobTrend) }} fewer job{{ abs($jobTrend) !== 1 ? 's' : '' }} this month vs last.
                        @else
                            Flat job volume month over month.
                        @endif
                        @if ($activeJobs === 0 && $totalJobs > 0)
                            No open jobs —
                            {{ $daysSinceJob !== null && $daysSinceJob > 90 ? 'consider a check-in.' : 'ready for the next booking.' }}
                        @endif
                    </p>
                    @if ($daysSinceJob !== null && $daysSinceJob >= 180)
                        <p class="insight-line" style="color:var(--amber);font-weight:600;">Re-engage: no job in {{ (int) $daysSinceJob }} days — reach out with an offer or follow-up.</p>
                    @endif
                    @if ($outstanding > 0.01)
                        <p class="insight-line" style="color:var(--red);font-weight:600;">₹{{ number_format($outstanding, 0) }} outstanding on invoices — collect before large new orders.</p>
                    @endif
                </div>

                @if ($adminProfit)
                    <div class="card card--elevated section-gap" style="border-color:rgba(255,238,50,.25);">
                        <div class="card-head">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 2v20M17 5H9.5a3.5 3.5 0 000 7h5a3.5 3.5 0 010 7H6"/></svg>
                            <span class="card-title">Admin · Profit view @if (! empty($adminProfit['from_jobs']))<small style="font-size:.7rem;color:var(--muted);font-weight:400">(from jobs)</small>@endif</span>
                        </div>
                        <div class="stats-grid">
                            <div class="stat-box stat-total" style="grid-column:span 1">
                                <div class="stat-num" style="font-size:1.1rem">₹{{ number_format($adminProfit['revenue'], 0) }}</div>
                                <div class="stat-label">Invoice revenue</div>
                            </div>
                            <div class="stat-box stat-amber" style="grid-column:span 1">
                                <div class="stat-num" style="font-size:1.1rem">₹{{ number_format($adminProfit['cost'], 0) }}</div>
                                <div class="stat-label">Vendor cost</div>
                            </div>
                            <div class="stat-box stat-green" style="grid-column:span 2">
                                <div class="stat-num" style="font-size:1.15rem;color:{{ $adminProfit['profit'] >= 0 ? 'var(--green)' : 'var(--red)' }}">₹{{ number_format($adminProfit['profit'], 0) }}</div>
                                <div class="stat-label">Gross profit (excl. GST nuances)</div>
                            </div>
                        </div>
                    </div>
                @endif

                <div class="card">
                    <div class="card-head">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M22 16.92v3a2 2 0 01-2.18 2 19.79 19.79 0 01-8.63-3.07 19.5 19.5 0 01-6-6 19.79 19.79 0 01-3.07-8.67A2 2 0 014.11 2h3a2 2 0 012 1.72 12.84 12.84 0 00.7 2.81 2 2 0 01-.45 2.11L8.09 9.91a16 16 0 006 6l1.27-1.27a2 2 0 012.11-.45 12.84 12.84 0 002.81.7A2 2 0 0122 16.92z"/></svg>
                        <span class="card-title">Contact details</span>
                    </div>
                    @if (! empty($c->mobile))
                        <div class="info-row">
                            <span class="info-label">
                                <svg class="info-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M22 16.92v3a2 2 0 01-2.18 2 19.79 19.79 0 01-8.63-3.07 19.5 19.5 0 01-6-6 19.79 19.79 0 01-3.07-8.67A2 2 0 014.11 2h3a2 2 0 012 1.72 12.84 12.84 0 00.7 2.81 2 2 0 01-.45 2.11L8.09 9.91a16 16 0 006 6l1.27-1.27a2 2 0 012.11-.45 12.84 12.84 0 002.81.7A2 2 0 0122 16.92z"/></svg>
                                Mobile 1
                            </span>
                            <span class="info-value"><a href="tel:{{ $c->mobile }}" @click="logCh('call')">{{ $c->mobile }}</a></span>
                        </div>
                    @endif
                    @if (! empty($c->mobile2))
                        <div class="info-row">
                            <span class="info-label">
                                <svg class="info-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M22 16.92v3a2 2 0 01-2.18 2 19.79 19.79 0 01-8.63-3.07 19.5 19.5 0 01-6-6 19.79 19.79 0 01-3.07-8.67A2 2 0 014.11 2h3a2 2 0 012 1.72 12.84 12.84 0 00.7 2.81 2 2 0 01-.45 2.11L8.09 9.91a16 16 0 006 6l1.27-1.27a2 2 0 012.11-.45 12.84 12.84 0 002.81.7A2 2 0 0122 16.92z"/></svg>
                                Mobile 2
                            </span>
                            <span class="info-value"><a href="tel:{{ $c->mobile2 }}" @click="logCh('call')">{{ $c->mobile2 }}</a></span>
                        </div>
                    @endif
                    @if (! empty($c->email))
                        <div class="info-row">
                            <span class="info-label">
                                <svg class="info-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/></svg>
                                Email
                            </span>
                            <span class="info-value"><a href="mailto:{{ $c->email }}" @click="logCh('email')">{{ $c->email }}</a></span>
                        </div>
                    @endif
                    @if (! empty($c->area))
                        <div class="info-row">
                            <span class="info-label">
                                <svg class="info-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0118 0z"/><circle cx="12" cy="10" r="3"/></svg>
                                Area
                            </span>
                            <span class="info-value">{{ $c->area }}</span>
                        </div>
                    @endif
                    @if (! empty($c->address))
                        <div class="info-row">
                            <span class="info-label">
                                <svg class="info-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0118 0z"/><circle cx="12" cy="10" r="3"/></svg>
                                Address
                            </span>
                            <span class="info-value">{{ $c->address }}</span>
                        </div>
                    @endif
                    @if (! empty($c->site_type))
                        <div class="info-row">
                            <span class="info-label">
                                <svg class="info-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 9l9-7 9 7v11a2 2 0 01-2 2H5a2 2 0 01-2-2z"/></svg>
                                Site type
                            </span>
                            <span class="info-value">{{ $c->site_type }}</span>
                        </div>
                    @endif
                    @if (! empty($c->gps_lat) && ! empty($c->gps_lng))
                        <div class="info-row">
                            <span class="info-label">
                                <svg class="info-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0118 0z"/><circle cx="12" cy="10" r="3"/></svg>
                                Location
                            </span>
                            <span class="info-value"><a href="https://maps.google.com/?q={{ $c->gps_lat }},{{ $c->gps_lng }}" target="_blank" rel="noopener noreferrer" @click="logCh('visit')">Open in Maps</a></span>
                        </div>
                    @endif
                    <div class="info-row">
                        <span class="info-label">
                            <svg class="info-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                            Customer since
                        </span>
                        <span class="info-value">{{ $c->created_at ? \Illuminate\Support\Carbon::parse($c->created_at)->format('d M Y') : '—' }}</span>
                    </div>
                </div>

                <div class="card card--elevated section-gap">
                    <div class="card-head">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
                        <span class="card-title">Documents &amp; files</span>
                    </div>
                    <form method="post" action="{{ route('crm.customers.action', $customerId) }}" enctype="multipart/form-data" style="margin-bottom:14px;display:flex;flex-wrap:wrap;gap:8px;align-items:center;">
                        @csrf
                        <input type="hidden" name="action" value="upload_attachment">
                        <input type="file" name="crm_file" required accept=".pdf,.jpg,.jpeg,.png,.webp,.gif,.doc,.docx,.xls,.xlsx,.txt" style="font-size:.78rem;max-width:100%;">
                        <button type="submit" class="btn btn-primary" style="padding:8px 14px;font-size:.78rem;">Upload</button>
                    </form>
                    @if (count($attachments) === 0)
                        <p style="font-size:.8rem;color:var(--muted);">No files yet — GST certs, contracts, sample photos.</p>
                    @else
                        @foreach ($attachments as $at)
                            <div class="attach-row">
                                <div>
                                    <a href="{{ asset($at->stored_path) }}" target="_blank" rel="noopener noreferrer">{{ $at->filename }}</a>
                                    <div style="font-size:.68rem;color:var(--muted);margin-top:2px;">{{ $at->uploader ?? '—' }} · {{ $at->created_at ? \Illuminate\Support\Carbon::parse($at->created_at)->format('d M Y H:i') : '' }}</div>
                                </div>
                                <form method="post" action="{{ route('crm.customers.action', $customerId) }}" style="margin:0;" onsubmit="return confirm('Delete this file?');">
                                    @csrf
                                    <input type="hidden" name="action" value="delete_attachment">
                                    <input type="hidden" name="attachment_id" value="{{ (int) $at->id }}">
                                    <button type="submit" style="font-size:.72rem;padding:4px 10px;border-radius:6px;border:1px solid var(--border);background:transparent;color:var(--red);cursor:pointer;">Remove</button>
                                </form>
                            </div>
                        @endforeach
                    @endif
                </div>

                <div class="card card--elevated section-gap">
                    <div class="card-head">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
                        <span class="card-title">Team notes (internal)</span>
                    </div>
                    <p style="font-size:.74rem;color:var(--muted);margin-bottom:10px;">Not shown on invoices — for your crew only.</p>
                    <form method="post" action="{{ route('crm.customers.action', $customerId) }}">
                        @csrf
                        <input type="hidden" name="action" value="save_internal_notes">
                        <textarea name="internal_notes" rows="5" class="form-input-crm">{{ old('internal_notes', $c->internal_notes ?? '') }}</textarea>
                        <button type="submit" class="btn btn-primary" style="margin-top:10px;padding:8px 16px;font-size:.8rem;">Save team notes</button>
                    </form>
                </div>

                @if (! empty($c->notes))
                    <div class="card card--elevated section-gap">
                        <div class="card-head">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
                            <span class="card-title">Account notes</span>
                        </div>
                        <div class="notes-box">{{ e($c->notes) }}</div>
                    </div>
                @endif
            </div>

            {{-- Right column — Job history --}}
            <div>
                <div class="card">
                    <div class="card-head" style="justify-content:space-between;flex-wrap:wrap;gap:8px;">
                        <div style="display:flex;align-items:center;gap:10px;">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 01-2 2H5a2 2 0 01-2-2V5a2 2 0 012-2h11"/></svg>
                            <span class="card-title">Job history</span>
                        </div>
                        @if ($role !== 'admin')
                            <a href="{{ $crmUrls['newJob'] }}" style="font-size:.78rem;color:var(--blue);text-decoration:none;font-weight:600;text-transform:none;letter-spacing:0;">＋ New Job</a>
                        @endif
                    </div>

                    @if ($jobs->isEmpty())
                        <div class="empty-jobs">
                            <div class="empty-jobs-icon" aria-hidden="true">📋</div>
                            <div>No jobs yet for this customer.</div>
                            @if ($role !== 'admin')
                                <a href="{{ $crmUrls['newJob'] }}" class="btn btn-primary" style="margin-top:14px;">＋ Create first job</a>
                            @endif
                        </div>
                    @else
                        <div class="timeline-wrap">
                            @foreach ($jobs as $j)
                                @php
                                    $jid = (int) $j->id;
                                    $inv = $invoicesByJob[$jid] ?? null;
                                    $lines = $itemsByJob[$jid] ?? [];
                                    $st = $statusMap[$j->status] ?? ['color' => '#6B7280', 'bg' => 'rgba(107,114,128,.15)', 'dot' => false];
                                    $jobOpenUrl = $role === 'admin'
                                        ? route('admin.jobs.index', ['q' => $j->job_number ?? ''])
                                        : route('employee.jobs.show', $jid);
                                    $repeatUrl = $canRepeatJob
                                        ? route('employee.jobs.create', ['customer_id' => $customerId, 'customer_name' => $name, 'clone_from' => $jid])
                                        : null;
                                @endphp
                                <div class="job-tl-item">
                                    <span class="job-tl-dot" style="background:{{ $st['color'] }};"></span>
                                    <div class="job-tl-head">
                                        <div>
                                            <span class="job-number">{{ $j->job_number }}</span>
                                            <span
                                                class="crm-status-badge"
                                                style="background:{{ $st['bg'] }};color:{{ $st['color'] }};border:1px solid {{ $st['color'] }}44;"
                                            >
                                                @if (! empty($st['dot']))
                                                    <span class="crm-status-dot" style="background:{{ $st['color'] }}"></span>
                                                @endif
                                                {{ $j->status }}
                                            </span>
                                            @if (($j->priority ?? '') === 'urgent')
                                                <span class="job-tag job-tag--urgent">#Urgent</span>
                                            @endif
                                            @if (($j->priority ?? '') === 'high')
                                                <span class="job-tag job-tag--high">#High</span>
                                            @endif
                                        </div>
                                        <div class="job-tl-actions">
                                            @if ($repeatUrl)
                                                <a href="{{ $repeatUrl }}">🔁 Repeat</a>
                                            @endif
                                            <a href="{{ $jobOpenUrl }}">Open job</a>
                                            @if ($inv)
                                                <a href="{{ $invoiceListUrl($inv->invoice_number ?? null) }}">Invoice</a>
                                            @endif
                                        </div>
                                    </div>
                                    <a href="{{ $jobOpenUrl }}" class="job-card" style="margin-top:8px;">
                                        <div class="job-desc">
                                            {{ $j->service_type }}
                                            @if (! empty($j->description))
                                                <span style="color:var(--muted);font-weight:400;font-size:.82rem;"> — {{ \Illuminate\Support\Str::limit($j->description, 80) }}</span>
                                            @endif
                                        </div>
                                        <div class="job-meta-row">
                                            <span class="job-meta">📅 {{ \Illuminate\Support\Carbon::parse(! empty($j->start_time) ? $j->start_time : $j->created_at)->format('d M Y') }}</span>
                                            @if (! empty($j->assigned_name))
                                                <span class="job-meta">👤 {{ $j->assigned_name }}</span>
                                            @endif
                                            @if ((float) ($j->total_amount ?? 0) > 0)
                                                <span class="job-amount">₹{{ number_format((float) $j->total_amount, 0) }}</span>
                                            @endif
                                        </div>
                                    </a>
                                    @if (count($lines) > 0 || $inv)
                                        <button
                                            type="button"
                                            class="job-expand-toggle"
                                            data-expand="jobx{{ $jid }}"
                                            @click="toggleJob({{ $jid }})"
                                            :aria-expanded="openJobs[{{ $jid }}] ? 'true' : 'false'"
                                        >
                                            <span x-text="openJobs[{{ $jid }}] ? 'Invoice & line items ▴' : 'Invoice & line items ▾'"></span>
                                        </button>
                                        <div
                                            class="job-expand-body"
                                            id="jobx{{ $jid }}"
                                            :class="{ 'is-open': openJobs[{{ $jid }}] }"
                                        >
                                            @if ($inv)
                                                <div>
                                                    <strong>Invoice</strong> {{ $inv->invoice_number }}
                                                    · ₹{{ number_format((float) ($inv->final_total ?? 0), 0) }}
                                                    @if (! empty($inv->payment_status))
                                                        · {{ $inv->payment_status }}
                                                    @endif
                                                    @if ((float) ($inv->balance ?? 0) > 0.01)
                                                        · <span style="color:var(--red);">Due ₹{{ number_format((float) $inv->balance, 0) }}</span>
                                                    @endif
                                                </div>
                                            @endif
                                            @if (count($lines) > 0)
                                                <table class="crm-mini-table">
                                                    @foreach ($lines as $ln)
                                                        <tr>
                                                            <td>{{ $ln->item_name }}</td>
                                                            <td style="text-align:right;">×{{ (int) $ln->qty }} · ₹{{ number_format((float) $ln->total, 0) }}</td>
                                                        </tr>
                                                    @endforeach
                                                </table>
                                            @elseif (! $inv)
                                                <span style="color:var(--muted);">No invoice lines linked to this job.</span>
                                            @endif
                                        </div>
                                    @endif
                                    @if (in_array($j->status, ['Completed', 'Delivered'], true) && ! empty($j->ai_final_description))
                                        <div class="job-ai-summary" style="margin-top:10px;">
                                            <div class="job-ai-summary-label">✨ AI summary</div>
                                            {{ e($j->ai_final_description) }}
                                        </div>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>

                <div class="card card--elevated section-gap">
                    <div class="card-head">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M21 15a2 2 0 01-2 2H7l-4 4V5a2 2 0 012-2h14a2 2 0 012 2z"/></svg>
                        <span class="card-title">Communication log</span>
                    </div>
                    @if (count($contactLog) === 0)
                        <p style="font-size:.8rem;color:var(--muted);">No logged touches yet. Call, WhatsApp, or email from this page logs automatically.</p>
                    @else
                        @foreach ($contactLog as $lg)
                            <div class="crm-log-item">
                                <div class="crm-log-meta">
                                    <span class="crm-log-channel {{ $channelClass($lg->channel ?? '') }}">{{ $channelLabel($lg->channel ?? '') }}</span>
                                    <span style="font-size:.68rem;color:var(--muted);font-weight:600;">{{ $lg->emp_name ?? '—' }}</span>
                                    <span style="font-size:.68rem;color:var(--muted);">{{ $lg->created_at ? \Illuminate\Support\Carbon::parse($lg->created_at)->format('d M Y, g:i A') : '' }}</span>
                                </div>
                                @if (trim((string) ($lg->note ?? '')) !== '')
                                    <div class="crm-log-note">{!! nl2br(e($lg->note)) !!}</div>
                                @endif
                            </div>
                        @endforeach
                    @endif
                </div>
            </div>
        </div>
    </div>
@endsection
