@extends('layouts.shell', [
    'mobileNavActive' => 'jobs',
])

@section('title', 'New job — SST Ventures OS')

@php
    $hasTable = $hasJobsTable ?? false;
    $pre = $preCustomer ?? null;
    $sticky = $stickyCustomer ?? null;
    $clone = $cloneJob ?? null;

    $oldCust = old('customer_id');
    $prefCustomerId = $oldCust !== null ? (int) $oldCust : ($prefillCustomerId ?? null);
    $lockedCustomer = $pre !== null && (int) ($pre->id ?? 0) === (int) ($prefillCustomerId ?? 0);

    $selDiv = (int) old('division_id', 0);
    if ($selDiv === 0 && $clone) {
        $selDiv = (int) ($clone->division_id ?? 0);
    }
    if ($selDiv === 0 && $pre && isset($pre->division_id)) {
        $selDiv = (int) $pre->division_id;
    }

    $pfPriority = (string) old('priority', $clone ? (string) ($clone->priority ?? 'normal') : 'normal');
    if (! in_array($pfPriority, ['normal', 'high', 'urgent'], true)) {
        $pfPriority = 'normal';
    }

    $pfService = (string) old('service_type', $clone ? (string) ($clone->service_type ?? '') : '');
    $pfDesc = (string) old('description', $clone ? (string) ($clone->description ?? '') : '');
    $pfPurchase = (string) old('purchase_cost', $clone ? (string) ($clone->purchase_cost ?? '') : '');
    $pfTotal = (string) old('total_amount', $clone ? (string) ($clone->total_amount ?? '') : '');
    $pfPayment = (string) old('payment_mode', $clone ? (string) ($clone->payment_mode ?? 'pending') : 'pending');
    $pfAdvance = old('advance_paid');
    $pfAdvanceStr = $pfAdvance !== null ? (string) $pfAdvance : '';

    $assignVal = (int) old('assigned_to', auth()->id());

    $fallbackCustId = 0;
    if ($pre) {
        $fallbackCustId = (int) $pre->id;
    } elseif ($sticky) {
        $fallbackCustId = (int) $sticky->id;
    }
    $pickedId = (int) old('customer_id', $fallbackCustId);
    $pickedName = $lockedCustomer && $pre ? (string) ($pre->name ?? '') : ($sticky ? (string) ($sticky->name ?? '') : '');
    $pickedSub = '';
    if ($lockedCustomer && $pre) {
        $pickedSub = trim((string) ($pre->mobile ?? '').(isset($pre->area) && $pre->area !== '' ? ' · '.(string) $pre->area : ''));
    } elseif ($sticky) {
        $pickedSub = trim((string) ($sticky->mobile ?? '').(isset($sticky->area) && $sticky->area !== '' ? ' · '.(string) $sticky->area : ''));
    }
    $customerPickedInit = $lockedCustomer || ($sticky !== null);
@endphp

@section('content')
    @if ($showFlowModal && ($flowModalJobId ?? 0) > 0)
        <div
            class="fixed inset-0 z-[100] flex items-center justify-center bg-black/60 p-5 backdrop-blur-sm"
            role="dialog"
            aria-modal="true"
            aria-labelledby="flow-modal-title"
        >
            <div class="w-full max-w-md rounded-2xl border border-[var(--border)] bg-[var(--surface)] p-7 shadow-2xl">
                @if (($flowType ?? '') === 'gc_cctv')
                    <h3 id="flow-modal-title" class="text-[16px] font-bold tracking-tight text-[var(--text)]">Job created — what next?</h3>
                    <p class="mt-2 text-[13px] leading-relaxed text-[var(--muted)]">Create a CCTV quotation or go straight to invoice.</p>
                    <div class="mt-5 flex flex-col gap-2.5">
                        <a
                            href="{{ route('cctv-quotations.create', ['job_id' => $flowModalJobId]) }}"
                            class="flex items-center gap-3 rounded-xl border border-[var(--border)] bg-[var(--surface2)] px-4 py-3.5 text-[14px] font-semibold text-[var(--text)] no-underline transition hover:border-[var(--accent-border)] hover:bg-[var(--accent)]/10 hover:text-[var(--accent)]"
                        >
                            <span class="text-xl" aria-hidden="true">📋</span> CCTV quotation
                        </a>
                        <a
                            href="{{ route('invoices.create', ['job_id' => $flowModalJobId]) }}"
                            class="flex items-center gap-3 rounded-xl border border-[var(--border)] bg-[var(--surface2)] px-4 py-3.5 text-[14px] font-semibold text-[var(--text)] no-underline transition hover:border-[var(--accent-border)] hover:bg-[var(--accent)]/10 hover:text-[var(--accent)]"
                        >
                            <span class="text-xl" aria-hidden="true">🧾</span> Invoice (sales / service)
                        </a>
                    </div>
                @elseif (($flowType ?? '') === 'cp')
                    <h3 id="flow-modal-title" class="text-[16px] font-bold tracking-tight text-[var(--text)]">Job created — what next?</h3>
                    <p class="mt-2 text-[13px] leading-relaxed text-[var(--muted)]">Create a wedding card order or another invoice.</p>
                    <div class="mt-5 flex flex-col gap-2.5">
                        <a
                            href="{{ route('invoices.cp.create', ['job_id' => $flowModalJobId]) }}"
                            class="flex items-center gap-3 rounded-xl border border-[var(--border)] bg-[var(--surface2)] px-4 py-3.5 text-[14px] font-semibold text-[var(--text)] no-underline transition hover:border-[var(--accent-border)] hover:bg-[var(--accent)]/10 hover:text-[var(--accent)]"
                        >
                            <span class="text-xl" aria-hidden="true">💒</span> Wedding card (CP)
                        </a>
                        <a
                            href="{{ route('invoices.create', ['job_id' => $flowModalJobId]) }}"
                            class="flex items-center gap-3 rounded-xl border border-[var(--border)] bg-[var(--surface2)] px-4 py-3.5 text-[14px] font-semibold text-[var(--text)] no-underline transition hover:border-[var(--accent-border)] hover:bg-[var(--accent)]/10 hover:text-[var(--accent)]"
                        >
                            <span class="text-xl" aria-hidden="true">🧾</span> Other orders
                        </a>
                    </div>
                @endif
                <p class="mt-5 text-center">
                    <a href="{{ route('employee.jobs.show', $flowModalJobId) }}" class="text-[12px] font-semibold text-[var(--muted)] no-underline hover:text-[var(--text)]">Skip — view job</a>
                </p>
            </div>
        </div>
    @endif

    <div
        class="space-y-6 pb-32"
        x-data="jobCreatePage({
            initialStep: @js($formOnStepTwo ? 2 : 1),
            initialCustomerId: @js($pickedId),
            initialCustomerName: @js($pickedName),
            initialCustomerSub: @js($pickedSub),
            customerPicked: @js($customerPickedInit),
            initialPriority: @js($pfPriority),
            canUseVoice: @js($canUseVoice ?? false),
            customerSearchUrl: @js($customerSearchUrl ?? ''),
            voiceUrl: @js($voiceTranscribeUrl ?? ''),
            aiUrl: @js($aiJobDescriptionUrl ?? ''),
            scrollAi: @js($scrollAi ?? false),
        })"
    >
        @include('admin.partials.breadcrumb', [
            'breadcrumbRootUrl' => route('employee.dashboard'),
            'breadcrumbRootLabel' => 'Home',
            'segments' => [
                ['label' => 'My jobs', 'url' => route('employee.jobs.index')],
                ['label' => 'New job'],
            ],
        ])

        @include('admin.partials.page_heading', [
            'title' => 'Create new job',
            'subtitle' => 'Customer, service, description — then optional finances before submit.',
        ])

        @if (! $hasTable)
            <div
                class="rounded-2xl border border-amber-500/30 bg-amber-500/10 px-5 py-4 text-[13px] text-amber-100"
                role="status"
            >
                The <code class="rounded bg-black/20 px-1.5 py-0.5 text-[12px]">jobs</code> table is not available yet. You cannot create jobs until the database is ready.
            </div>
        @else
            {{-- Stepper --}}
            <div
                id="jobStepper"
                class="rounded-2xl border border-[var(--border)] bg-[var(--surface)] p-4 shadow-sm sm:p-5"
                aria-label="Form progress"
            >
                <div class="text-[10px] font-bold uppercase tracking-wider text-[var(--muted)]">Progress</div>
                <div class="mt-3 h-1.5 overflow-hidden rounded-full bg-[var(--surface2)]">
                    <svg
                        class="h-1.5 w-full block rounded-full"
                        viewBox="0 0 100 6"
                        preserveAspectRatio="none"
                        aria-hidden="true"
                    >
                        <defs>
                            <linearGradient id="jobStepGrad" x1="0" y1="0" x2="1" y2="0">
                                <stop offset="0%" stop-color="#8b5cf6" />
                                <stop offset="100%" stop-color="#f59e0b" />
                            </linearGradient>
                        </defs>
                        <rect
                            x="0"
                            y="0"
                            height="6"
                            rx="3"
                            fill="url(#jobStepGrad)"
                            x-bind:width="step === 2 ? 100 : 50"
                        />
                    </svg>
                </div>
                <ol class="mt-4 flex list-none flex-col gap-3 sm:flex-row sm:gap-6">
                    <li class="flex min-w-0 flex-1 items-start gap-3" :class="step === 1 ? 'text-[var(--text)]' : 'text-[var(--muted)]'">
                        <span
                            class="flex h-8 w-8 shrink-0 items-center justify-center rounded-[10px] border-2 text-[13px] font-extrabold transition"
                            :class="step === 2 ? 'border-emerald-500/50 bg-gradient-to-br from-emerald-500 to-[var(--accent)] text-white' : 'border-[var(--border)] bg-[var(--surface2)] text-[var(--accent)]'"
                        >1</span>
                        <span class="min-w-0">
                            <span class="block text-[12px] font-bold">Job details</span>
                            <span class="mt-0.5 block text-[10px] font-medium text-[var(--muted)]">Customer, service &amp; description</span>
                        </span>
                    </li>
                    <li class="flex min-w-0 flex-1 items-start gap-3" :class="step === 2 ? 'text-[var(--text)]' : 'text-[var(--muted)]'">
                        <span
                            class="flex h-8 w-8 shrink-0 items-center justify-center rounded-[10px] border-2 text-[13px] font-extrabold transition"
                            :class="step === 2 ? 'border-[var(--accent)] bg-[var(--accent)]/15 text-[var(--accent)]' : 'border-[var(--border)] bg-[var(--surface2)]'"
                        >2</span>
                        <span class="min-w-0">
                            <span class="block text-[12px] font-bold">Review &amp; create</span>
                            <span class="mt-0.5 block text-[10px] font-medium text-[var(--muted)]">Optional finances, then submit</span>
                        </span>
                    </li>
                </ol>
            </div>

            @if ($errors->any())
                <div
                    class="rounded-xl border border-red-500/30 bg-red-500/10 px-4 py-3 text-[13px] text-red-200"
                    role="alert"
                >
                    @foreach ($errors->all() as $err)
                        <div>{{ $err }}</div>
                    @endforeach
                </div>
            @endif

            <form
                method="post"
                action="{{ route('employee.jobs.store') }}"
                id="jobForm"
                class="space-y-6"
                @submit="if (step !== 2) { $event.preventDefault(); }"
            >
                @csrf
                <input type="hidden" name="assigned_to" value="{{ $assignVal }}">

                {{-- Step 1 --}}
                <div x-show="step === 1" x-cloak class="space-y-6">
                    {{-- Customer --}}
                    <section class="overflow-hidden rounded-2xl border border-[var(--border)] bg-[var(--surface)] shadow-sm">
                        <div class="flex items-start gap-3 border-b border-[var(--border)] bg-gradient-to-b from-[var(--surface2)] to-[var(--surface)] px-5 py-4">
                            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-sky-500/15 text-lg" aria-hidden="true">👤</span>
                            <div>
                                <h2 class="text-[14px] font-extrabold tracking-tight text-[var(--text)]">Customer</h2>
                                <p class="mt-0.5 text-[11px] text-[var(--muted)]">Who is this job for?</p>
                            </div>
                        </div>
                        <div class="px-5 py-5">
                            @if ($lockedCustomer && $pre)
                                <input type="hidden" name="customer_id" value="{{ (int) $pre->id }}">
                                <div class="flex items-center gap-3 rounded-xl border border-[var(--accent-border)] bg-[var(--surface2)] px-4 py-3">
                                    <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-gradient-to-br from-violet-500 to-[var(--accent)] text-[12px] font-bold text-white">
                                        {{ strtoupper(mb_substr((string) $pre->name, 0, 2)) }}
                                    </div>
                                    <div class="min-w-0 flex-1">
                                        <div class="truncate text-[13px] font-semibold text-[var(--text)]">{{ $pre->name }}</div>
                                        <div class="truncate text-[11px] text-[var(--muted)]">
                                            {{ $pre->mobile ?? '' }}@if (! empty($pre->area)) · {{ $pre->area }} @endif
                                        </div>
                                    </div>
                                    <a href="{{ route('employee.jobs.create') }}" class="shrink-0 text-[11px] font-semibold text-[var(--accent)] no-underline hover:underline">Change</a>
                                </div>
                            @else
                                <input type="hidden" name="customer_id" :value="customerId">
                                <div class="relative">
                                    <label class="mb-1.5 block text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Search customer <span class="text-red-400">*</span></label>
                                    <template x-if="!customerPicked">
                                        <div>
                                            <input
                                                type="search"
                                                x-model="customerQuery"
                                                @input.debounce.280ms="fetchCustomers()"
                                                autocomplete="off"
                                                placeholder="Type name or mobile…"
                                                class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)] outline-none placeholder:text-[var(--muted)] focus:border-[var(--accent)] focus:ring-2 focus:ring-[var(--accent-bg)]"
                                            >
                                            <div
                                                x-show="customerOpen && customerResults.length"
                                                x-cloak
                                                class="absolute left-0 right-0 z-30 mt-1 max-h-56 overflow-auto rounded-xl border border-[var(--border)] bg-[var(--surface)] py-1 shadow-xl"
                                            >
                                                <template x-for="row in customerResults" :key="row.id">
                                                    <button
                                                        type="button"
                                                        class="w-full border-b border-[var(--border)] px-4 py-2.5 text-left last:border-b-0 hover:bg-[var(--accent)]/10"
                                                        @click="pickCustomer(row)"
                                                    >
                                                        <div class="text-[13px] font-semibold text-[var(--text)]" x-text="row.name"></div>
                                                        <div class="text-[11px] text-[var(--muted)]" x-text="(row.mobile || '') + (row.area ? ' · ' + row.area : '')"></div>
                                                    </button>
                                                </template>
                                            </div>
                                        </div>
                                    </template>
                                    <template x-if="customerPicked">
                                        <div class="flex items-center gap-3 rounded-xl border border-[var(--accent-border)] bg-[var(--surface2)] px-4 py-3">
                                            <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-gradient-to-br from-violet-500 to-[var(--accent)] text-[12px] font-bold text-white" x-text="(customerName || '').substring(0,2).toUpperCase()"></div>
                                            <div class="min-w-0 flex-1">
                                                <div class="truncate text-[13px] font-semibold text-[var(--text)]" x-text="customerName"></div>
                                                <div class="truncate text-[11px] text-[var(--muted)]" x-text="customerSub"></div>
                                            </div>
                                            <button type="button" class="shrink-0 text-[11px] font-semibold text-[var(--accent)]" @click="clearCustomer()">Change</button>
                                        </div>
                                    </template>
                                </div>
                                <p class="mt-2 text-[11px] text-[var(--muted)]">
                                    No match?
                                    <a href="{{ $newCustomerUrl ?? route('employee.customers.create') }}" class="font-semibold text-[var(--accent)] no-underline hover:underline">Add customer first</a>
                                </p>
                            @endif
                        </div>
                    </section>

                    {{-- Job basics --}}
                    <section class="overflow-hidden rounded-2xl border border-[var(--border)] bg-[var(--surface)] shadow-sm">
                        <div class="flex items-start gap-3 border-b border-[var(--border)] bg-gradient-to-b from-[var(--surface2)] to-[var(--surface)] px-5 py-4">
                            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-emerald-500/15 text-lg" aria-hidden="true">🔧</span>
                            <div>
                                <h2 class="text-[14px] font-extrabold tracking-tight text-[var(--text)]">Job basics</h2>
                                <p class="mt-0.5 text-[11px] text-[var(--muted)]">Service type, division &amp; priority</p>
                            </div>
                        </div>
                        <div class="space-y-4 px-5 py-5">
                            <div>
                                <label class="mb-1.5 block text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Service type <span class="text-red-400">*</span></label>
                                <input
                                    type="text"
                                    name="service_type"
                                    id="serviceType"
                                    required
                                    value="{{ $pfService }}"
                                    list="serviceList"
                                    placeholder="e.g. CCTV Installation"
                                    class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)] outline-none focus:border-[var(--accent)] focus:ring-2 focus:ring-[var(--accent-bg)]"
                                >
                                <datalist id="serviceList">
                                    @foreach ($serviceTypes ?? [] as $types)
                                        @foreach ($types as $t)
                                            <option value="{{ $t }}"></option>
                                        @endforeach
                                    @endforeach
                                </datalist>
                            </div>
                            <div>
                                <label class="mb-1.5 block text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Division <span class="text-red-400">*</span></label>
                                <select
                                    name="division_id"
                                    id="divisionSelect"
                                    required
                                    class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)] outline-none focus:border-[var(--accent)] focus:ring-2 focus:ring-[var(--accent-bg)]"
                                >
                                    <option value="">— Select division —</option>
                                    @foreach ($divisions ?? [] as $div)
                                        <option value="{{ (int) $div->id }}" @selected($selDiv === (int) $div->id)>
                                            {{ $div->short_code }} — {{ $div->name }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="mb-1.5 block text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Priority</label>
                                <input type="hidden" name="priority" id="priorityInput" x-model="priority">
                                <div class="flex flex-wrap gap-2">
                                    <button
                                        type="button"
                                        class="min-h-[44px] flex-1 rounded-xl border-2 px-3 text-[13px] font-bold transition sm:min-w-[100px]"
                                        :class="priority === 'normal' ? 'border-[var(--accent)] bg-[var(--accent)]/15 text-[var(--accent)]' : 'border-[var(--border)] bg-[var(--surface2)] text-[var(--muted)]'"
                                        @click="priority = 'normal'"
                                    >Normal</button>
                                    <button
                                        type="button"
                                        class="min-h-[44px] flex-1 rounded-xl border-2 px-3 text-[13px] font-bold transition sm:min-w-[100px]"
                                        :class="priority === 'high' ? 'border-red-500/60 bg-red-500/15 text-red-400' : 'border-[var(--border)] bg-[var(--surface2)] text-[var(--muted)]'"
                                        @click="priority = 'high'"
                                    >High</button>
                                    <button
                                        type="button"
                                        class="min-h-[44px] flex-1 rounded-xl border-2 px-3 text-[13px] font-bold transition sm:min-w-[100px]"
                                        :class="priority === 'urgent' ? 'border-amber-500/60 bg-amber-500/15 text-amber-300' : 'border-[var(--border)] bg-[var(--surface2)] text-[var(--muted)]'"
                                        @click="priority = 'urgent'"
                                    >Urgent</button>
                                </div>
                            </div>
                        </div>
                    </section>

                    {{-- Description --}}
                    <section id="aiFillSection" class="overflow-hidden rounded-2xl border border-[var(--border)] bg-[var(--surface)] shadow-sm">
                        <div class="flex items-start gap-3 border-b border-[var(--border)] bg-gradient-to-b from-[var(--surface2)] to-[var(--surface)] px-5 py-4">
                            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-violet-500/15 text-lg" aria-hidden="true">✍️</span>
                            <div>
                                <h2 class="text-[14px] font-extrabold tracking-tight text-[var(--text)]">Description</h2>
                                <p class="mt-0.5 text-[11px] text-[var(--muted)]">Voice (English / Tamil) or AI fill — becomes the first timeline entry.</p>
                            </div>
                        </div>
                        <div class="px-5 py-5">
                            <div class="relative">
                                <label class="mb-1.5 block text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Description</label>
                                <textarea
                                    name="description"
                                    id="jobDescription"
                                    rows="5"
                                    class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 pr-4 pb-24 text-[13px] leading-relaxed text-[var(--text)] outline-none placeholder:text-[var(--muted)] focus:border-[var(--accent)] focus:ring-2 focus:ring-[var(--accent-bg)] sm:pr-44 sm:pb-3"
                                    placeholder="Describe the job in your own words…"
                                >{{ $pfDesc }}</textarea>
                                <div class="absolute right-2 top-2 flex flex-col gap-2 sm:flex-row sm:items-center">
                                    @if ($canUseVoice ?? false)
                                        <button
                                            type="button"
                                            class="inline-flex min-h-[40px] items-center justify-center gap-1.5 rounded-full px-3 text-[10px] font-bold transition"
                                            :class="voiceRecording ? 'bg-red-500/30 text-white' : 'bg-emerald-500/20 text-emerald-400 hover:bg-emerald-500/30'"
                                            @click="toggleVoice()"
                                        >
                                            <span x-text="voiceRecording ? '⏹' : '🎤'"></span>
                                            <span x-text="voiceRecording ? 'Stop' : 'Voice'"></span>
                                        </button>
                                    @else
                                        <span class="rounded-full bg-emerald-500/10 px-3 py-2 text-[10px] font-bold text-emerald-500/50" title="Unlocks after activity milestones">Voice (locked)</span>
                                    @endif
                                    <button
                                        type="button"
                                        class="inline-flex min-h-[40px] items-center justify-center gap-1 rounded-full bg-gradient-to-r from-violet-500 to-[var(--accent)] px-3 text-[10px] font-bold text-white opacity-100 disabled:opacity-50"
                                        :disabled="aiBusy"
                                        @click="runAiFill()"
                                    >
                                        <span>✨</span> AI fill
                                    </button>
                                </div>
                            </div>
                            <div id="aiStatus" class="mt-2 hidden rounded-lg px-3 py-2 text-[11px]"></div>
                            <div id="voiceStatus" class="mt-2 hidden rounded-lg px-3 py-2 text-[11px]"></div>
                        </div>
                    </section>

                    <div id="voiceRecordingBar" class="fixed bottom-0 left-0 right-0 z-[90] hidden items-center gap-3 bg-red-600/95 px-5 py-3.5 pb-[calc(0.875rem+env(safe-area-inset-bottom))] text-[14px] font-semibold text-white sm:left-64">
                        <span class="h-2.5 w-2.5 animate-pulse rounded-full bg-white"></span>
                        <span>Recording… tap Stop when done</span>
                    </div>
                </div>

                {{-- Step 2 --}}
                <div x-show="step === 2" x-cloak class="space-y-6">
                    <div class="rounded-2xl border border-[var(--border)] border-l-4 border-l-[var(--accent)] bg-gradient-to-br from-[var(--surface)] to-[var(--surface2)] px-6 py-5 shadow-sm">
                        <h3 class="text-[16px] font-extrabold tracking-tight text-[var(--text)]">Step 2: Review &amp; create</h3>
                        <p class="mt-1.5 text-[12px] leading-relaxed text-[var(--muted)]">Add optional financial details, or submit to create the job.</p>
                    </div>

                    <section class="overflow-hidden rounded-2xl border border-[var(--border)] bg-[var(--surface)] shadow-sm">
                        <button
                            type="button"
                            class="flex w-full items-center justify-between border-b border-[var(--border)] px-5 py-4 text-left transition hover:bg-[var(--accent)]/5"
                            @click="toggleAccordion()"
                        >
                            <span class="text-[13px] font-bold text-[var(--text)]">Financial details (optional)</span>
                            <span class="text-[var(--muted)] transition" :class="accordionOpen ? '' : '-rotate-90'">▼</span>
                        </button>
                        <div x-show="accordionOpen" x-cloak class="border-b border-[var(--border)]">
                            <div class="space-y-4 px-5 py-5">
                                <div class="grid gap-4 sm:grid-cols-3">
                                    <div>
                                        <label class="mb-1.5 block text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Purchase cost (₹)</label>
                                        <input
                                            type="number"
                                            name="purchase_cost"
                                            id="purchaseCost"
                                            step="0.01"
                                            min="0"
                                            value="{{ $pfPurchase }}"
                                            @input="calcMargin()"
                                            class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)]"
                                        >
                                    </div>
                                    <div>
                                        <label class="mb-1.5 block text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Total amount (₹)</label>
                                        <input
                                            type="number"
                                            name="total_amount"
                                            id="totalAmount"
                                            step="0.01"
                                            min="0"
                                            value="{{ $pfTotal }}"
                                            @input="calcMargin()"
                                            class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)]"
                                        >
                                    </div>
                                    <div>
                                        <label class="mb-1.5 block text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Advance paid (₹)</label>
                                        <input
                                            type="number"
                                            name="advance_paid"
                                            id="advancePaid"
                                            step="0.01"
                                            min="0"
                                            value="{{ $pfAdvanceStr }}"
                                            @input="calcMargin()"
                                            class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)]"
                                        >
                                    </div>
                                </div>
                                <div class="max-w-md">
                                    <label class="mb-1.5 block text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Payment mode</label>
                                    <select name="payment_mode" class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)]">
                                        @foreach (['pending' => 'Pending', 'cash' => 'Cash', 'gpay' => 'GPay', 'gpay_sir' => 'GPay (Sir)', 'neft' => 'NEFT', 'n_a' => 'N/A', 'credit' => 'Credit'] as $val => $label)
                                            <option value="{{ $val }}" @selected($pfPayment === $val)>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div id="marginPreview" class="grid grid-cols-2 gap-3 rounded-xl border border-[var(--border)] bg-[var(--surface2)] p-4 sm:grid-cols-4">
                                    <div class="text-center">
                                        <div class="text-[10px] uppercase tracking-wide text-[var(--muted)]">Purchase</div>
                                        <div id="previewCost" class="text-[15px] font-bold text-[var(--text)]">₹0</div>
                                    </div>
                                    <div class="text-center">
                                        <div class="text-[10px] uppercase tracking-wide text-[var(--muted)]">Total</div>
                                        <div id="previewTotal" class="text-[15px] font-bold text-[var(--text)]">₹0</div>
                                    </div>
                                    <div class="text-center">
                                        <div class="text-[10px] uppercase tracking-wide text-[var(--muted)]">Advance</div>
                                        <div id="previewAdvance" class="text-[15px] font-bold text-[var(--text)]">₹0</div>
                                    </div>
                                    <div class="text-center">
                                        <div class="text-[10px] uppercase tracking-wide text-[var(--muted)]">Margin</div>
                                        <div id="previewMargin" class="text-[15px] font-bold text-emerald-600">₹0</div>
                                    </div>
                                </div>
                                <div id="marginWarn" class="hidden rounded-lg border border-red-500/30 bg-red-500/10 px-4 py-3 text-[12px] text-red-200">
                                    Selling price is below purchase cost — you will take a loss on this job.
                                </div>
                            </div>
                        </div>
                    </section>
                </div>
            </form>

            {{-- Sticky actions --}}
            <footer class="pointer-events-none fixed bottom-0 left-0 right-0 z-40 sm:left-64">
                <div class="pointer-events-auto flex flex-wrap items-center justify-between gap-3 border-t border-[var(--border)] bg-[var(--surface)]/95 px-4 py-3 pb-[calc(0.75rem+env(safe-area-inset-bottom))] shadow-[0_-8px_32px_rgba(0,0,0,0.12)] backdrop-blur-md">
                    <a
                        href="{{ route('employee.dashboard') }}"
                        class="inline-flex min-h-[44px] items-center rounded-xl border border-[var(--border)] px-4 text-[13px] font-semibold text-[var(--muted)] no-underline hover:border-[var(--accent-border)] hover:text-[var(--text)]"
                    >Cancel</a>
                    <div class="ml-auto flex flex-wrap items-center justify-end gap-2">
                        <button
                            type="button"
                            class="inline-flex min-h-[44px] items-center rounded-xl border border-[var(--border)] px-4 text-[13px] font-semibold text-[var(--muted)] hover:bg-[var(--surface2)]"
                            x-show="step === 2"
                            x-cloak
                            @click="goBack()"
                        >← Back</button>
                        <button
                            type="button"
                            class="inline-flex min-h-[44px] items-center rounded-xl bg-gradient-to-r from-violet-500 to-[var(--accent)] px-6 text-[14px] font-bold text-white shadow-lg shadow-[var(--accent)]/20"
                            x-show="step === 1"
                            x-cloak
                            @click="goNext()"
                        >Next step →</button>
                        <button
                            type="submit"
                            form="jobForm"
                            class="inline-flex min-h-[44px] items-center rounded-xl bg-gradient-to-r from-emerald-600 to-emerald-500 px-6 text-[14px] font-bold text-white shadow-lg shadow-emerald-500/25"
                            x-show="step === 2"
                            x-cloak
                        >Create job</button>
                    </div>
                </div>
            </footer>
        @endif

        <p class="text-[12px] text-[var(--muted)]">
            Old bookmarks to <span class="font-mono text-[11px] text-[var(--text)]">/employee/jobs/add</span> still work; query strings are preserved.
        </p>
    </div>
@endsection
