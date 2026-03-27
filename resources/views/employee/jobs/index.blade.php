@extends('layouts.shell', [
    'mobileNavActive' => 'jobs',
])

@section('title', 'My jobs — SST Ventures OS')

@php
    use App\Support\EmployeeDashboard;
    use Illuminate\Support\Str;
@endphp

@push('styles')
    <style>
        .employee-jobs-list .flowos-data-table thead th {
            position: sticky;
            top: 0;
            z-index: 5;
            background: var(--surface2);
        }
        .employee-jobs-list .flowos-data-table__scroll table {
            min-width: 920px;
        }
    </style>
@endpush

@section('content')
    <div
        class="space-y-6 pb-28"
        x-data="employeeJobsIndex({ hasCreateModal: @js($hasMultipleCreate) })"
        @keydown.escape.window="closeCreateModal()"
    >
        @include('admin.partials.breadcrumb', [
            'breadcrumbRootUrl' => route('employee.dashboard'),
            'breadcrumbRootLabel' => 'Home',
            'segments' => [
                ['label' => 'My jobs'],
            ],
        ])

        <div class="flex flex-col gap-1 sm:flex-row sm:items-end sm:justify-between">
            <div>
                @include('admin.partials.page_heading', [
                    'title' => 'My jobs',
                    'subtitle' => $stats['total'].' total · '.$stats['pending'].' pending',
                ])
            </div>
        </div>

        {{-- Stats --}}
        <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
            <div class="relative overflow-hidden rounded-2xl border border-[var(--border)] bg-[var(--surface)] p-4 shadow-sm">
                <div class="pointer-events-none absolute inset-x-0 top-0 h-1 bg-gradient-to-r from-[var(--accent)] to-emerald-500/80" aria-hidden="true"></div>
                <div class="text-2xl font-extrabold tracking-tight text-[var(--text)]">{{ $stats['total'] }}</div>
                <div class="mt-1 text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Total</div>
            </div>
            <div class="relative overflow-hidden rounded-2xl border border-[var(--border)] bg-[var(--surface)] p-4 shadow-sm">
                <div class="pointer-events-none absolute inset-x-0 top-0 h-1 bg-gradient-to-r from-amber-500 to-orange-600/90" aria-hidden="true"></div>
                <div class="text-2xl font-extrabold tracking-tight text-amber-400">{{ $stats['pending'] }}</div>
                <div class="mt-1 text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Pending</div>
            </div>
            <div class="relative overflow-hidden rounded-2xl border border-[var(--border)] bg-[var(--surface)] p-4 shadow-sm">
                <div class="pointer-events-none absolute inset-x-0 top-0 h-1 bg-gradient-to-r from-[var(--accent)] to-[var(--accent-secondary)]/80" aria-hidden="true"></div>
                <div class="text-2xl font-extrabold tracking-tight text-sky-400">{{ $stats['in_progress'] }}</div>
                <div class="mt-1 text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">In progress</div>
            </div>
            <div class="relative overflow-hidden rounded-2xl border border-[var(--border)] bg-[var(--surface)] p-4 shadow-sm">
                <div class="pointer-events-none absolute inset-x-0 top-0 h-1 bg-gradient-to-r from-red-500 to-pink-600/80" aria-hidden="true"></div>
                <div class="text-2xl font-extrabold tracking-tight text-red-400">{{ $stats['on_hold'] }}</div>
                <div class="mt-1 text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">On hold</div>
            </div>
            <div class="relative overflow-hidden rounded-2xl border border-[var(--border)] bg-[var(--surface)] p-4 shadow-sm">
                <div class="pointer-events-none absolute inset-x-0 top-0 h-1 bg-gradient-to-r from-emerald-500 to-[var(--accent)]/80" aria-hidden="true"></div>
                <div class="text-2xl font-extrabold tracking-tight text-emerald-400">{{ $stats['completed'] }}</div>
                <div class="mt-1 text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Done</div>
            </div>
            @if ($stats['overdue'] > 0)
                <div class="relative overflow-hidden rounded-2xl border border-red-500/30 bg-[var(--surface)] p-4 shadow-sm">
                    <div class="pointer-events-none absolute inset-x-0 top-0 h-1 bg-gradient-to-r from-red-500 to-pink-600/80" aria-hidden="true"></div>
                    <div class="text-2xl font-extrabold tracking-tight text-red-400">{{ $stats['overdue'] }}</div>
                    <div class="mt-1 flex items-center gap-1 text-[11px] font-semibold uppercase tracking-wide text-amber-500/90">
                        <x-flowos-icon name="alert" class="h-3.5 w-3.5" /> Overdue
                    </div>
                </div>
            @endif
        </div>

        @if (! \Illuminate\Support\Facades\Schema::hasTable('jobs'))
            <div class="rounded-2xl border border-amber-500/30 bg-amber-500/10 px-5 py-4 text-[13px] text-amber-100" role="status">
                The jobs table is not available yet.
            </div>
        @else
            {{-- Filters (search lives in the jobs table toolbar, below) --}}
            <form id="employee-jobs-filter-form" method="get" action="{{ route('employee.jobs.index') }}" class="flex flex-col gap-3">
                <div class="flex flex-wrap items-center gap-2">
                    <select
                        name="status"
                        class="rounded-xl border border-[var(--border)] bg-[var(--surface)] px-3 py-2.5 text-[12px] text-[var(--text)] focus:border-[var(--accent-border)] focus:outline-none"
                        @change="$el.form.submit()"
                    >
                        <option value="">All status</option>
                        @foreach ($allowedStatuses as $s)
                            <option value="{{ $s }}" @selected($status === $s)>{{ $s }}</option>
                        @endforeach
                    </select>
                    <select
                        name="div"
                        class="rounded-xl border border-[var(--border)] bg-[var(--surface)] px-3 py-2.5 text-[12px] text-[var(--text)] focus:border-[var(--accent-border)] focus:outline-none"
                        @change="$el.form.submit()"
                    >
                        <option value="">All divisions</option>
                        <option value="GC" @selected($division === 'GC')>GC — Greenchip</option>
                        <option value="CP" @selected($division === 'CP')>CP — Cards</option>
                        <option value="DC" @selected($division === 'DC')>DC — Copier</option>
                        <option value="AU" @selected($division === 'AU')>AU — Automation</option>
                    </select>
                    <select
                        name="sort"
                        class="rounded-xl border border-[var(--border)] bg-[var(--surface)] px-3 py-2.5 text-[12px] text-[var(--text)] focus:border-[var(--accent-border)] focus:outline-none"
                        @change="$el.form.submit()"
                    >
                        <option value="newest" @selected($sort === 'newest')>Newest first</option>
                        <option value="oldest" @selected($sort === 'oldest')>Oldest first</option>
                        <option value="status" @selected($sort === 'status')>By status</option>
                        <option value="priority" @selected($sort === 'priority')>By priority</option>
                    </select>
                    <input type="hidden" name="page" value="1">
                    @if ($noteType !== '')
                        <input type="hidden" name="note_type" value="{{ $noteType }}">
                    @endif
                    @if ($search !== '' || $status !== '' || $division !== '' || $noteType !== '')
                        <a
                            href="{{ route('employee.jobs.index') }}"
                            class="inline-flex items-center rounded-xl border border-[var(--border)] px-3 py-2 text-[12px] font-semibold text-[var(--muted)] no-underline hover:text-[var(--text)]"
                        >
                            ✕ Clear
                        </a>
                    @endif
                </div>
            </form>

            <div class="employee-jobs-list flowos-data-table">
                <div class="flowos-data-table__toolbar flex flex-col flex-wrap gap-3 md:flex-row md:items-center md:justify-between">
                    <div>
                        <span class="text-[12px] font-semibold text-[var(--muted)]">
                            @if ($noteType !== '')
                                Jobs with {{ $noteTypeLabels[$noteType] ?? $noteType }}: {{ $total }}
                            @elseif ($search !== '' || $status !== '' || $division !== '')
                                Showing {{ $total }} result{{ $total === 1 ? '' : 's' }}
                            @else
                                My {{ $total }} job{{ $total === 1 ? '' : 's' }}
                            @endif
                        </span>
                    </div>
                    <div class="relative w-full max-w-96 md:w-auto">
                        <label for="employee-jobs-q" class="sr-only">Search jobs</label>
                        <div class="pointer-events-none absolute inset-y-0 start-0 flex items-center ps-3 text-[13px] opacity-60" aria-hidden="true">🔍</div>
                        <input
                            id="employee-jobs-q"
                            form="employee-jobs-filter-form"
                            type="search"
                            name="q"
                            value="{{ $search }}"
                            placeholder="Search job, customer, service…"
                            autocomplete="off"
                            class="block w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] py-2 ps-9 pe-3 text-[13px] text-[var(--text)] placeholder:text-[var(--muted)] shadow-sm outline-none focus:border-[var(--accent)] focus:ring-2 focus:ring-[var(--accent)]/20"
                            onchange="this.form.submit()"
                        />
                    </div>
                </div>

                @if ($jobs->isEmpty())
                    <div class="px-5 py-16 text-center">
                        <div class="flex justify-center opacity-35" aria-hidden="true">
                            <x-flowos-icon name="clipboard" class="h-14 w-14 text-[var(--muted)]" />
                        </div>
                        <p class="mt-3 text-[14px] text-[var(--muted)]">
                            @if ($search !== '' || $status !== '' || $division !== '' || $noteType !== '')
                                No jobs match your filters.
                            @else
                                No jobs assigned to you yet.
                            @endif
                        </p>
                        <a
                            href="{{ route('employee.jobs.create') }}"
                            class="mt-5 inline-flex items-center gap-2 rounded-xl bg-[var(--accent)] px-5 py-3 text-[13px] font-semibold text-[var(--on-accent)] no-underline shadow-sm hover:opacity-95"
                        >
                            ＋ Create first job
                        </a>
                    </div>
                @else
                    {{-- Mobile cards --}}
                    <div class="flex flex-col gap-2.5 p-3 md:hidden">
                        @foreach ($jobs as $j)
                            @php
                                $ts = ! empty($j->start_time) ? $j->start_time : $j->created_at;
                            @endphp
                            <div
                                role="link"
                                tabindex="0"
                                class="cursor-pointer rounded-xl border border-[var(--border)] bg-[var(--surface2)] p-4 text-[var(--text)] transition hover:border-[var(--accent-border)] hover:bg-[var(--accent)]/5"
                                @click="jobRowNav($event, '{{ route('employee.jobs.show', $j->id) }}')"
                                @keydown.enter.prevent="window.location.href='{{ route('employee.jobs.show', $j->id) }}'"
                            >
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <span class="font-mono text-[13px] font-bold text-[var(--accent)]">{{ $j->job_number }}</span>
                                    <span class="flex items-center justify-center" title="{{ ! empty($j->admin_approved) ? 'Approved' : 'Pending approval' }}">
                                        @if (! empty($j->admin_approved))
                                            <x-flowos-icon name="check" class="h-4 w-4 text-emerald-400" />
                                        @else
                                            <x-flowos-icon name="clock" class="h-4 w-4 text-amber-400" />
                                        @endif
                                    </span>
                                    <span class="inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-[11px] font-bold ring-1 {{ EmployeeDashboard::statusBadgeClasses($j->status ?? '') }}">
                                        @if (EmployeeDashboard::statusHasPulse($j->status ?? ''))
                                            <span class="h-1.5 w-1.5 animate-pulse rounded-full bg-current" aria-hidden="true"></span>
                                        @endif
                                        {{ $j->status }}
                                    </span>
                                    @if (($j->parts ?? 0) > 0)
                                        <span class="h-2 w-2 rounded-full bg-amber-500" title="Pending parts"></span>
                                    @endif
                                    @if (($j->payment ?? 0) > 0)
                                        <span class="h-2 w-2 rounded-full bg-red-500" title="Payment note"></span>
                                    @endif
                                    @if (($j->followup ?? 0) > 0)
                                        <span class="h-2 w-2 rounded-full bg-violet-500" title="Follow up"></span>
                                    @endif
                                </div>
                                <div class="mt-2 text-[14px] font-semibold">{{ $j->service_type }}</div>
                                <div class="mt-1 text-[12px] text-[var(--muted)]">
                                    @if (! empty($j->customer_id))
                                        <span class="inline-flex items-center gap-1 text-[var(--text)]"><x-flowos-icon name="user" class="h-3.5 w-3.5 text-[var(--muted)]" /></span>
                                        <a href="{{ route('crm.customers.show', $j->customer_id) }}" class="text-[var(--accent)] no-underline hover:underline" @click.stop>{{ $j->customer_name ?? '—' }}</a>
                                    @else
                                        <span class="inline-flex items-center gap-1"><x-flowos-icon name="user" class="h-3.5 w-3.5 text-[var(--muted)]" /> {{ $j->customer_name ?? '—' }}</span>
                                    @endif
                                    @if (! empty($j->area))
                                        · <span class="inline-flex items-center gap-0.5"><x-flowos-icon name="map-pin" class="h-3.5 w-3.5 text-[var(--muted)]" /> {{ $j->area }}</span>
                                    @endif
                                </div>
                                <div class="mt-2 text-[11px] text-[var(--muted)]">
                                    {{ \Illuminate\Support\Carbon::parse($ts)->format('d M Y · h:i A') }}
                                </div>
                            </div>
                        @endforeach
                    </div>

                    {{-- Desktop table --}}
                    <div class="flowos-data-table__scroll hidden md:block">
                        <table class="w-full border-collapse text-left">
                            <thead>
                                <tr>
                                    <th class="w-8" scope="col" title="Admin approval"><span class="sr-only">Approval</span></th>
                                    <th scope="col">Job no</th>
                                    <th scope="col">Customer</th>
                                    <th scope="col">Service</th>
                                    <th scope="col">Div</th>
                                    <th scope="col">Status</th>
                                    <th scope="col">Priority</th>
                                    <th scope="col">Amount</th>
                                    <th scope="col">Date</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($jobs as $j)
                                    @php
                                        $pri = EmployeeDashboard::priorityCell($j->priority ?? 'normal');
                                        $ts = ! empty($j->start_time) ? $j->start_time : $j->created_at;
                                    @endphp
                                    <tr
                                        class="cursor-pointer transition"
                                        @click="jobRowNav($event, '{{ route('employee.jobs.show', $j->id) }}')"
                                    >
                                        <td class="text-center" title="{{ ! empty($j->admin_approved) ? 'Approved' : 'Pending approval' }}">
                                            @if (! empty($j->admin_approved))
                                                <span class="inline-flex justify-center text-emerald-400" aria-hidden="true"><x-flowos-icon name="check" class="h-4 w-4" /></span>
                                            @else
                                                <span class="inline-flex justify-center text-amber-400" aria-hidden="true"><x-flowos-icon name="clock" class="h-4 w-4" /></span>
                                            @endif
                                        </td>
                                        <td class="font-mono text-[13px] font-bold text-[var(--accent)]">
                                            {{ $j->job_number }}
                                        </td>
                                        <td class="max-w-[200px]">
                                            <div class="truncate font-semibold text-[var(--text)]">
                                                @if (! empty($j->customer_id))
                                                    <a href="{{ route('crm.customers.show', $j->customer_id) }}" class="text-inherit no-underline hover:text-[var(--accent)] hover:underline" @click.stop>{{ $j->customer_name ?? '—' }}</a>
                                                @else
                                                    {{ $j->customer_name ?? '—' }}
                                                @endif
                                            </div>
                                            @if (! empty($j->area) || ! empty($j->mobile))
                                                <div class="mt-0.5 truncate text-[11px] text-[var(--muted)]">
                                                    @if (! empty($j->area))
                                                        📍 {{ $j->area }}
                                                    @endif
                                                    @if (! empty($j->area) && ! empty($j->mobile))
                                                        ·
                                                    @endif
                                                    @if (! empty($j->mobile))
                                                        📞 {{ $j->mobile }}
                                                    @endif
                                                </div>
                                            @endif
                                        </td>
                                        <td class="max-w-[220px] text-[13px]">
                                            <div class="truncate">{{ $j->service_type }}</div>
                                            @if (! empty($j->description))
                                                <div class="mt-0.5 truncate text-[11px] text-[var(--muted)]">{{ Str::limit((string) $j->description, 35) }}</div>
                                            @endif
                                        </td>
                                        <td>
                                            <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-[10px] font-bold ring-1 {{ EmployeeDashboard::divisionBadgeClasses($j->short_code ?? '') }}">
                                                {{ $j->short_code ?? '?' }}
                                            </span>
                                        </td>
                                        <td>
                                            <span class="inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-[10px] font-bold ring-1 {{ EmployeeDashboard::statusBadgeClasses($j->status ?? '') }}">
                                                @if (EmployeeDashboard::statusHasPulse($j->status ?? ''))
                                                    <span class="h-1.5 w-1.5 animate-pulse rounded-full bg-current" aria-hidden="true"></span>
                                                @endif
                                                {{ $j->status }}
                                            </span>
                                            @if (($j->parts ?? 0) > 0)
                                                <span class="ml-1 inline-block h-2 w-2 rounded-full bg-amber-500 align-middle" title="Pending parts"></span>
                                            @endif
                                            @if (($j->payment ?? 0) > 0)
                                                <span class="ml-1 inline-block h-2 w-2 rounded-full bg-red-500 align-middle" title="Payment note"></span>
                                            @endif
                                            @if (($j->followup ?? 0) > 0)
                                                <span class="ml-1 inline-block h-2 w-2 rounded-full bg-violet-500 align-middle" title="Follow up"></span>
                                            @endif
                                        </td>
                                        <td class="text-[12px] font-semibold {{ $pri['class'] }}">
                                            {{ $pri['label'] }}
                                        </td>
                                        <td class="text-[13px] font-semibold">
                                            @if ((float) ($j->total_amount ?? 0) > 0)
                                                ₹{{ number_format((float) $j->total_amount, 2) }}
                                            @else
                                                <span class="text-[var(--muted)]">—</span>
                                            @endif
                                        </td>
                                        <td class="whitespace-nowrap text-[11px] text-[var(--muted)]">
                                            {{ \Illuminate\Support\Carbon::parse($ts)->format('d M Y · h:i A') }}
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    @if ($paginator->hasPages())
                        <div class="flowos-data-table__footer flowos-pagination-bar">
                            <div class="flowos-pagination-bar__meta">
                                Page {{ $paginator->currentPage() }} of {{ $paginator->lastPage() }} · {{ $total }} jobs
                            </div>
                            <div class="flowos-pagination-wrap">
                            <div class="flex flex-wrap gap-1.5">
                                @php
                                    $cur = $paginator->currentPage();
                                    $last = $paginator->lastPage();
                                    $from = max(1, $cur - 2);
                                    $to = min($last, $cur + 2);
                                @endphp
                                <a
                                    href="{{ $paginator->previousPageUrl() ?? '#' }}"
                                    class="rounded-lg border border-[var(--border)] px-3 py-1.5 text-[12px] font-semibold text-[var(--muted)] no-underline hover:text-[var(--text)] {{ $paginator->onFirstPage() ? 'pointer-events-none opacity-35' : '' }}"
                                >
                                    ← Prev
                                </a>
                                @for ($p = $from; $p <= $to; $p++)
                                    <a
                                        href="{{ $paginator->url($p) }}"
                                        class="rounded-lg border px-3 py-1.5 text-[12px] font-semibold no-underline {{ $p === $cur ? 'border-[var(--accent-secondary)] bg-[var(--accent-secondary)]/20 text-[var(--text)]' : 'border-[var(--border)] text-[var(--muted)] hover:text-[var(--text)]' }}"
                                    >
                                        {{ $p }}
                                    </a>
                                @endfor
                                <a
                                    href="{{ $paginator->nextPageUrl() ?? '#' }}"
                                    class="rounded-lg border border-[var(--border)] px-3 py-1.5 text-[12px] font-semibold text-[var(--muted)] no-underline hover:text-[var(--text)] {{ ! $paginator->hasMorePages() ? 'pointer-events-none opacity-35' : '' }}"
                                >
                                    Next →
                                </a>
                            </div>
                            </div>
                        </div>
                    @endif
                @endif
            </div>
        @endif

        @if ($hasMultipleCreate)
            <div
                x-show="createModalOpen"
                x-cloak
                class="fixed inset-0 z-[280] flex items-center justify-center bg-black/50 p-4 backdrop-blur-sm"
                @click.self="closeCreateModal()"
            >
                <div class="max-h-[90vh] w-full max-w-md overflow-y-auto rounded-2xl border border-[var(--border)] bg-[var(--surface)] p-8 shadow-xl" @click.stop role="dialog" aria-modal="true" aria-labelledby="jobs-create-modal-title">
                    <h3 id="jobs-create-modal-title" class="text-lg font-bold text-[var(--text)]">Create new document</h3>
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
                        @click="closeCreateModal()"
                    >
                        Cancel
                    </button>
                </div>
            </div>

            <button
                type="button"
                class="fixed bottom-24 right-5 z-[250] flex h-14 w-14 items-center justify-center rounded-full bg-[var(--accent)] text-2xl font-light text-[var(--on-accent)] shadow-lg ring-1 ring-[var(--accent-border)] transition hover:opacity-95 md:bottom-8"
                @click="openCreateModal()"
                aria-label="Create new document"
            >
                +
            </button>
        @endif
    </div>
@endsection
