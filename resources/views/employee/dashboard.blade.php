@extends('layouts.shell', [
    'mobileNavActive' => 'dashboard',
])

@section('title', 'Dashboard — SST Ventures OS')

@php
    use App\Support\EmployeeDashboard;
    use App\Support\WhatsAppNumber;

    $totalMyJobs = $agg['total'];
    $doneDelta = $agg['done_today'] - $doneYesterday;
    $aiConfig = [
        'urls' => [
            'tips' => ($totalActive > 0 || $agg['urgent_count'] > 0) ? route('employee.ai.quick-tips') : '',
            'summary' => $nextJob ? route('employee.ai.job-summary') : '',
            'suggestions' => $jobsByArea->isNotEmpty() ? route('employee.ai.suggestions') : '',
        ],
        'payloads' => [
            'tips' => [
                'jobs_today' => $totalActive,
                'urgent_count' => $agg['urgent_count'],
                'done_today' => $agg['done_today'],
                'next_job_number' => (string) ($nextJob->job_number ?? ''),
                'next_job_customer' => (string) ($nextJob->customer_name ?? ''),
                'next_job_service' => (string) ($nextJob->service_type ?? ''),
            ],
            'summary' => $nextJob
                ? [
                    'job_number' => $nextJob->job_number,
                    'customer_name' => (string) ($nextJob->customer_name ?? ''),
                    'service_type' => (string) ($nextJob->service_type ?? ''),
                    'area' => (string) ($nextJob->area ?? ''),
                    'status' => (string) ($nextJob->status ?? ''),
                    'priority' => (string) ($nextJob->priority ?? 'normal'),
                ]
                : [],
            'suggestions' => [
                'jobs_by_area' => $jobsByArea
                    ->map(fn ($r) => ['area' => $r->area, 'count' => $r->count, 'job_numbers' => $r->job_numbers])
                    ->values()
                    ->all(),
            ],
        ],
    ];
@endphp

@section('content')
    <div
        class="space-y-6 pb-28"
        x-data="employeeDashboardAi(@js($aiConfig))"
        @keydown.escape.window="createModalOpen = false"
    >
        @if (session('success'))
            <div class="rounded-xl border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-[13px] text-emerald-200" role="status">
                {{ session('success') }}
            </div>
        @endif
        @if (session('error'))
            <div class="rounded-xl border border-red-500/30 bg-red-500/10 px-4 py-3 text-[13px] text-red-200" role="alert">
                {{ session('error') }}
            </div>
        @endif
        @if ($totalMyJobs === 0)
            <section
                class="rounded-2xl border border-[var(--border)] bg-[var(--surface)] px-6 py-8 shadow-sm"
                aria-label="Get started"
            >
                <h2 class="text-lg font-bold text-[var(--text)]">Welcome to your workspace</h2>
                <p class="mt-2 max-w-2xl text-[14px] leading-relaxed text-[var(--muted)]">
                    You do not have any jobs yet. Add a customer, create your first job, and track everything from the
                    dashboard.
                </p>
                <div class="mt-6 flex flex-col gap-3 sm:flex-row sm:flex-wrap">
                    <a
                        href="{{ route('employee.customers.create') }}"
                        class="inline-flex items-center gap-2 rounded-xl border border-[var(--border)] bg-[var(--surface2)] px-4 py-3 text-[13px] font-semibold text-[var(--text)] no-underline transition hover:border-[var(--accent-border)] hover:text-[var(--accent)]"
                    >
                        <span class="flex h-7 w-7 items-center justify-center rounded-lg bg-[var(--accent)]/15 text-[12px] font-bold text-[var(--accent)]">1</span>
                        Add a customer
                    </a>
                    <a
                        href="{{ route('employee.jobs.index') }}"
                        class="inline-flex items-center gap-2 rounded-xl border border-[var(--border)] bg-[var(--surface2)] px-4 py-3 text-[13px] font-semibold text-[var(--text)] no-underline transition hover:border-[var(--accent-border)] hover:text-[var(--accent)]"
                    >
                        <span class="flex h-7 w-7 items-center justify-center rounded-lg bg-[var(--accent)]/15 text-[12px] font-bold text-[var(--accent)]">2</span>
                        View jobs workspace
                    </a>
                </div>
                <a
                    href="{{ route('employee.jobs.index') }}"
                    class="mt-6 inline-flex rounded-xl bg-[var(--accent)] px-5 py-3 text-[14px] font-semibold text-[var(--on-accent)] no-underline shadow-sm transition hover:opacity-95"
                >
                    + Create your first job
                </a>
            </section>
        @endif

        @if ($totalMyJobs > 0)
            <div
                class="flex flex-wrap items-center gap-x-6 gap-y-2 rounded-2xl border border-[var(--border)] bg-[var(--surface2)] px-5 py-4"
                role="region"
                aria-label="Today at a glance"
            >
                <span class="text-[10px] font-bold uppercase tracking-widest text-[var(--muted)]">Today</span>
                <span class="text-[13px] text-[var(--muted)]">New jobs <strong class="text-[var(--text)]">{{ $jobsCreatedToday }}</strong></span>
                <span class="text-[13px] text-[var(--muted)]">Done today <strong class="text-[var(--text)]">{{ $agg['done_today'] }}</strong></span>
                <span class="text-[13px] text-[var(--muted)]">Active pipeline <strong class="text-[var(--text)]">{{ $totalActive }}</strong></span>
                @if ($agg['urgent_count'] > 0)
                    <span class="text-[13px] text-red-400">Urgent <strong>{{ $agg['urgent_count'] }}</strong></span>
                @endif
                <span class="text-[13px] text-[var(--muted)]">My revenue today <strong class="text-[var(--text)]">₹{{ number_format($revToday, 0) }}</strong></span>
                <span class="text-[13px] text-[var(--muted)]">7-day revenue <strong class="text-[var(--text)]">₹{{ number_format($revWeek, 0) }}</strong></span>
            </div>
        @endif

        @if ($totalMyJobs > 0 && $priorityTasks->isNotEmpty())
            <section class="rounded-2xl border border-[var(--border)] bg-[var(--surface)] p-5 shadow-sm" aria-label="Priority tasks">
                <h3 class="text-[11px] font-bold uppercase tracking-wider text-[var(--muted)]">Priority tasks</h3>
                <ul class="flowos-timeline-list flowos-timeline-list--inset mt-3">
                    @foreach ($priorityTasks as $pt)
                        @php $pri = $pt->priority ?? 'normal'; @endphp
                        <li>
                            <a
                                href="{{ route('employee.jobs.show', $pt->id) }}"
                                class="flowos-timeline-entry__link"
                            >
                                <span class="flex shrink-0 pt-0.5" aria-hidden="true">
                                    @if ($pri === 'urgent')
                                        <span class="h-2 w-2 rounded-full bg-red-500" title="Urgent"></span>
                                    @elseif ($pri === 'high')
                                        <span class="h-2 w-2 rounded-full bg-amber-400" title="High"></span>
                                    @else
                                        <x-flowos-icon name="clipboard" class="h-4 w-4 text-[var(--muted)]" />
                                    @endif
                                </span>
                                <span>
                                    {{ $pt->job_number }} · {{ $pt->customer_name ?? 'Customer' }} · {{ $pt->status }}
                                </span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <a
                href="{{ route('employee.jobs.index') }}"
                class="group rounded-2xl border border-[var(--border)] bg-[var(--surface)] p-6 no-underline shadow-sm transition hover:border-[var(--accent-border)]"
            >
                <span class="block text-3xl font-extrabold tracking-tight text-[var(--text)]">{{ $agg['total'] }}</span>
                <span class="mt-1 block text-[13px] font-semibold text-[var(--muted)]">Total jobs</span>
            </a>
            <a
                href="{{ route('employee.jobs.index', ['status' => 'In Progress']) }}"
                class="group rounded-2xl border border-[var(--accent-border)] bg-[var(--accent)]/10 p-6 no-underline shadow-sm transition hover:bg-[var(--accent)]/15"
            >
                <span class="block text-3xl font-extrabold tracking-tight text-[var(--accent)]">{{ $agg['in_progress'] }}</span>
                <span class="mt-1 block text-[13px] font-semibold text-[var(--muted)]">In progress</span>
            </a>
            <a
                href="{{ route('employee.jobs.index') }}"
                class="group rounded-2xl border border-[var(--border)] bg-[var(--surface)] p-6 no-underline shadow-sm transition hover:border-[var(--accent-border)]"
                title="Jobs completed today"
            >
                <span class="block text-3xl font-extrabold tracking-tight text-[var(--text)]">{{ $agg['done_today'] }}</span>
                <span class="mt-1 block text-[13px] font-semibold text-[var(--muted)]">Done today</span>
                @if ($doneYesterday > 0 || $agg['done_today'] > 0)
                    <span class="mt-2 block text-[11px] font-semibold {{ $doneDelta >= 0 ? 'text-emerald-400' : 'text-red-400' }}">
                        {{ $doneDelta >= 0 ? '+' : '' }}{{ $doneDelta }} vs yesterday
                    </span>
                @endif
            </a>
            @if ($agg['on_hold'] > 0)
                <a
                    href="{{ route('employee.jobs.index', ['status' => 'On Hold']) }}"
                    class="group rounded-2xl border border-[var(--border)] bg-[var(--surface)] p-6 no-underline shadow-sm transition hover:border-[var(--accent-border)]"
                >
                    <span class="block text-3xl font-extrabold tracking-tight text-[var(--text)]">{{ $agg['on_hold'] }}</span>
                    <span class="mt-1 block text-[13px] font-semibold text-[var(--muted)]">On hold</span>
                </a>
            @else
                <div class="rounded-2xl border border-dashed border-[var(--border)] bg-[var(--surface)]/60 p-6 opacity-70">
                    <span class="block text-3xl font-extrabold text-[var(--muted)]">—</span>
                    <span class="mt-1 block text-[13px] font-semibold text-[var(--muted)]">On hold</span>
                </div>
            @endif
        </div>

        @if ($agg['urgent_count'] > 0)
            <div class="flex items-center gap-4 rounded-2xl border border-red-500/25 bg-red-500/10 px-5 py-4">
                <svg class="h-5 w-5 shrink-0 text-red-300" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path d="M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/>
                    <line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/>
                </svg>
                <a href="{{ route('employee.jobs.index', ['sort' => 'priority']) }}" class="text-[14px] font-bold text-red-200 no-underline hover:underline">
                    {{ $agg['urgent_count'] }} urgent job{{ $agg['urgent_count'] === 1 ? '' : 's' }} need{{ $agg['urgent_count'] === 1 ? 's' : '' }} attention →
                </a>
            </div>
        @endif

        @if ($notesToResolve > 0)
            <div class="flex flex-wrap gap-2">
                @foreach ($alertLabels as $type => $info)
                    @if (($noteAlerts[$type] ?? 0) > 0)
                        <a
                            href="{{ route('employee.jobs.index', ['note_type' => $type]) }}"
                            class="inline-flex items-center gap-2 rounded-xl border border-amber-500/30 bg-amber-500/10 px-4 py-2.5 text-[13px] font-semibold text-amber-200 no-underline transition hover:bg-amber-500/20"
                        >
                            {!! $info['svg'] !!}
                            {{ $info['label'] }} ({{ $noteAlerts[$type] }})
                        </a>
                    @endif
                @endforeach
            </div>
        @endif

        <section class="overflow-hidden rounded-2xl border border-[var(--border)] bg-[var(--surface)] shadow-sm">
            <div class="border-l-4 border-[var(--accent)] px-6 py-8 sm:p-10">
                <h2 class="text-[11px] font-bold uppercase tracking-widest text-[var(--muted)]">What’s next?</h2>

                @if ($nextJob)
                    @php $callHref = EmployeeDashboard::callHref($nextJob); @endphp
                    <div class="mt-6 flex flex-col gap-4 border-b border-[var(--border)] pb-6 lg:flex-row lg:items-center">
                        <a
                            href="{{ route('employee.jobs.show', $nextJob->id) }}"
                            class="flex flex-1 flex-wrap items-center gap-4 no-underline lg:gap-6"
                        >
                            <span class="rounded-xl bg-[var(--accent)]/15 px-3 py-2 text-[13px] font-bold text-[var(--accent)] ring-1 ring-[var(--accent-border)]/40">
                                {{ $nextJob->job_number }}
                            </span>
                            <div class="min-w-0 flex-1">
                                <strong class="block text-[16px] text-[var(--text)]">{{ $nextJob->customer_name ?? 'N/A' }}</strong>
                                <span class="mt-1 block text-[13px] text-[var(--muted)]">
                                    {{ $nextJob->area ?? '' }} · {{ $nextJob->service_type ?? '' }} ·
                                    <span class="inline-flex rounded-md px-2 py-0.5 text-[11px] font-bold ring-1 {{ EmployeeDashboard::divisionBadgeClasses($nextJob->short_code ?? '') }}">
                                        {{ $nextJob->short_code ?? '' }}
                                    </span>
                                    · {{ $nextJob->status }}
                                </span>
                            </div>
                            <span class="rounded-xl bg-[var(--accent)] px-4 py-2.5 text-[14px] font-semibold text-[var(--on-accent)]">
                                Open →
                            </span>
                        </a>
                        @if ($callHref !== '')
                            <a
                                href="{{ $callHref }}"
                                class="inline-flex shrink-0 items-center justify-center rounded-xl border border-emerald-500/35 bg-emerald-500/10 px-5 py-2.5 text-[14px] font-semibold text-emerald-300 no-underline transition hover:bg-emerald-500/20"
                                aria-label="Call {{ $nextJob->customer_name ?? 'customer' }}"
                            >📞 Call</a>
                        @endif
                    </div>
                @else
                    <div class="mt-6 flex flex-col items-center border-b border-[var(--border)] pb-6 text-center">
                        <p class="text-[16px] font-bold text-[var(--text)]">All caught up!</p>
                        <p class="mt-2 max-w-md text-[14px] text-[var(--muted)]">No pending jobs. Add a new job or review your completed work.</p>
                        <div class="mt-6 flex flex-wrap items-center justify-center gap-3">
                            <a href="{{ route('employee.jobs.index') }}" class="rounded-xl bg-[var(--accent)] px-5 py-3 text-[14px] font-semibold text-[var(--on-accent)] no-underline hover:opacity-95">+ Add Job</a>
                            <a href="{{ route('employee.jobs.index') }}" class="text-[13px] font-medium text-[var(--accent)] no-underline hover:underline">View all jobs →</a>
                        </div>
                    </div>
                @endif

                @if ($totalActive > 0)
                    <div class="mt-6 flex flex-wrap items-center gap-5 border-t border-[var(--border)] pt-6">
                        <div
                            class="relative h-16 w-16 shrink-0"
                            role="progressbar"
                            aria-valuenow="{{ $agg['done_today'] }}"
                            aria-valuemin="0"
                            aria-valuemax="{{ $totalActive }}"
                            title="{{ $agg['done_today'] }} of {{ $totalActive }} jobs completed today"
                        >
                            <svg class="h-full w-full -rotate-90" viewBox="0 0 36 36" aria-hidden="true">
                                <path class="text-[var(--surface2)]" fill="none" stroke="currentColor" stroke-width="3" d="M18 2.0845a15.9155 15.9155 0 010 31.831 15.9155 15.9155 0 010-31.831"/>
                                <path fill="none" stroke="var(--accent)" stroke-width="3" stroke-linecap="round" stroke-dasharray="{{ $progressPct }}, 100" d="M18 2.0845a15.9155 15.9155 0 010 31.831 15.9155 15.9155 0 010-31.831"/>
                            </svg>
                            <span class="absolute inset-0 flex flex-col items-center justify-center text-[15px] font-extrabold text-[var(--accent)]">
                                {{ $agg['done_today'] }}<small class="text-[11px] font-semibold text-[var(--muted)]">/{{ $totalActive }}</small>
                            </span>
                        </div>
                        <span class="text-[14px] text-[var(--muted)]">done today</span>
                    </div>
                @endif

                @if ($nextJob)
                    <div class="mt-6 border-t border-[var(--border)] pt-6">
                        <span class="text-[10px] font-bold uppercase tracking-wider text-[var(--muted)]">AI summary</span>
                        <p class="mt-2 text-[14px] leading-relaxed text-[var(--text)]" x-text="summaryText">Loading…</p>
                    </div>
                @endif
            </div>
        </section>

        @if ($hasCp && $canWedding)
            <section
                class="rounded-2xl border border-[var(--border)] bg-[var(--surface)] shadow-sm"
                x-data="{
                    modalOpen: false,
                    message: '',
                    waHref: '',
                    openWishes(celebrant, eventType, wa) {
                        const safeName = celebrant || 'there';
                        const safeType = eventType || 'celebration';
                        this.message =
                            'Warm wishes to ' +
                            safeName +
                            ' on your ' +
                            safeType +
                            '! — ' +
                            @json(config('app.name', 'FlowOS'));
                        if (wa && String(wa).length >= 10) {
                            this.waHref = 'https://wa.me/' + String(wa).replace(/\\D/g, '') + '?text=' + encodeURIComponent(this.message);
                        } else {
                            this.waHref = '';
                        }
                        this.modalOpen = true;
                    },
                }"
                @keydown.escape.window="modalOpen = false"
            >
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-[var(--border)] bg-[var(--surface2)] px-5 py-4">
                    <h3 class="flex items-center gap-2 text-[15px] font-bold text-[var(--text)]">
                        <span aria-hidden="true">💌</span>
                        Upcoming events — send wishes
                    </h3>
                    <span class="text-[12px] text-[var(--muted)]">CP division</span>
                </div>
                <div class="p-5">
                    @if ($cpUpcomingEvents->isEmpty())
                        <p class="text-[14px] text-[var(--muted)]">
                            No upcoming events. Create a quotation with an event date to see it here.
                        </p>
                    @else
                        <ul class="flowos-timeline-list flowos-timeline-list--boxed">
                            @foreach ($cpUpcomingEvents as $ev)
                                @php
                                    $evDate = $ev->event_date ? \Illuminate\Support\Carbon::parse($ev->event_date)->format('d M Y') : '';
                                    $waDigits = WhatsAppNumber::forUrl($ev->mobile ?? '');
                                @endphp
                                <li class="flex flex-col gap-3 px-4 py-4 sm:flex-row sm:items-center sm:justify-between">
                                    <div class="min-w-0">
                                        <div class="font-semibold text-[var(--text)]">{{ $ev->celebrant }}</div>
                                        <div class="mt-1 text-[13px] text-[var(--muted)]">
                                            {{ $ev->event_type }} · {{ $evDate }} · {{ $ev->customer_name }}
                                        </div>
                                    </div>
                                    <button
                                        type="button"
                                        class="shrink-0 rounded-xl bg-violet-500/15 px-4 py-2 text-[13px] font-semibold text-violet-200 ring-1 ring-violet-500/30 transition hover:bg-violet-500/25"
                                        @click="openWishes(@js($ev->celebrant), @js($ev->event_type), @js($waDigits))"
                                    >
                                        Send wishes
                                    </button>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>

                <div
                    x-show="modalOpen"
                    x-cloak
                    class="fixed inset-0 z-[300] flex items-center justify-center bg-black/50 p-4 backdrop-blur-sm"
                    @click.self="modalOpen = false"
                >
                    <div class="max-h-[90vh] w-full max-w-md overflow-y-auto rounded-2xl border border-[var(--border)] bg-[var(--surface)] p-6 shadow-xl" @click.stop>
                        <h4 class="text-lg font-bold text-[var(--text)]">Send wishes</h4>
                        <label class="mt-4 block text-[12px] font-semibold text-[var(--muted)]">Message</label>
                        <textarea
                            x-model="message"
                            rows="4"
                            class="mt-2 w-full resize-y rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3 py-2 text-[14px] text-[var(--text)]"
                        ></textarea>
                        <div class="mt-4 flex flex-wrap gap-2">
                            <a
                                x-show="waHref"
                                x-cloak
                                :href="waHref"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="inline-flex rounded-xl bg-emerald-600 px-4 py-2.5 text-[13px] font-semibold text-white no-underline hover:bg-emerald-500"
                            >Open WhatsApp</a>
                            <button type="button" class="rounded-xl border border-[var(--border)] px-4 py-2.5 text-[13px] font-semibold text-[var(--muted)] hover:text-[var(--text)]" @click="modalOpen = false">Close</button>
                        </div>
                    </div>
                </div>
            </section>
        @endif

        @if ($totalActive > 0 || $agg['urgent_count'] > 0 || $jobsByArea->isNotEmpty())
            <div class="space-y-5">
                @if ($totalActive > 0 || $agg['urgent_count'] > 0)
                    <section class="rounded-2xl border border-[var(--border)] bg-[var(--surface)] p-5 shadow-sm">
                        <h3 class="flex items-center gap-2 text-[11px] font-bold uppercase tracking-wider text-[var(--muted)]">
                            <x-flowos-icon name="sparkles" class="h-4 w-4 text-violet-400/90" /> AI quick tips
                        </h3>
                        <p class="mt-3 text-[14px] leading-relaxed text-[var(--text)]" x-text="tipsText">Loading…</p>
                    </section>
                @endif

                @if ($jobsByArea->isNotEmpty())
                    <section class="rounded-2xl border border-[var(--border)] bg-[var(--surface)] p-5 shadow-sm">
                        <h3 class="flex items-center gap-2 text-[11px] font-bold uppercase tracking-wider text-[var(--muted)]">
                            <x-flowos-icon name="sparkles" class="h-4 w-4 text-sky-400/90" /> AI smart suggestions
                        </h3>
                        <p class="mt-3 text-[14px] leading-relaxed text-[var(--text)]" x-text="suggestionsText">Loading…</p>
                    </section>
                @endif
            </div>
        @endif

        <h3 class="text-[11px] font-bold uppercase tracking-wider text-[var(--muted)]">Quick actions</h3>
        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <a
                href="{{ route('employee.customers.create') }}"
                class="flex items-center justify-center rounded-2xl border border-[var(--border)] bg-[var(--surface)] px-4 py-5 text-center text-[14px] font-semibold text-[var(--text)] no-underline transition hover:border-[var(--accent-border)] hover:bg-[var(--accent)]/10 hover:text-[var(--accent)]"
            >
                Add customer
            </a>
            <a
                href="{{ route('employee.jobs.index') }}"
                class="flex items-center justify-center rounded-2xl border border-[var(--border)] bg-[var(--surface)] px-4 py-5 text-center text-[14px] font-semibold text-[var(--text)] no-underline transition hover:border-[var(--accent-border)] hover:bg-[var(--accent)]/10 hover:text-[var(--accent)]"
            >
                View all jobs
            </a>
            <a
                href="{{ route('employee.jobs.create') }}"
                class="flex items-center justify-center rounded-2xl border border-[var(--border)] bg-[var(--surface)] px-4 py-5 text-center text-[14px] font-semibold text-[var(--text)] no-underline transition hover:border-[var(--accent-border)] hover:bg-[var(--accent)]/10 hover:text-[var(--accent)]"
                title="Open the new job entry screen (legacy /jobs/add links redirect here with the same query string)."
            >
                <span class="inline-flex items-center gap-1.5"><x-flowos-icon name="sparkles" class="h-4 w-4 text-violet-400/90" /> New job flow</span>
            </a>
            <span
                class="flex cursor-not-allowed items-center justify-center rounded-2xl border border-dashed border-[var(--border)] bg-[var(--surface2)] px-4 py-5 text-center text-[14px] font-semibold text-[var(--muted)] opacity-70"
                title="Employee expense entry can be added as a route when ready."
            >
                Add expense
            </span>
        </div>

        <div class="grid gap-6 lg:grid-cols-2">
            <section class="overflow-hidden rounded-2xl border border-[var(--border)] bg-[var(--surface)] shadow-sm">
                <div class="flex flex-wrap items-start justify-between gap-3 border-b border-[var(--border)] bg-[var(--surface2)] px-5 py-4">
                    <div>
                        <h3 class="text-[15px] font-bold text-[var(--text)]">{{ $dateRange === 'week' ? "This week’s jobs" : "Today’s jobs" }}</h3>
                        <p class="mt-0.5 text-[12px] text-[var(--muted)]">{{ $dateRange === 'week' ? 'Last 7 days' : 'Created today' }}</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-3">
                        <div class="flex rounded-lg border border-[var(--border)] bg-[var(--surface)] p-1" role="tablist">
                            <a
                                href="{{ request()->fullUrlWithQuery(['range' => 'today']) }}"
                                class="rounded-md px-3 py-1.5 text-[12px] font-semibold no-underline {{ $dateRange === 'today' ? 'bg-[var(--accent)]/15 text-[var(--accent)]' : 'text-[var(--muted)] hover:text-[var(--text)]' }}"
                                role="tab"
                            >Today</a>
                            <a
                                href="{{ request()->fullUrlWithQuery(['range' => 'week']) }}"
                                class="rounded-md px-3 py-1.5 text-[12px] font-semibold no-underline {{ $dateRange === 'week' ? 'bg-[var(--accent)]/15 text-[var(--accent)]' : 'text-[var(--muted)] hover:text-[var(--text)]' }}"
                                role="tab"
                            >Week</a>
                        </div>
                        <a href="{{ route('employee.jobs.index') }}" class="text-[12px] font-semibold text-[var(--accent)] no-underline hover:underline">View all →</a>
                    </div>
                </div>
                <div>
                    @forelse ($todayJobs as $job)
                        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-[var(--border)] px-5 py-4 last:border-0 hover:bg-[var(--surface2)]/80">
                            <a href="{{ route('employee.jobs.show', $job->id) }}" class="text-[14px] font-medium text-[var(--accent)] no-underline hover:underline">
                                {{ $job->job_number }}
                            </a>
                            <span class="min-w-0 flex-1 truncate text-[13px] text-[var(--muted)]">
                                @if (! empty($job->customer_id))
                                    <a href="{{ route('crm.customers.show', $job->customer_id) }}" class="text-[var(--accent)] no-underline hover:underline">{{ $job->customer_name ?? 'N/A' }}</a>
                                @else
                                    {{ $job->customer_name ?? 'N/A' }}
                                @endif
                            </span>
                            <span class="inline-flex shrink-0 rounded-md px-2.5 py-1 text-[11px] font-bold ring-1 {{ EmployeeDashboard::statusBadgeClasses($job->status ?? '') }}">{{ $job->status }}</span>
                        </div>
                    @empty
                        <div class="px-5 py-12 text-center">
                            <p class="text-[16px] font-bold text-[var(--text)]">No jobs {{ $dateRange === 'week' ? 'this week' : 'today' }}</p>
                            <p class="mt-2 text-[14px] text-[var(--muted)]">Get started by adding a new job or view all your assignments.</p>
                            <div class="mt-6 flex flex-wrap justify-center gap-3">
                                <a href="{{ route('employee.jobs.index') }}" class="rounded-xl bg-[var(--accent)] px-5 py-3 text-[14px] font-semibold text-[var(--on-accent)] no-underline hover:opacity-95">+ Add job</a>
                                <a href="{{ route('employee.jobs.index') }}" class="text-[13px] font-medium text-[var(--accent)] no-underline hover:underline">View all jobs →</a>
                            </div>
                        </div>
                    @endforelse
                </div>
            </section>

            <section class="overflow-hidden rounded-2xl border border-[var(--border)] bg-[var(--surface)] shadow-sm">
                <div class="flex items-center justify-between border-b border-[var(--border)] bg-[var(--surface2)] px-5 py-4">
                    <div>
                        <h3 class="text-[15px] font-bold text-[var(--text)]">Recent jobs</h3>
                        <p class="mt-0.5 text-[12px] text-[var(--muted)]">Assigned to me</p>
                    </div>
                    <a href="{{ route('employee.jobs.index') }}" class="text-[12px] font-semibold text-[var(--accent)] no-underline hover:underline">View all →</a>
                </div>
                <div>
                    @php $recentSlice = $myJobs->take(5); @endphp
                    @forelse ($recentSlice as $job)
                        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-[var(--border)] px-5 py-4 last:border-0 hover:bg-[var(--surface2)]/80">
                            <a href="{{ route('employee.jobs.show', $job->id) }}" class="text-[14px] font-medium text-[var(--accent)] no-underline hover:underline">
                                {{ $job->job_number }}
                            </a>
                            <span class="min-w-0 flex-1 truncate text-[13px] text-[var(--muted)]">
                                @if (! empty($job->customer_id))
                                    <a href="{{ route('crm.customers.show', $job->customer_id) }}" class="text-[var(--accent)] no-underline hover:underline">{{ $job->customer_name ?? 'N/A' }}</a>
                                @else
                                    {{ $job->customer_name ?? 'N/A' }}
                                @endif
                            </span>
                            <span class="inline-flex shrink-0 rounded-md px-2.5 py-1 text-[11px] font-bold ring-1 {{ EmployeeDashboard::statusBadgeClasses($job->status ?? '') }}">{{ $job->status }}</span>
                        </div>
                    @empty
                        <div class="px-5 py-12 text-center">
                            <p class="text-[16px] font-bold text-[var(--text)]">No jobs assigned yet</p>
                            <p class="mt-2 text-[14px] text-[var(--muted)]">Add your first job to get started and track your work.</p>
                            <div class="mt-6 flex flex-wrap justify-center gap-3">
                                <a href="{{ route('employee.jobs.index') }}" class="rounded-xl bg-[var(--accent)] px-5 py-3 text-[14px] font-semibold text-[var(--on-accent)] no-underline hover:opacity-95">+ Add job</a>
                                <a href="{{ route('employee.customers.create') }}" class="text-[13px] font-medium text-[var(--accent)] no-underline hover:underline">Add customer first →</a>
                            </div>
                        </div>
                    @endforelse
                </div>
            </section>
        </div>

        @if ($hasMultipleCreate)
            <div
                x-show="createModalOpen"
                x-cloak
                class="fixed inset-0 z-[280] flex items-center justify-center bg-black/50 p-4 backdrop-blur-sm"
                @click.self="createModalOpen = false"
            >
                <div class="max-h-[90vh] w-full max-w-md overflow-y-auto rounded-2xl border border-[var(--border)] bg-[var(--surface)] p-8 shadow-xl" @click.stop>
                    <h3 class="text-lg font-bold text-[var(--text)]">Create new document</h3>
                    <p class="mt-2 text-[14px] text-[var(--muted)]">Choose what you want to create:</p>
                    <div class="mt-6 space-y-3">
                        @if ($canQuickBill)
                            <a href="{{ route('invoices.quick-bill') }}" class="block rounded-xl border border-[var(--accent-border)] bg-[var(--accent)]/10 px-4 py-4 text-[15px] font-semibold text-[var(--accent)] no-underline ring-1 ring-[var(--accent-border)]/35 hover:bg-[var(--accent)]/15">Quick bill</a>
                        @endif
                        @if ($canCctv)
                            <a href="{{ route('cctv-quotations.create') }}" class="block rounded-xl border border-violet-500/35 bg-violet-500/10 px-4 py-4 text-[15px] font-semibold text-violet-200 no-underline hover:bg-violet-500/15">CCTV quotation</a>
                        @endif
                        @if ($canWedding)
                            <a href="#" class="block rounded-xl border border-amber-500/30 bg-amber-500/10 px-4 py-4 text-[15px] font-semibold text-amber-200 no-underline hover:bg-amber-500/15">Wedding card quotation</a>
                        @endif
                        @if ($canOtherPrinting)
                            <a href="#" class="block rounded-xl border border-amber-500/30 bg-amber-500/10 px-4 py-4 text-[15px] font-semibold text-amber-200 no-underline hover:bg-amber-500/15">Other printing quotation</a>
                        @endif
                        @if ($canNormalInvoice)
                            <a href="#" class="block rounded-xl border border-[var(--accent-border)] bg-[var(--accent)]/10 px-4 py-4 text-[15px] font-semibold text-[var(--accent)] no-underline hover:bg-[var(--accent)]/15">Normal invoice</a>
                        @endif
                    </div>
                    <button
                        type="button"
                        class="mt-6 w-full rounded-xl border border-[var(--border)] py-3 text-[14px] font-semibold text-[var(--muted)] hover:text-[var(--text)]"
                        @click="createModalOpen = false"
                    >
                        Cancel
                    </button>
                </div>
            </div>

            <button
                type="button"
                class="fixed bottom-24 right-5 z-[250] flex h-14 w-14 items-center justify-center rounded-full bg-[var(--accent)] text-2xl font-light text-[var(--on-accent)] shadow-lg ring-1 ring-[var(--accent-border)] transition hover:opacity-95 md:bottom-8"
                @click="createModalOpen = true"
                aria-label="Create new document"
            >
                +
            </button>
        @endif
    </div>
@endsection
