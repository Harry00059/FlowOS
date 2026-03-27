@extends('layouts.shell', [
    'mobileNavActive' => $mobileNavActive ?? 'jobs',
])

@section('title', ($job->job_number ?? 'Job').' — SST Ventures OS')

@php
    use App\Support\EmployeeDashboard;
    $stLower = strtolower((string) ($job->status ?? ''));
    $pri = strtolower((string) ($job->priority ?? 'normal'));
    $canRecordPay = $balance > 0
        && in_array($role ?? '', ['admin', 'employee', 'accountant'], true)
        && (($role ?? '') !== 'employee' || (int) ($job->assigned_to ?? 0) === (int) auth()->id());
@endphp

@section('content')
    <div
        class="mx-auto max-w-6xl space-y-6 pb-32 lg:pb-28"
        x-data="{
            tlFilter: 'all',
            newStatus: '',
            showCheckout: false,
            showOnHold: false,
            tlFileLabel: '',
            credentialUrl: @json($credentialRevealUrl ?? ''),
            aiUrl: @json($aiFinalSummaryUrl ?? ''),
            csrf: @json(csrf_token()),
            credLoading: false,
            credShown: false,
            credUser: '',
            credPass: '',
            aiLoading: false,
            aiErr: '',
            scrollToChat() {
                const el = document.getElementById('fcJobChatCard');
                if (!el) return;
                el.scrollIntoView({ behavior: 'smooth', block: 'center' });
                el.classList.add('ring-2', 'ring-amber-400/40', 'rounded-2xl');
                setTimeout(() => el.classList.remove('ring-2', 'ring-amber-400/40', 'rounded-2xl'), 1600);
            },
            initRecent() {
                try {
                    const job = { id: {{ (int) $jobId }}, number: @json($job->job_number ?? ''), name: @json($job->customer_name ?? '') };
                    let list = JSON.parse(localStorage.getItem('sst-recent-jobs') || '[]');
                    list = list.filter(x => x.id !== job.id);
                    list.unshift(job);
                    localStorage.setItem('sst-recent-jobs', JSON.stringify(list.slice(0, 5)));
                } catch (e) {}
            },
            async revealCred() {
                if (!this.credentialUrl) return;
                this.credLoading = true;
                try {
                    const r = await fetch(this.credentialUrl, { credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
                    const d = await r.json();
                    if (d.error) { alert(d.error); return; }
                    this.credUser = d.username ?? '—';
                    this.credPass = d.password ?? '(empty)';
                    this.credShown = true;
                } catch (e) {
                    alert('Could not load credentials.');
                } finally {
                    this.credLoading = false;
                }
            },
            copyCred(t) {
                if (!t || t === '—' || t === '(empty)') return;
                navigator.clipboard.writeText(t);
            },
            async postAi(regen) {
                if (!this.aiUrl) return;
                this.aiLoading = true;
                this.aiErr = '';
                try {
                    const r = await fetch(this.aiUrl, {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': this.csrf,
                            'X-Requested-With': 'XMLHttpRequest',
                        },
                        body: JSON.stringify({ regenerate: !!regen }),
                    });
                    const d = await r.json();
                    if (d.description) { location.reload(); return; }
                    this.aiErr = d.error || 'Could not generate summary.';
                } catch (e) {
                    this.aiErr = 'Request failed.';
                } finally {
                    this.aiLoading = false;
                }
            },
        }"
        x-init="
            initRecent();
            const h = (location.hash || '').toLowerCase();
            if (h === '#chat' || h === '#flowchat') { $nextTick(() => scrollToChat()); }
            $watch('newStatus', v => { showCheckout = v === 'Completed'; showOnHold = v === 'On Hold'; });
        "
    >
        @include('admin.partials.breadcrumb', [
            'breadcrumbRootUrl' => $breadcrumbRootUrl ?? route('employee.dashboard'),
            'breadcrumbRootLabel' => $breadcrumbRootLabel ?? 'Home',
            'segments' => [
                ['label' => ($role ?? '') === 'employee' ? 'My jobs' : 'Jobs', 'url' => $jobsIndexUrl ?? route('employee.jobs.index')],
                ['label' => (string) ($job->job_number ?? 'Job')],
            ],
        ])

        {{-- Top --}}
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div class="flex flex-wrap items-center gap-3">
                <a
                    href="{{ $jobsIndexUrl }}"
                    class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-[var(--border)] text-[var(--muted)] hover:border-amber-500/40 hover:text-amber-200"
                    title="Back"
                >
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="15 18 9 12 15 6"/></svg>
                </a>
                <div>
                    <h1 class="text-lg font-bold text-[var(--text)]">{{ $job->job_number }}</h1>
                    <p class="mt-0.5 text-[13px] text-[var(--muted)]">
                        {{ $job->service_type ?: '—' }}
                        <span class="opacity-50">·</span>
                        {{ $job->assigned_name ?? 'Unassigned' }}
                        @if (! empty($job->customer_id))
                            <span class="opacity-50">·</span>
                            <a href="{{ route('crm.customers.show', $job->customer_id) }}" class="font-semibold text-[var(--accent)] no-underline hover:underline">{{ $job->customer_name }}</a>
                        @endif
                    </p>
                </div>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                @if (($role ?? '') === 'employee' && ! empty($canEdit))
                    <a
                        href="{{ $employeeEditUrl }}"
                        class="inline-flex items-center gap-1.5 rounded-xl border border-[var(--border)] px-3 py-2 text-[12px] font-semibold text-[var(--text)] no-underline hover:border-amber-500/35"
                    >Edit job</a>
                @elseif (in_array($role ?? '', ['admin', 'accountant'], true) && ! empty($crmCustomerUrl))
                    <a href="{{ $crmCustomerUrl }}" class="inline-flex items-center gap-1.5 rounded-xl border border-[var(--border)] px-3 py-2 text-[12px] font-semibold text-[var(--accent)] no-underline">CRM</a>
                @endif
                @if ($callHref !== '')
                    <a href="{{ $callHref }}" class="inline-flex items-center gap-1.5 rounded-xl border border-emerald-500/30 bg-emerald-500/10 px-3 py-2 text-[12px] font-semibold text-emerald-200 no-underline">Call</a>
                @endif
                @if ($waNumber !== '')
                    <a href="https://wa.me/{{ $waNumber }}" target="_blank" rel="noopener" class="inline-flex items-center gap-1.5 rounded-xl border border-emerald-500/30 bg-emerald-500/10 px-3 py-2 text-[12px] font-semibold text-emerald-200 no-underline">WhatsApp</a>
                @endif
                <span class="inline-flex rounded-lg px-3 py-1.5 text-[12px] font-bold ring-1 {{ EmployeeDashboard::statusBadgeClasses($job->status ?? '') }}">{{ $job->status }}</span>
                @if (! empty($job->phase_tag) && isset($phaseTags[$job->phase_tag]))
                    <span class="rounded-full border border-violet-500/30 bg-violet-500/10 px-2.5 py-0.5 text-[11px] font-semibold text-violet-200">{{ $phaseTags[$job->phase_tag] }}</span>
                @endif
            </div>
        </div>

        @if (session('success'))
            <div class="rounded-xl border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-[13px] text-emerald-100" role="status">{{ session('success') }}</div>
        @endif
        @if (session('error'))
            <div class="rounded-xl border border-red-500/30 bg-red-500/10 px-4 py-3 text-[13px] text-red-100" role="alert">{{ session('error') }}</div>
        @endif

        {{-- EOD / approval --}}
        @if ($isApproved ?? false)
            <div class="rounded-xl border border-emerald-500/25 bg-emerald-500/10 px-4 py-3 text-[13px] text-emerald-100">
                Approved by admin
                @if (\Illuminate\Support\Facades\Schema::hasColumn('jobs', 'approved_at') && ! empty($job->approved_at))
                    on {{ \Illuminate\Support\Carbon::parse($job->approved_at)->format('d M Y, h:i A') }}
                @endif
            </div>
        @elseif (! ($inEodScope ?? false))
            <div class="rounded-xl border border-emerald-500/25 bg-emerald-500/10 px-4 py-3 text-[13px] text-emerald-100">Admin permission granted (before EOD cutoff).</div>
        @else
            <div class="rounded-xl border border-amber-500/30 bg-amber-500/10 px-4 py-3 text-[13px] text-amber-100">Pending admin end-of-day review</div>
        @endif

        @if (($unresolvedNotes ?? 0) > 0 && ($role ?? '') !== 'admin')
            <a href="{{ $employeeEditUrl }}#notes" class="sticky top-0 z-[5] block rounded-xl border border-amber-500/35 bg-amber-500/15 px-4 py-3 text-[13px] font-semibold text-amber-100 no-underline hover:bg-amber-500/25">
                {{ $unresolvedNotes }} active note(s) — open edit to resolve
            </a>
        @endif

        @if (! empty($isNew))
            <div class="rounded-xl border border-emerald-500/25 bg-emerald-500/10 px-4 py-3 text-[13px] text-emerald-100">
                Job <strong>{{ $job->job_number }}</strong> created. Add your first update below.
            </div>
        @endif

        <div class="grid gap-6 lg:grid-cols-[1fr_340px]">
            {{-- LEFT --}}
            <div class="space-y-6">
                {{-- Header card --}}
                <div class="rounded-2xl border border-[var(--border)] bg-[var(--surface)] p-5">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="inline-flex rounded-md px-2.5 py-0.5 text-[11px] font-bold ring-1 {{ EmployeeDashboard::divisionBadgeClasses($job->short_code ?? '') }}">{{ $job->short_code ?? '—' }}</span>
                        <span class="inline-flex rounded-md px-2.5 py-0.5 text-[11px] font-bold ring-1 {{ EmployeeDashboard::statusBadgeClasses($job->status ?? '') }}">{{ $job->status }}</span>
                        <span class="text-[12px] text-[var(--muted)]">Priority: {{ ucfirst($pri) }}</span>
                    </div>
                    <div class="mt-4 h-2 overflow-hidden rounded-full bg-[var(--surface2)]">
                        <svg class="h-full w-full rounded-full" viewBox="0 0 100 8" preserveAspectRatio="none" aria-hidden="true">
                            <defs>
                                <linearGradient id="wfBarGrad" x1="0" y1="0" x2="1" y2="0">
                                    <stop offset="0%" stop-color="#0ea5e9" />
                                    <stop offset="50%" stop-color="#fbbf24" />
                                    <stop offset="100%" stop-color="#10b981" />
                                </linearGradient>
                            </defs>
                            <rect x="0" y="0" width="{{ min(100, (int) ($wfPct ?? 0)) }}" height="8" rx="4" fill="url(#wfBarGrad)" />
                        </svg>
                    </div>
                    <p class="mt-2 text-[11px] text-[var(--muted)]">Workflow · {{ (int) ($wfPct ?? 0) }}%</p>

                    @if (! empty($job->eta_datetime))
                        <div class="mt-4 rounded-xl border px-3 py-2 text-[12px] font-semibold {{ ($etaOverdue ?? false) ? 'border-red-500/35 bg-red-500/10 text-red-100' : 'border-sky-500/30 bg-sky-500/10 text-sky-100' }}">
                            @if ($etaOverdue ?? false) Overdue — ETA was @else ETA: @endif
                            {{ \Illuminate\Support\Carbon::parse($job->eta_datetime)->format('d M Y, h:i A') }}
                        </div>
                    @endif

                    @if (($totalAmount ?? 0) > 0)
                        <div class="mt-5 border-t border-[var(--border)] pt-4">
                            <div class="flex justify-between text-[12px] font-bold">
                                <span class="text-emerald-200">₹{{ number_format($amountPaid, 0) }} paid</span>
                                @if (($balance ?? 0) > 0)
                                    <span class="text-red-300">₹{{ number_format($balance, 0) }} due</span>
                                @else
                                    <span class="text-emerald-200">Fully paid</span>
                                @endif
                            </div>
                            <div class="mt-2 h-2 overflow-hidden rounded-full bg-[var(--surface2)]">
                                <svg class="h-full w-full" viewBox="0 0 100 8" preserveAspectRatio="none" aria-hidden="true">
                                    <defs>
                                        <linearGradient id="payBarGrad" x1="0" y1="0" x2="1" y2="0">
                                            <stop offset="0%" stop-color="#10b981" />
                                            <stop offset="100%" stop-color="#fcd34d" />
                                        </linearGradient>
                                    </defs>
                                    <rect x="0" y="0" width="{{ min(100, (int) ($payPct ?? 0)) }}" height="8" rx="4" fill="url(#payBarGrad)" />
                                </svg>
                            </div>
                            <p class="mt-1 text-[11px] text-[var(--muted)]">{{ (int) ($payPct ?? 0) }}% · Total ₹{{ number_format($totalAmount, 0) }}</p>
                            @if (! empty($taxBreakdown))
                                <p class="mt-2 text-[11px] text-[var(--muted)]">
                                    Tax: {{ $taxBreakdown['label'] ?? '' }} · Base ₹{{ number_format($taxBreakdown['base'], 2) }}
                                    · GST ₹{{ number_format($taxBreakdown['gst'], 2) }}
                                </p>
                            @endif
                            <div class="mt-3 flex flex-wrap gap-2">
                                @if ($canRecordPay && ! empty($jobInvoices))
                                    <details class="min-w-[200px] flex-1">
                                        <summary class="cursor-pointer list-none rounded-lg border border-emerald-500/40 bg-emerald-500/15 px-3 py-2 text-center text-[12px] font-bold text-emerald-100">Record payment</summary>
                                        <form method="post" action="{{ $viewStoreUrl }}" class="mt-2 space-y-2 rounded-xl border border-[var(--border)] bg-[var(--surface2)] p-3">
                                            @csrf
                                            <input type="hidden" name="action" value="record_payment_job">
                                            <label class="block text-[10px] uppercase text-[var(--muted)]">Invoice</label>
                                            <select name="pay_invoice_id" class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface)] px-2 py-1.5 text-[12px] text-[var(--text)]" required>
                                                @foreach ($jobInvoices as $ji)
                                                    <option value="{{ (int) $ji['id'] }}">{{ $ji['invoice_number'] ?? '#' }} · Bal ₹{{ number_format((float) ($ji['balance'] ?? 0), 0) }}</option>
                                                @endforeach
                                            </select>
                                            <div class="grid grid-cols-2 gap-2">
                                                <div>
                                                    <label class="text-[10px] text-[var(--muted)]">Amount</label>
                                                    <input type="number" name="pay_amount" step="0.01" min="0.01" required class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface)] px-2 py-1.5 text-[12px]">
                                                </div>
                                                <div>
                                                    <label class="text-[10px] text-[var(--muted)]">Mode</label>
                                                    <select name="pay_mode" class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface)] px-2 py-1.5 text-[12px]">
                                                        @foreach (['cash', 'gpay', 'gpay_sir', 'neft', 'credit', 'n_a'] as $m)
                                                            <option value="{{ $m }}">{{ $m }}</option>
                                                        @endforeach
                                                    </select>
                                                </div>
                                            </div>
                                            <div class="grid grid-cols-2 gap-2">
                                                <div>
                                                    <label class="text-[10px] text-[var(--muted)]">Type</label>
                                                    <select name="pay_type" class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface)] px-2 py-1.5 text-[12px]">
                                                        <option value="partial">Partial</option>
                                                        <option value="full">Full</option>
                                                        <option value="advance">Advance</option>
                                                    </select>
                                                </div>
                                                <div>
                                                    <label class="text-[10px] text-[var(--muted)]">Notes</label>
                                                    <input type="text" name="pay_notes" class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface)] px-2 py-1.5 text-[12px]">
                                                </div>
                                            </div>
                                            <button type="submit" class="w-full rounded-lg bg-emerald-600 py-2 text-[12px] font-bold text-white">Save payment</button>
                                        </form>
                                    </details>
                                @endif
                                @if (! empty($pdfUrl))
                                    <a href="{{ $pdfUrl }}" target="_blank" rel="noopener" class="rounded-lg border border-[var(--border)] px-3 py-2 text-[12px] font-semibold text-[var(--text)] no-underline hover:border-amber-500/35">PDF</a>
                                @endif
                                @if (! empty($printUrl))
                                    <a href="{{ $printUrl }}" target="_blank" rel="noopener" class="rounded-lg border border-[var(--border)] px-3 py-2 text-[12px] font-semibold text-[var(--text)] no-underline hover:border-amber-500/35">Open invoice</a>
                                @endif
                                @if (! empty($shareUrl) && $waNumber !== '')
                                    <a href="https://wa.me/{{ $waNumber }}?text={{ rawurlencode('Invoice '.($primaryInvoice['invoice_number'] ?? '').' — '.$shareUrl) }}" target="_blank" rel="noopener" class="rounded-lg border border-emerald-500/35 bg-emerald-500/10 px-3 py-2 text-[12px] font-semibold text-emerald-200 no-underline">WA invoice</a>
                                @endif
                                <a href="{{ $invoiceListUrl }}" class="rounded-lg border border-[var(--border)] px-3 py-2 text-[12px] font-semibold text-[var(--text)] no-underline hover:border-amber-500/35">Invoice list</a>
                            </div>
                            @if (! empty($paymentHistory))
                                <details class="mt-3">
                                    <summary class="cursor-pointer text-[11px] font-semibold text-[var(--muted)]">Payment history ({{ count($paymentHistory) }})</summary>
                                    <ul class="mt-2 list-disc space-y-1 pl-5 text-[11px] text-[var(--muted)]">
                                        @foreach (array_slice($paymentHistory, 0, 15) as $ph)
                                            <li>
                                                {{ \Illuminate\Support\Carbon::parse($ph['created_at'] ?? '')->format('d M Y') }}
                                                — ₹{{ number_format((float) ($ph['amount'] ?? 0), 2) }}
                                                · {{ $ph['payment_mode'] ?? '' }}
                                            </li>
                                        @endforeach
                                    </ul>
                                </details>
                            @endif
                        </div>
                    @endif
                </div>

                {{-- QC --}}
                @if (($qcTotal ?? 0) > 0)
                    <div class="rounded-2xl border border-[var(--border)] bg-[var(--surface)] p-5">
                        <div class="flex items-center justify-between gap-2">
                            <h2 class="text-[13px] font-bold text-[var(--text)]">Quality control</h2>
                            <span class="text-[11px] font-bold text-emerald-300">{{ (int) ($qcPct ?? 0) }}%</span>
                        </div>
                        <ul class="mt-3 divide-y divide-[var(--border)]">
                            @foreach ($checklistRows as $qrow)
                                @php $qlabel = $qrow->task_label ?? $qrow->title ?? $qrow->label ?? 'Item'; @endphp
                                <li class="flex items-start gap-2 py-2">
                                    @if (! empty($canEdit))
                                        <form method="post" action="{{ $viewStoreUrl }}" class="flex w-full items-center gap-2">
                                            @csrf
                                            <input type="hidden" name="action" value="checklist_toggle">
                                            <input type="hidden" name="checklist_id" value="{{ (int) $qrow->id }}">
                                            <input type="checkbox" name="checklist_done" value="1" class="mt-0.5 h-4 w-4 accent-emerald-500" {{ ! empty($qrow->is_done) ? 'checked' : '' }} onchange="this.form.submit()">
                                            <span class="text-[13px] text-[var(--text)]">{{ $qlabel }}</span>
                                        </form>
                                    @else
                                        <span>{{ ! empty($qrow->is_done) ? '☑' : '☐' }}</span>
                                        <span class="text-[13px]">{{ $qlabel }}</span>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @elseif (! empty($canEdit))
                    <div class="rounded-2xl border border-[var(--border)] bg-[var(--surface)] p-5">
                        <p class="text-[13px] text-[var(--muted)]">No QC checklist yet.</p>
                        <form method="post" action="{{ $viewStoreUrl }}" class="mt-3">
                            @csrf
                            <input type="hidden" name="action" value="init_qc_checklist">
                            <button type="submit" class="rounded-lg bg-emerald-600 px-4 py-2 text-[12px] font-bold text-white">Add QC checklist</button>
                        </form>
                    </div>
                @endif

                {{-- Timeline --}}
                <div class="rounded-2xl border border-[var(--border)] bg-[var(--surface)] overflow-hidden">
                    <div class="border-b border-[var(--border)] px-5 py-4">
                        <h2 class="text-[13px] font-bold text-[var(--text)]">Job timeline</h2>
                        <p class="text-[11px] text-[var(--muted)]">Latest first</p>
                    </div>
                    <div class="flex flex-wrap gap-2 border-b border-[var(--border)] px-5 py-3">
                        <button type="button" class="rounded-full border border-[var(--border)] px-3 py-1 text-[11px] font-semibold transition" :class="tlFilter === 'all' ? 'ring-2 ring-amber-500/50 bg-amber-500/10 text-[var(--text)]' : 'text-[var(--muted)]'" @click="tlFilter = 'all'">All</button>
                        <button type="button" class="rounded-full border border-[var(--border)] px-3 py-1 text-[11px] font-semibold transition" :class="tlFilter === 'status_change' ? 'ring-2 ring-amber-500/50 bg-amber-500/10 text-[var(--text)]' : 'text-[var(--muted)]'" @click="tlFilter = 'status_change'">Status</button>
                        <button type="button" class="rounded-full border border-[var(--border)] px-3 py-1 text-[11px] font-semibold transition" :class="tlFilter === 'file' ? 'ring-2 ring-amber-500/50 bg-amber-500/10 text-[var(--text)]' : 'text-[var(--muted)]'" @click="tlFilter = 'file'">Files</button>
                        <button type="button" class="rounded-full border border-[var(--border)] px-3 py-1 text-[11px] font-semibold transition" :class="tlFilter === 'note' ? 'ring-2 ring-amber-500/50 bg-amber-500/10 text-[var(--text)]' : 'text-[var(--muted)]'" @click="tlFilter = 'note'">Notes</button>
                    </div>
                    <div class="flowos-timeline-list flowos-timeline-list--loose p-5" id="timelineList">
                        @forelse ($timelineRows as $tl)
                            @php
                                $et = (string) ($tl->entry_type ?? 'note');
                                $dataType = in_array($et, ['status_change', 'file', 'note'], true) ? $et : 'note';
                            @endphp
                            <div class="flowos-timeline-entry flowos-timeline-entry--stacked" x-show="tlFilter === 'all' || tlFilter === '{{ $dataType }}'">
                                <div class="flowos-timeline-entry__meta flex flex-wrap items-center gap-2 text-[11px]">
                                    <span class="font-semibold text-[var(--text)]">{{ $tl->emp_name ?? 'System' }}</span>
                                    <span>{{ \Illuminate\Support\Carbon::parse($tl->created_at ?? '')->format('d M Y, h:i A') }}</span>
                                    @if (! empty($tl->status_confirmed))
                                        <span class="rounded bg-[var(--surface2)] px-2 py-0.5 text-[10px] font-bold uppercase">{{ $tl->status_confirmed }}</span>
                                    @endif
                                </div>
                                @if (! empty($tl->update_text))
                                    <p class="flowos-timeline-entry__text mt-2 whitespace-pre-wrap text-[13px]">{{ $tl->update_text }}</p>
                                @endif
                                @if (! empty($tl->file_path))
                                    @php $isImg = ($tl->file_type ?? '') === 'image'; @endphp
                                    @if ($isImg)
                                        <a href="{{ asset($tl->file_path) }}" target="_blank" class="mt-2 block overflow-hidden rounded-lg border border-[var(--border)]">
                                            <img src="{{ asset($tl->file_path) }}" alt="" class="max-h-48 w-full object-cover">
                                        </a>
                                    @else
                                        <a href="{{ asset($tl->file_path) }}" target="_blank" class="mt-2 inline-flex items-center gap-2 rounded-lg border border-[var(--border)] px-3 py-2 text-[12px] text-[var(--accent)] no-underline">
                                            {{ $tl->file_name ?? 'Document' }} ↗
                                        </a>
                                    @endif
                                @endif
                            </div>
                        @empty
                            <div class="text-center text-[13px] text-[var(--muted)]">
                                <p>No updates yet.</p>
                                @if (! empty($canEdit))
                                    <form method="post" action="{{ $viewStoreUrl }}" class="mx-auto mt-4 max-w-md text-left">
                                        @csrf
                                        <input type="hidden" name="action" value="quick_note">
                                        <textarea name="quick_note_text" rows="2" class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2 text-[13px] text-[var(--text)]" placeholder="Quick note…"></textarea>
                                        <button type="submit" class="mt-2 rounded-lg bg-amber-500/90 px-4 py-2 text-[12px] font-bold text-zinc-900">Add note</button>
                                    </form>
                                @endif
                            </div>
                        @endforelse
                    </div>

                    @if (! empty($canEdit))
                        <div class="border-t border-[var(--border)] p-5">
                            <form method="post" action="{{ $viewStoreUrl }}" enctype="multipart/form-data" class="space-y-3" id="timelineForm">
                                @csrf
                                <input type="hidden" name="action" value="add_timeline">
                                <textarea name="update_text" rows="3" class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2 text-[13px] text-[var(--text)]" placeholder="Add an update…"></textarea>
                                <label class="flex cursor-pointer items-center gap-2 rounded-lg border border-dashed border-[var(--border)] px-3 py-2 text-[12px] text-[var(--muted)]">
                                    <input type="file" name="tl_file" x-ref="tlFile" class="text-[11px]" accept=".jpg,.jpeg,.png,.gif,.pdf,.doc,.docx,.xls,.xlsx" @change="tlFileLabel = $refs.tlFile?.files?.[0] ? ('📎 ' + $refs.tlFile.files[0].name + ' (' + ($refs.tlFile.files[0].size / 1024 / 1024).toFixed(2) + ' MB)') : ''">
                                    Attach file (max 10MB)
                                </label>
                                <p x-show="tlFileLabel" x-text="tlFileLabel" class="rounded-md bg-emerald-500/10 px-2 py-1 text-[11px] text-emerald-300"></p>
                                <div class="flex flex-wrap gap-2">
                                    <select name="new_status" x-model="newStatus" class="min-w-[180px] flex-1 rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2 text-[13px] text-[var(--text)]">
                                        <option value="">— Keep status —</option>
                                        @foreach ($allowedStatuses as $st)
                                            <option value="{{ $st }}">{{ $st }}</option>
                                        @endforeach
                                    </select>
                                    <button type="submit" class="rounded-lg bg-gradient-to-r from-amber-500 to-amber-600 px-5 py-2 text-[12px] font-bold text-zinc-900">Add update</button>
                                </div>
                                <div x-show="showCheckout" x-cloak class="rounded-lg border border-amber-500/35 bg-amber-500/10 px-3 py-2">
                                    <label class="flex items-center gap-2 text-[13px] font-semibold text-amber-100">
                                        <input type="checkbox" name="checkout_confirmed" value="1">
                                        I have handed back the Bag and Adapter
                                    </label>
                                </div>
                                <div x-show="showOnHold" x-cloak>
                                    <label class="text-[11px] text-[var(--muted)]">On hold reason</label>
                                    <select name="on_hold_reason" class="mt-1 w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2 text-[13px]">
                                        <option value="">—</option>
                                        @foreach (['Customer Approval', 'Stock/Parts', 'Internal Delay', 'Other'] as $r)
                                            <option value="{{ $r }}">{{ $r }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <select name="phase_tag" class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2 text-[13px] text-[var(--text)]">
                                    @foreach ($phaseTags as $val => $lbl)
                                        <option value="{{ $val }}" {{ ($job->phase_tag ?? '') === $val ? 'selected' : '' }}>{{ $lbl }}</option>
                                    @endforeach
                                </select>
                            </form>
                        </div>
                    @endif
                </div>

                @include('employee.jobs.partials.flowchat-embed')
            </div>

            {{-- RIGHT --}}
            <div class="space-y-6">
                @if (! empty($canEdit))
                    <div class="rounded-2xl border border-[var(--border)] bg-[var(--surface)] p-5">
                        <h2 class="text-[13px] font-bold text-[var(--text)]">Device &amp; ETA</h2>
                        <form method="post" action="{{ $viewStoreUrl }}" class="mt-3 space-y-3">
                            @csrf
                            <input type="hidden" name="action" value="save_job_sheet_meta">
                            <input type="text" name="device_serial" value="{{ $job->device_serial ?? '' }}" placeholder="Serial" class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2 text-[13px]">
                            <input type="text" name="device_model" value="{{ $job->device_model ?? '' }}" placeholder="Model" class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2 text-[13px]">
                            <input type="text" name="device_specs" value="{{ $job->device_specs ?? '' }}" placeholder="Specs" class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2 text-[13px]">
                            <input type="datetime-local" name="eta_datetime" value="{{ ! empty($job->eta_datetime) ? \Illuminate\Support\Carbon::parse($job->eta_datetime)->format('Y-m-d\TH:i') : '' }}" class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2 text-[13px]">
                            <button type="submit" class="w-full rounded-lg bg-emerald-600 py-2 text-[12px] font-bold text-white">Save</button>
                        </form>
                    </div>
                @elseif (! empty($job->device_serial) || ! empty($job->device_model) || ! empty($job->eta_datetime))
                    <div class="rounded-2xl border border-[var(--border)] bg-[var(--surface)] p-5 text-[13px] text-[var(--muted)]">
                        @if (! empty($job->device_model))<div><strong class="text-[var(--text)]">Model</strong> · {{ $job->device_model }}</div>@endif
                        @if (! empty($job->device_serial))<div><strong class="text-[var(--text)]">Serial</strong> · {{ $job->device_serial }}</div>@endif
                        @if (! empty($job->eta_datetime))<div><strong class="text-[var(--text)]">ETA</strong> · {{ \Illuminate\Support\Carbon::parse($job->eta_datetime)->format('d M Y, h:i A') }}</div>@endif
                    </div>
                @endif

                {{-- Intake --}}
                <div class="rounded-2xl border border-violet-500/25 bg-[var(--surface)] p-5">
                    <h2 class="text-[13px] font-bold text-[var(--text)]">Intake snap</h2>
                    @if ($hasIntake ?? false)
                        <a href="{{ asset($job->intake_snap_path) }}" target="_blank" class="mt-2 block overflow-hidden rounded-lg border border-[var(--border)]">
                            <img src="{{ asset($job->intake_snap_path) }}" alt="Intake" class="max-h-48 w-full object-cover">
                        </a>
                    @elseif ($showIntakeBlock ?? false)
                        <form method="post" action="{{ $viewStoreUrl }}" enctype="multipart/form-data" class="mt-3 space-y-2">
                            @csrf
                            <input type="hidden" name="action" value="intake_upload">
                            <input type="file" name="intake_snap" accept=".jpg,.jpeg,.png,.gif,.webp" required class="w-full text-[12px]">
                            <button type="submit" class="w-full rounded-lg bg-violet-600 py-2 text-[12px] font-bold text-white">Upload</button>
                        </form>
                        <form method="post" action="{{ $viewStoreUrl }}" class="mt-2">
                            @csrf
                            <input type="hidden" name="action" value="intake_skip">
                            <input type="text" name="skip_reason" placeholder="Skip reason" class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-2 py-1.5 text-[12px]">
                            <button type="submit" class="mt-2 text-[12px] text-[var(--muted)] underline">Skip for now</button>
                        </form>
                    @else
                        <p class="mt-2 text-[12px] text-[var(--muted)]">—</p>
                    @endif
                </div>

                @if ($showCredential ?? false)
                    <div class="rounded-2xl border border-violet-500/25 bg-[var(--surface)] p-5">
                        <h2 class="text-[13px] font-bold text-[var(--text)]">Credentials</h2>
                        @if (! empty($credentialRevealUrl))
                            <div x-show="credShown" x-cloak class="mt-3 space-y-2 rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-3 text-[13px]">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <span class="text-[11px] font-semibold uppercase text-[var(--muted)]">Username</span>
                                    <span class="max-w-[220px] cursor-pointer break-all font-mono text-[var(--text)]" title="Click to copy" x-text="credUser" @click="copyCred(credUser)"></span>
                                </div>
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <span class="text-[11px] font-semibold uppercase text-[var(--muted)]">Password</span>
                                    <span class="max-w-[220px] cursor-pointer break-all font-mono text-[var(--text)]" title="Click to copy" x-text="credPass" @click="copyCred(credPass)"></span>
                                </div>
                                <p class="text-[10px] text-[var(--muted)]">Click a value to copy. View is logged.</p>
                            </div>
                            <button
                                type="button"
                                x-show="!credShown"
                                class="mt-3 inline-flex items-center gap-2 rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2 text-[12px] font-semibold text-[var(--muted)] hover:border-violet-500/40 hover:text-violet-200 disabled:opacity-50"
                                :disabled="credLoading"
                                @click="revealCred()"
                            >
                                <span x-show="credLoading" class="inline-block h-3 w-3 animate-spin rounded-full border-2 border-[var(--border)] border-t-violet-400"></span>
                                <span x-text="credLoading ? 'Loading…' : 'Reveal'"></span>
                            </button>
                        @endif
                        <form method="post" action="{{ $viewStoreUrl }}" class="mt-3 space-y-2" x-show="!credShown">
                            @csrf
                            <input type="hidden" name="action" value="credential_save">
                            <input type="text" name="customer_username" value="{{ $job->customer_username ?? '' }}" autocomplete="off" class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2 text-[13px]" placeholder="Username">
                            <input type="password" name="customer_password" autocomplete="new-password" class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2 text-[13px]" placeholder="Password (leave blank to keep)">
                            <button type="submit" class="w-full rounded-lg bg-emerald-600 py-2 text-[12px] font-bold text-white">Save credentials</button>
                        </form>
                    </div>
                @endif

                {{-- Customer --}}
                <div class="rounded-2xl border border-[var(--border)] bg-[var(--surface)] p-5">
                    <h2 class="text-[13px] font-bold text-[var(--text)]">Customer</h2>
                    <p class="mt-2 font-semibold text-[var(--text)]">
                        @if (! empty($job->customer_id))
                            <a href="{{ route('crm.customers.show', $job->customer_id) }}" class="text-[var(--accent)] no-underline">{{ $job->customer_name }}</a>
                        @else
                            {{ $job->customer_name }}
                        @endif
                    </p>
                    @if (! empty($job->mobile))
                        <p class="mt-1"><a href="tel:{{ $job->mobile }}" class="font-semibold text-[var(--accent)] no-underline">{{ $job->mobile }}</a></p>
                    @endif
                    <p class="mt-2 text-[12px] text-[var(--muted)]">
                        {{ $customerStats['segment'] ?? '—' }} · {{ (int) ($customerStats['count'] ?? 0) }} jobs
                        @if (! empty($customerStats['last_at']))
                            · Last {{ \Illuminate\Support\Carbon::parse($customerStats['last_at'])->format('d M Y') }}
                        @endif
                    </p>
                </div>

                {{-- Job meta --}}
                <div class="rounded-2xl border border-[var(--border)] bg-[var(--surface)] p-5 space-y-3 text-[13px]">
                    <h2 class="text-[13px] font-bold text-[var(--text)]">Job details</h2>
                    <div class="flex justify-between gap-2 text-[var(--muted)]"><span>Division</span><span class="text-[var(--text)]">{{ $job->division_name ?? '—' }} ({{ $job->short_code }})</span></div>
                    <div class="flex justify-between gap-2 text-[var(--muted)]">
                        <span>Assigned</span>
                        <span class="text-right text-[var(--text)]">
                            @if (($role ?? '') === 'admin' && ! empty($employeesForAssign))
                                <form method="post" action="{{ $viewStoreUrl }}" class="flex flex-wrap items-center justify-end gap-2">
                                    @csrf
                                    <input type="hidden" name="action" value="assign_technician">
                                    <select name="assigned_to" class="max-w-[200px] rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-2 py-1 text-[12px]">
                                        <option value="0">Unassigned</option>
                                        @foreach ($employeesForAssign as $em)
                                            <option value="{{ $em['id'] }}" {{ (int) ($job->assigned_to ?? 0) === $em['id'] ? 'selected' : '' }}>
                                                {{ $em['name'] }} ({{ (int) ($workloadByEmp[$em['id']] ?? 0) }} active)
                                            </option>
                                        @endforeach
                                    </select>
                                    <button type="submit" class="rounded-lg bg-emerald-600 px-2 py-1 text-[11px] font-bold text-white">Save</button>
                                </form>
                            @else
                                {{ $job->assigned_name ?? 'Unassigned' }}
                            @endif
                        </span>
                    </div>
                    <div class="flex justify-between gap-2 text-[var(--muted)]"><span>Created by</span><span class="text-[var(--text)]">{{ $job->created_by_name ?? '—' }}</span></div>
                    @if (! empty($job->description))
                        <p class="whitespace-pre-wrap text-[12px] text-[var(--muted)]">{{ $job->description }}</p>
                    @endif
                </div>

                @if (in_array($stLower, ['completed', 'delivered'], true) && ($canAiFinalSummary ?? false))
                    <div class="rounded-2xl border border-violet-500/30 bg-gradient-to-br from-violet-500/10 to-sky-500/10 p-5">
                        <div class="flex flex-wrap items-center gap-2">
                            <h2 class="text-[13px] font-bold text-[var(--text)]">AI job summary</h2>
                            <span class="rounded-full border border-violet-500/30 bg-violet-500/10 px-2 py-0.5 text-[9px] font-bold uppercase tracking-wide text-violet-200">From timeline</span>
                        </div>
                        @if (! empty($aiFinalDescription))
                            <p id="aiFinalDescText" class="mt-2 whitespace-pre-wrap text-[13px] text-[var(--text)]">{{ $aiFinalDescription }}</p>
                        @else
                            <p class="mt-2 text-[12px] text-[var(--muted)]">Generate a short professional narrative from the job timeline (notes, status updates, on-hold reasons).</p>
                        @endif
                        <div x-show="aiErr" x-cloak x-text="aiErr" class="mt-3 rounded-lg border border-red-500/30 bg-red-500/10 px-3 py-2 text-[12px] text-red-100" role="alert"></div>
                        @if (! empty($showAiGenerate ?? false))
                            <button
                                type="button"
                                class="mt-3 inline-flex rounded-xl border border-violet-500/40 bg-violet-500/15 px-4 py-2 text-[12px] font-bold text-violet-100 hover:bg-violet-500/25 disabled:opacity-50"
                                :disabled="aiLoading"
                                @click="postAi(false)"
                            ><span x-text="aiLoading ? 'Generating…' : 'Generate AI summary'"></span></button>
                        @endif
                        @if (! empty($showAiRegenerate ?? false))
                            <button
                                type="button"
                                class="mt-3 inline-flex rounded-xl border border-[var(--border)] bg-[var(--surface2)] px-4 py-2 text-[12px] font-semibold text-[var(--muted)] hover:border-violet-500/35 hover:text-violet-200 disabled:opacity-50"
                                :disabled="aiLoading"
                                @click="postAi(true)"
                            ><span x-text="aiLoading ? 'Generating…' : 'Regenerate once'"></span></button>
                            <p class="mt-2 text-[11px] text-[var(--muted)]">You can regenerate one time while the job is Completed. After delivery, the summary stays locked.</p>
                        @endif
                        @if (! ($showAiGenerate ?? false) && ! ($showAiRegenerate ?? false) && ! empty($aiFinalDescription) && ($stLower === 'delivered' || ($aiRegenUsed ?? false)))
                            <p class="mt-2 text-[11px] text-[var(--muted)]">
                                @if ($stLower === 'delivered')
                                    Summary is saved for this delivered job.
                                @else
                                    Regeneration has already been used for this job.
                                @endif
                            </p>
                        @endif
                    </div>
                @endif

                <div class="rounded-2xl border border-[var(--border)] bg-[var(--surface)] p-5">
                    <h2 class="text-[13px] font-bold text-[var(--text)]">Quick actions</h2>
                    <div class="mt-3 flex flex-wrap gap-2">
                        <button type="button" @click="scrollToChat()" class="rounded-lg border border-[var(--border)] px-3 py-2 text-[12px] font-semibold text-[var(--text)]">FlowChat</button>
                        <a href="{{ $flowchatHref }}" class="rounded-lg border border-[var(--border)] px-3 py-2 text-[12px] font-semibold text-[var(--muted)] no-underline">Open in tab</a>
                        @if (($role ?? '') === 'employee')
                            <a href="{{ $employeeEditUrl }}" class="rounded-lg border border-[var(--border)] px-3 py-2 text-[12px] font-semibold text-[var(--text)] no-underline">Edit</a>
                            <a href="{{ $newJobUrl }}" class="rounded-lg border border-[var(--border)] px-3 py-2 text-[12px] font-semibold text-[var(--text)] no-underline">New job</a>
                        @endif
                        <a href="{{ $createInvoiceUrl }}" class="rounded-lg border border-emerald-500/35 bg-emerald-500/10 px-3 py-2 text-[12px] font-semibold text-emerald-100 no-underline">Create invoice / quote</a>
                    </div>
                </div>
            </div>
        </div>

        {{-- Mobile sticky (legacy parity) --}}
        <div class="fixed bottom-0 left-0 right-0 z-[199] flex flex-wrap items-stretch justify-center gap-1 border-t border-[var(--border)] bg-[var(--surface2)] px-2 py-2 pb-[calc(0.5rem+env(safe-area-inset-bottom))] lg:hidden">
            @if (! empty($job->mobile))
                <a href="tel:{{ $job->mobile }}" class="flex min-w-[30%] flex-1 flex-col items-center justify-center gap-1 rounded-lg border border-amber-500/25 bg-amber-500/10 px-1 py-2 text-[10px] font-bold tracking-wide text-amber-100 no-underline">
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 16.92v3a2 2 0 01-2.18 2 19.79 19.79 0 01-8.63-3.07A19.5 19.5 0 013.07 9.81a19.79 19.79 0 01-3.07-8.68A2 2 0 012 0h3a2 2 0 012 1.72c.127.96.361 1.903.7 2.81a2 2 0 01-.45 2.11L6.09 7.91a16 16 0 006 6l1.27-1.27a2 2 0 012.11-.45c.907.339 1.85.573 2.81.7A2 2 0 0122 16.92z"/></svg>
                    <span>Call</span>
                </a>
            @endif
            @if (($waNumber ?? '') !== '')
                <a href="https://wa.me/{{ $waNumber }}" target="_blank" rel="noopener" class="flex min-w-[30%] flex-1 flex-col items-center justify-center gap-1 rounded-lg border border-emerald-500/25 bg-emerald-500/10 px-1 py-2 text-[10px] font-bold tracking-wide text-emerald-100 no-underline">
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 11.5a8.38 8.38 0 01-.9 3.8 8.5 8.5 0 01-7.6 4.7 8.38 8.38 0 01-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 01-.9-3.8 8.5 8.5 0 014.7-7.6 8.38 8.38 0 013.8-.9h.5a8.48 8.48 0 018 8v.5z"/></svg>
                    <span>WhatsApp</span>
                </a>
            @endif
            <button type="button" @click="scrollToChat()" class="flex min-w-[30%] flex-1 flex-col items-center justify-center gap-1 rounded-lg border border-sky-500/30 bg-sky-500/10 px-1 py-2 text-[10px] font-bold tracking-wide text-sky-100">
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15a2 2 0 01-2 2H7l-4 4V5a2 2 0 012-2h14a2 2 0 012 2z"/></svg>
                <span>Chat</span>
            </button>
            @if (($role ?? '') === 'employee')
                <a href="{{ $newJobUrl }}" class="flex min-w-[30%] flex-1 flex-col items-center justify-center gap-1 rounded-lg border border-[var(--border)] bg-[var(--surface)] px-1 py-2 text-[10px] font-bold tracking-wide text-[var(--text)] no-underline">
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                    <span>New job</span>
                </a>
            @endif
            @if (! empty($canEdit))
                <button type="submit" form="timelineForm" class="flex min-w-[30%] flex-1 flex-col items-center justify-center gap-1 rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-1 py-2 text-[10px] font-bold tracking-wide text-emerald-100">
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/></svg>
                    <span>Update</span>
                </button>
            @endif
        </div>
    </div>

@endsection
