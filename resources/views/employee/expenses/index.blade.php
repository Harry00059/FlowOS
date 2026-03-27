@extends('layouts.shell', [
    'mobileNavActive' => 'expenses',
])

@section('title', 'My expenses — SST Ventures OS')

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
                ['label' => 'My expenses'],
            ],
        ])

        <div class="flex flex-col gap-1">
            @include('admin.partials.page_heading', [
                'title' => '💰 My expenses',
                'subtitle' => $monthLabel.' · ₹'.number_format($stats['total_amount'], 2).' total',
            ])
        </div>

        @if (! $hasTable)
            <div class="rounded-2xl border border-amber-500/30 bg-amber-500/10 px-5 py-4 text-[13px] text-amber-100" role="status">
                The employee_expenses table is not available yet.
            </div>
        @else
            <div class="grid grid-cols-1 gap-6 lg:grid-cols-[minmax(0,340px)_1fr] lg:items-start">
                {{-- Add expense --}}
                <div class="lg:sticky lg:top-24">
                    <div class="overflow-hidden rounded-2xl border border-[var(--border)] bg-[var(--surface)] shadow-sm">
                        <div class="flex items-center gap-3 border-b border-[var(--border)] bg-[var(--surface2)] px-5 py-4">
                            <span class="text-lg" aria-hidden="true">➕</span>
                            <h2 class="text-[14px] font-bold text-[var(--text)]">Log expense</h2>
                        </div>
                        <div class="p-5">
                            @if (session('error'))
                                <div class="mb-4 rounded-xl border border-red-500/30 bg-red-500/10 px-4 py-3 text-[13px] text-red-200" role="alert">
                                    ⚠️ {{ session('error') }}
                                </div>
                            @endif
                            @if (session('success'))
                                <div class="mb-4 rounded-xl border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-[13px] text-emerald-200" role="status">
                                    ✅ {{ session('success') }}
                                </div>
                            @endif

                            @if ($errors->any())
                                <div class="mb-4 rounded-xl border border-red-500/30 bg-red-500/10 px-4 py-3 text-[13px] text-red-200" role="alert">
                                    {{ $errors->first() }}
                                </div>
                            @endif

                            <form
                                method="post"
                                action="{{ route('employee.expenses.store') }}"
                                class="space-y-4"
                                x-data="employeeExpenseForm({ initialType: @js(old('exp_type', 'Travel/Petrol')) })"
                            >
                                @csrf
                                <input type="hidden" name="exp_type" x-model="expType">

                                <div class="grid grid-cols-2 gap-2">
                                    @foreach ($expenseTypeMeta as $type => $meta)
                                        <button
                                            type="button"
                                            class="flex flex-col items-center rounded-xl border px-2 py-3 text-center text-[11px] font-semibold transition focus:outline-none focus-visible:ring-2 focus-visible:ring-[var(--accent)]"
                                            :class="expType === @js($type)
                                                ? 'border-[var(--accent-border)] bg-[var(--accent)]/10 text-[var(--text)]'
                                                : 'border-[var(--border)] bg-[var(--surface2)] text-[var(--muted)] hover:border-[var(--accent-border)]/60'"
                                            @click="expType = @js($type)"
                                            @keydown.enter.prevent="expType = @js($type)"
                                            @keydown.space.prevent="expType = @js($type)"
                                        >
                                            <span class="mb-1 text-[1.35rem] leading-none" aria-hidden="true">{{ $meta['icon'] }}</span>
                                            <span class="leading-tight">{{ $type }}</span>
                                        </button>
                                    @endforeach
                                </div>

                                <div>
                                    <label for="exp_amount" class="mb-1 block text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Amount (₹) *</label>
                                    <input
                                        id="exp_amount"
                                        type="number"
                                        name="amount"
                                        value="{{ old('amount') }}"
                                        min="0.01"
                                        step="0.01"
                                        required
                                        class="w-full rounded-xl border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)] focus:border-[var(--accent-border)] focus:outline-none focus:ring-1 focus:ring-[var(--accent-border)]/40"
                                        placeholder="0.00"
                                        autocomplete="off"
                                    />
                                </div>

                                <div>
                                    <label for="exp_date" class="mb-1 block text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Date</label>
                                    <input
                                        id="exp_date"
                                        type="date"
                                        name="exp_date"
                                        value="{{ old('exp_date', now()->format('Y-m-d')) }}"
                                        class="w-full rounded-xl border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)] focus:border-[var(--accent-border)] focus:outline-none focus:ring-1 focus:ring-[var(--accent-border)]/40"
                                    />
                                </div>

                                <div>
                                    <label for="exp_job" class="mb-1 block text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Linked job (optional)</label>
                                    <select
                                        id="exp_job"
                                        name="job_id"
                                        class="w-full rounded-xl border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)] focus:border-[var(--accent-border)] focus:outline-none"
                                    >
                                        <option value="">— No specific job —</option>
                                        @foreach ($myJobs as $j)
                                            <option value="{{ $j->id }}" @selected((string) old('job_id') === (string) $j->id)>
                                                {{ $j->job_number }} · {{ \Illuminate\Support\Str::limit((string) ($j->service_type ?? ''), 30) }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>

                                <div>
                                    <label for="exp_notes" class="mb-1 block text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Notes</label>
                                    <input
                                        id="exp_notes"
                                        type="text"
                                        name="notes"
                                        value="{{ old('notes') }}"
                                        class="w-full rounded-xl border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)] focus:border-[var(--accent-border)] focus:outline-none focus:ring-1 focus:ring-[var(--accent-border)]/40"
                                        placeholder="e.g. Petrol for site visit…"
                                        maxlength="500"
                                    />
                                </div>

                                <button
                                    type="submit"
                                    class="w-full rounded-xl bg-gradient-to-br from-[var(--accent-secondary)] to-[var(--accent)] py-3 text-[14px] font-bold text-[var(--on-accent)] shadow-sm transition hover:opacity-95"
                                >
                                    💾 Log expense
                                </button>
                            </form>
                        </div>
                    </div>
                </div>

                {{-- History --}}
                <div class="min-w-0 space-y-4">
                    <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
                        <div class="relative overflow-hidden rounded-2xl border border-[var(--border)] bg-[var(--surface)] p-4 shadow-sm">
                            <div class="pointer-events-none absolute inset-x-0 top-0 h-1 bg-gradient-to-r from-[var(--accent-secondary)] to-[var(--accent)]" aria-hidden="true"></div>
                            <div class="text-[1.25rem] font-extrabold tracking-tight text-[var(--text)]">₹{{ number_format($stats['total_amount'], 2) }}</div>
                            <div class="mt-1 text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">This month</div>
                        </div>
                        <div class="relative overflow-hidden rounded-2xl border border-[var(--border)] bg-[var(--surface)] p-4 shadow-sm">
                            <div class="pointer-events-none absolute inset-x-0 top-0 h-1 bg-gradient-to-r from-amber-500 to-orange-600/90" aria-hidden="true"></div>
                            <div class="text-[1.25rem] font-extrabold tracking-tight text-amber-400">₹{{ number_format($stats['travel_amount'], 2) }}</div>
                            <div class="mt-1 text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">🚗 Travel</div>
                        </div>
                        <div class="relative overflow-hidden rounded-2xl border border-[var(--border)] bg-[var(--surface)] p-4 shadow-sm">
                            <div class="pointer-events-none absolute inset-x-0 top-0 h-1 bg-gradient-to-r from-emerald-500 to-[var(--accent)]/80" aria-hidden="true"></div>
                            <div class="text-[1.25rem] font-extrabold tracking-tight text-emerald-400">{{ $stats['total_entries'] }}</div>
                            <div class="mt-1 text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Entries</div>
                        </div>
                        <div class="relative overflow-hidden rounded-2xl border border-[var(--border)] bg-[var(--surface)] p-4 shadow-sm">
                            <div class="pointer-events-none absolute inset-x-0 top-0 h-1 bg-gradient-to-r from-[var(--accent)] to-emerald-600/80" aria-hidden="true"></div>
                            <div class="text-[1.25rem] font-extrabold tracking-tight text-sky-400">{{ $stats['purchase_count'] }}</div>
                            <div class="mt-1 text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">🔧 Purchases</div>
                        </div>
                    </div>

                    <form method="get" action="{{ route('employee.expenses.index') }}" class="flex flex-wrap items-center gap-2">
                        <input
                            type="month"
                            name="month"
                            value="{{ $filterMonth }}"
                            class="rounded-xl border border-[var(--border)] bg-[var(--surface)] px-3 py-2 text-[12px] text-[var(--text)] focus:border-[var(--accent-border)] focus:outline-none"
                            @change="$el.form.submit()"
                        />
                        <a
                            href="{{ route('employee.expenses.index', ['month' => $filterMonth]) }}"
                            class="rounded-full border px-3 py-1.5 text-[12px] font-semibold no-underline transition {{ $filterType === '' ? 'border-[var(--accent-border)] bg-[var(--accent)]/10 text-[var(--accent)]' : 'border-[var(--border)] text-[var(--muted)] hover:text-[var(--text)]' }}"
                        >All</a>
                        @foreach ($expenseTypeMeta as $type => $meta)
                            @php $short = explode('/', $type)[0]; @endphp
                            <a
                                href="{{ route('employee.expenses.index', ['month' => $filterMonth, 'type' => $type]) }}"
                                class="rounded-full border px-3 py-1.5 text-[12px] font-semibold no-underline transition {{ $filterType === $type ? 'border-[var(--accent-border)] bg-[var(--accent)]/10 text-[var(--accent)]' : 'border-[var(--border)] text-[var(--muted)] hover:text-[var(--text)]' }}"
                            >{{ $meta['icon'] }} {{ $short }}</a>
                        @endforeach
                    </form>

                    @if ($expenses->isEmpty())
                        <div class="rounded-2xl border border-[var(--border)] bg-[var(--surface)] py-16 text-center text-[14px] text-[var(--muted)]">
                            <div class="text-4xl opacity-30" aria-hidden="true">💰</div>
                            <p class="mt-3">
                                No expenses logged
                                @if ($filterType !== '')
                                    for {{ $filterType }}
                                @endif
                                this month.
                            </p>
                        </div>
                    @else
                        <div class="flex flex-col gap-2">
                            @foreach ($expenses as $e)
                                @php
                                    $tc = $expenseTypeMeta[$e->expense_type ?? ''] ?? $expenseTypeMeta['Other'];
                                @endphp
                                <div class="flex items-center gap-3 rounded-2xl border border-[var(--border)] bg-[var(--surface)] px-4 py-3 transition hover:border-[var(--accent-border)]/40">
                                    <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl ring-1 {{ $tc['badgeClass'] }} text-[1.15rem]" aria-hidden="true">
                                        {{ $tc['icon'] }}
                                    </div>
                                    <div class="min-w-0 flex-1">
                                        <div class="text-[13px] font-bold text-[var(--text)]">{{ $e->expense_type }}</div>
                                        <div class="mt-0.5 text-[12px] text-[var(--muted)]">
                                            {{ \Illuminate\Support\Carbon::parse($e->created_at)->format('d M Y') }}
                                            @if (! empty($e->notes))
                                                · {{ $e->notes }}
                                            @endif
                                        </div>
                                        @if (! empty($e->job_number))
                                            <div class="mt-0.5 font-mono text-[11px] text-[var(--accent)]">📋 {{ $e->job_number }}</div>
                                        @endif
                                    </div>
                                    <div class="shrink-0 text-[1.05rem] font-extrabold {{ $tc['amountClass'] }}">
                                        ₹{{ number_format((float) $e->amount, 2) }}
                                    </div>
                                </div>
                            @endforeach
                        </div>

                        @if ($paginator->hasPages())
                            <div class="flex flex-col gap-3 pt-2 sm:flex-row sm:items-center sm:justify-between">
                                <div class="text-[12px] text-[var(--muted)]">
                                    Page {{ $paginator->currentPage() }} of {{ $paginator->lastPage() }} · {{ $paginator->total() }} entries
                                </div>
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
                                    >← Prev</a>
                                    @for ($p = $from; $p <= $to; $p++)
                                        <a
                                            href="{{ $paginator->url($p) }}"
                                            class="rounded-lg border px-3 py-1.5 text-[12px] font-semibold no-underline {{ $p === $cur ? 'border-[var(--accent)] bg-[var(--accent)]/15 text-[var(--accent)]' : 'border-[var(--border)] text-[var(--muted)] hover:text-[var(--text)]' }}"
                                        >{{ $p }}</a>
                                    @endfor
                                    <a
                                        href="{{ $paginator->nextPageUrl() ?? '#' }}"
                                        class="rounded-lg border border-[var(--border)] px-3 py-1.5 text-[12px] font-semibold text-[var(--muted)] no-underline hover:text-[var(--text)] {{ ! $paginator->hasMorePages() ? 'pointer-events-none opacity-35' : '' }}"
                                    >Next →</a>
                                </div>
                            </div>
                        @endif
                    @endif
                </div>
            </div>
        @endif

        @if ($hasMultipleCreate)
            <div
                x-show="createModalOpen"
                x-cloak
                class="fixed inset-0 z-[280] flex items-center justify-center bg-black/50 p-4 backdrop-blur-sm"
                @click.self="closeCreateModal()"
            >
                <div class="max-h-[90vh] w-full max-w-md overflow-y-auto rounded-2xl border border-[var(--border)] bg-[var(--surface)] p-8 shadow-xl" @click.stop role="dialog" aria-modal="true">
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
                    <button type="button" class="mt-6 w-full rounded-xl border border-[var(--border)] py-3 text-[14px] font-semibold text-[var(--muted)] hover:text-[var(--text)]" @click="closeCreateModal()">Cancel</button>
                </div>
            </div>
            <button
                type="button"
                class="fixed bottom-24 right-5 z-[250] flex h-14 w-14 items-center justify-center rounded-full bg-[var(--accent)] text-2xl font-light text-[var(--on-accent)] shadow-lg ring-1 ring-[var(--accent-border)] transition hover:opacity-95 md:bottom-8"
                @click="openCreateModal()"
                aria-label="Create new document"
            >+</button>
        @endif
    </div>
@endsection
