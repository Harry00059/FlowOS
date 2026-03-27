@extends('layouts.shell', [
    'mobileNavActive' => $mobileNavActive ?? 'jobs',
])

@section('title', ($job->job_number ?? 'CP Job').' — CP — SST Ventures OS')

@php
    use Illuminate\Support\Carbon;
    use Illuminate\Support\Str;
    $productLabels = ['visiting' => 'Visiting Card', 'flyer' => 'Flyer', 'invitation' => 'Invitation'];
    $boardLabels = ['normal' => 'Normal', 'special' => 'Special (Premium)'];
    $printLabels = ['single' => 'Single Side', 'double' => 'Double Side'];
    $sizeLabels = ['A4' => 'A4', 'A5' => 'A5'];
    $stepIcons = ['Pending' => '⏳', 'In Progress' => '⚙️', 'Ready' => '📦', 'Completed' => '✅', 'Delivered' => '🚚'];
    $stLower = strtolower((string) ($job->status ?? ''));
    $statusBadge = match (true) {
        str_contains($stLower, 'pending') => 'bg-amber-500/15 text-amber-200 ring-amber-500/30',
        str_contains($stLower, 'progress') => 'bg-violet-500/15 text-violet-200 ring-violet-500/30',
        str_contains($stLower, 'ready') => 'bg-amber-400/15 text-amber-100 ring-amber-400/35',
        str_contains($stLower, 'completed') => 'bg-emerald-500/15 text-emerald-200 ring-emerald-500/30',
        str_contains($stLower, 'delivered') => 'bg-teal-500/15 text-teal-200 ring-teal-500/30',
        str_contains($stLower, 'hold') => 'bg-red-500/15 text-red-200 ring-red-500/30',
        str_contains($stLower, 'cancel') => 'bg-zinc-500/15 text-zinc-300 ring-zinc-500/30',
        default => 'bg-[var(--surface2)] text-[var(--muted)] ring-[var(--border)]',
    };
@endphp

@section('content')
    <div
        class="mx-auto max-w-6xl space-y-6 pb-24"
        x-data="{
            tlFilter: 'all',
            filterTl(type, el) {
                this.tlFilter = type;
                document.querySelectorAll('.tl-chip').forEach(c => c.classList.remove('ring-2', 'ring-violet-500/50', 'bg-violet-500/10'));
                el.classList.add('ring-2', 'ring-violet-500/50', 'bg-violet-500/10');
                document.querySelectorAll('[data-tl-type]').forEach(row => {
                    row.style.display = (type === 'all' || row.dataset.tlType === type) ? '' : 'none';
                });
            },
            newStatus: '',
            showCheckout: false,
            showOnHold: false,
            proofName: '',
        }"
        x-init="$watch('newStatus', v => { showCheckout = v === 'Completed'; showOnHold = v === 'On Hold'; })"
    >
        @include('admin.partials.breadcrumb', [
            'breadcrumbRootUrl' => $breadcrumbRootUrl,
            'breadcrumbRootLabel' => $breadcrumbRootLabel,
            'segments' => [
                ['label' => $role === 'employee' ? 'My jobs' : 'Jobs', 'url' => $jobsIndexUrl],
                ['label' => (string) ($job->job_number ?? 'Job')],
            ],
        ])

        {{-- Top bar --}}
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div class="flex flex-wrap items-center gap-3">
                <a
                    href="{{ $jobsIndexUrl }}"
                    class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-[var(--border)] text-[var(--muted)] hover:border-violet-500/40 hover:text-violet-300"
                    title="Back"
                >
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="15 18 9 12 15 6"/></svg>
                </a>
                <div>
                    <h1 class="text-lg font-bold text-[var(--text)]">{{ $job->job_number }}</h1>
                    <p class="mt-0.5 text-[13px] text-[var(--muted)]">{{ $job->customer_name ?? '—' }}</p>
                </div>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                @if ($canCpInvoice)
                    <a
                        href="{{ $cpInvoiceCreateUrl }}"
                        class="inline-flex items-center gap-1.5 rounded-xl border border-violet-500/35 bg-violet-500/10 px-3 py-2 text-[12px] font-semibold text-violet-200 no-underline hover:bg-violet-500/20"
                    >🧾 Create invoice</a>
                @endif
                @if ($role === 'employee' && $canEdit)
                    <a
                        href="{{ $employeeEditUrl }}"
                        class="inline-flex items-center gap-1.5 rounded-xl border border-[var(--border)] px-3 py-2 text-[12px] font-semibold text-[var(--text)] no-underline hover:border-violet-500/35"
                    >Edit</a>
                @elseif (in_array($role, ['admin', 'accountant'], true) && ! empty($crmCustomerUrl))
                    <a href="{{ $crmCustomerUrl }}" class="inline-flex items-center gap-1.5 rounded-xl border border-[var(--border)] px-3 py-2 text-[12px] font-semibold text-[var(--accent)] no-underline">CRM</a>
                @endif
                @if ($waHref !== '')
                    <a href="{{ $waHref }}" target="_blank" rel="noopener" class="inline-flex items-center gap-1.5 rounded-xl border border-emerald-500/30 bg-emerald-500/10 px-3 py-2 text-[12px] font-semibold text-emerald-200 no-underline">WhatsApp</a>
                @endif
            </div>
        </div>

        @if (session('success'))
            <div class="rounded-xl border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-[13px] text-emerald-100" role="status">{{ session('success') }}</div>
        @endif
        @if (session('error'))
            <div class="rounded-xl border border-red-500/30 bg-red-500/10 px-4 py-3 text-[13px] text-red-100" role="alert">{{ session('error') }}</div>
        @endif

        @if (! empty($isNew))
            <div class="rounded-xl border border-violet-500/30 bg-violet-500/10 px-4 py-3 text-[13px] text-violet-100">🎉 Print job created successfully!</div>
        @endif

        {{-- Stepper --}}
        <div class="relative overflow-hidden rounded-2xl border border-violet-500/25 bg-[var(--surface)] shadow-sm">
            <div class="h-1 bg-gradient-to-r from-violet-700 via-violet-400 to-violet-200"></div>
            <div class="p-5">
                <p class="text-[10px] font-bold uppercase tracking-wider text-violet-300">Print production</p>
                <div class="mt-4 flex min-w-0 gap-0 overflow-x-auto pb-1">
                    @php $curIdx = array_search((string) ($job->status ?? ''), $workflow, true); @endphp
                    @foreach ($workflow as $si => $step)
                        @php
                            $stepClass = $curIdx !== false && $si < $curIdx ? 'border-violet-400 bg-violet-500/20 text-violet-200' : ($curIdx !== false && $si === $curIdx ? 'border-violet-400 bg-violet-500 text-white shadow-[0_0_0_4px_rgba(139,92,246,0.25)]' : 'border-[var(--border)] bg-[var(--surface2)] text-[var(--muted)]');
                        @endphp
                        <div class="flex min-w-[72px] flex-1 flex-col items-center gap-1">
                            <div class="flex h-7 w-7 items-center justify-center rounded-full border-2 text-[11px] {{ $stepClass }}">{{ $stepIcons[$step] ?? '•' }}</div>
                            <span class="text-center text-[9px] font-semibold text-[var(--muted)]">{{ $step }}</span>
                        </div>
                        @if (! $loop->last)
                            <div class="mx-0.5 mt-3 h-0.5 w-4 shrink-0 bg-[var(--border)]"></div>
                        @endif
                    @endforeach
                </div>
                @if (! empty($job->phase_tag) && isset($phaseTags[$job->phase_tag]))
                    <p class="mt-3 text-center text-[12px] font-semibold text-violet-300">{{ $phaseTags[$job->phase_tag] }}</p>
                @endif
            </div>
        </div>

        <div class="grid gap-6 lg:grid-cols-[1fr_340px]">
            {{-- Left column --}}
            <div class="space-y-6">
                {{-- Proofs --}}
                <section class="overflow-hidden rounded-2xl border border-violet-500/25 bg-[var(--surface)] shadow-sm">
                    <div class="flex items-center justify-between border-b border-[var(--border)] px-5 py-4">
                        <div>
                            <h2 class="text-[14px] font-bold text-[var(--text)]">Design &amp; proofs</h2>
                            <p class="text-[11px] text-[var(--muted)]">Drafts &amp; final files</p>
                        </div>
                        <span class="rounded-full bg-violet-500/15 px-2.5 py-0.5 text-[10px] font-bold text-violet-200">{{ count($proofRows) }}</span>
                    </div>
                    <div class="p-5">
                        @if (count($proofRows) > 0)
                            <div class="mb-4 grid grid-cols-[repeat(auto-fill,minmax(140px,1fr))] gap-3">
                                @foreach ($proofRows as $pf)
                                    @php
                                        $pfUrl = asset(ltrim((string) ($pf->file_path ?? ''), '/'));
                                        $isImg = ($pf->file_type ?? '') === 'image';
                                        $isFinal = str_contains((string) ($pf->update_text ?? ''), 'Final Proof');
                                        $pfTime = ! empty($pf->created_at) ? Carbon::parse($pf->created_at)->format('d M, h:i A') : '';
                                        $pfExt = strtoupper(pathinfo((string) ($pf->file_path ?? ''), PATHINFO_EXTENSION));
                                        $waProof = strlen($waNumber) >= 10 ? 'https://wa.me/'.$waNumber.'?text='.rawurlencode('Here is your '.($isFinal ? 'Final Proof' : 'Design Draft').' for job '.($job->job_number ?? '').': '.$pfUrl) : '';
                                    @endphp
                                    <div class="overflow-hidden rounded-xl border {{ $isFinal ? 'border-violet-500/50' : 'border-[var(--border)]' }} bg-[var(--surface2)]">
                                        @if ($isImg)
                                            <a href="{{ $pfUrl }}" target="_blank" rel="noopener"><img src="{{ $pfUrl }}" alt="" class="h-[110px] w-full object-cover" loading="lazy"></a>
                                        @else
                                            <a href="{{ $pfUrl }}" target="_blank" rel="noopener" class="flex h-[110px] flex-col items-center justify-center gap-1 bg-violet-500/5 text-3xl">📄<span class="text-[9px] font-bold uppercase text-violet-300">{{ $pfExt }}</span></a>
                                        @endif
                                        <div class="p-2">
                                            <span class="inline-block rounded-full px-2 py-0.5 text-[9px] font-bold {{ $isFinal ? 'bg-violet-500/20 text-violet-200' : 'bg-[var(--surface)] text-[var(--muted)]' }}">{{ $isFinal ? 'Final' : 'Draft' }}</span>
                                            <p class="mt-1 truncate text-[11px] text-[var(--muted)]" title="{{ $pf->file_name ?? '' }}">{{ Str::limit((string) ($pf->update_text ?? ''), 48) }}</p>
                                            <p class="text-[10px] text-[var(--muted)]">{{ $pfTime }}</p>
                                            <div class="mt-2 flex gap-2">
                                                <a href="{{ $pfUrl }}" target="_blank" class="text-[10px] font-bold text-violet-300">Open</a>
                                                @if ($waProof !== '')
                                                    <a href="{{ $waProof }}" target="_blank" class="text-[10px] font-bold text-emerald-400">WA</a>
                                                @endif
                                            </div>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        @else
                            <p class="py-8 text-center text-[13px] text-[var(--muted)]">No proofs uploaded yet.</p>
                        @endif

                        @if ($canEdit)
                            <form method="post" action="{{ route('employee.jobs.cp.store', $jobId) }}" enctype="multipart/form-data" class="space-y-3 rounded-xl border border-[var(--border)] bg-[var(--surface2)] p-4">
                                @csrf
                                <input type="hidden" name="action" value="add_proof">
                                <label class="block text-[11px] font-semibold text-[var(--muted)]">Proof type</label>
                                <select name="proof_type" class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface)] px-3 py-2 text-[13px]">
                                    <option value="design_draft">Design draft</option>
                                    <option value="final_proof">Final proof (approved)</option>
                                </select>
                                <label class="block text-[11px] font-semibold text-[var(--muted)]">Note <span class="font-normal">(optional)</span></label>
                                <input type="text" name="proof_note" class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface)] px-3 py-2 text-[13px]" placeholder="e.g. Revision 2">
                                <label class="flex cursor-pointer flex-col items-center gap-2 rounded-xl border-2 border-dashed border-violet-500/30 bg-violet-500/5 px-4 py-6 text-center">
                                    <input type="file" name="proof_file" accept=".jpg,.jpeg,.png,.gif,.webp,.pdf" required class="hidden" @change="proofName = $event.target.files[0]?.name || ''">
                                    <span class="text-2xl">📁</span>
                                    <span class="text-[12px] font-semibold text-[var(--text)]">Choose file</span>
                                    <span class="text-[11px] text-[var(--muted)]" x-show="proofName" x-text="proofName"></span>
                                </label>
                                <button type="submit" class="w-full rounded-xl bg-gradient-to-r from-violet-600 to-violet-500 py-2.5 text-[12px] font-bold text-white">Upload proof</button>
                            </form>
                        @endif
                    </div>
                </section>

                {{-- Timeline --}}
                <section class="overflow-hidden rounded-2xl border border-[var(--border)] bg-[var(--surface)] shadow-sm">
                    <div class="border-b border-[var(--border)] px-5 py-4">
                        <h2 class="text-[14px] font-bold text-[var(--text)]">Job timeline</h2>
                        <p class="text-[11px] text-[var(--muted)]">Latest first</p>
                    </div>
                    <div class="flex flex-wrap gap-2 border-b border-[var(--border)] px-4 py-3">
                        <button type="button" class="tl-chip rounded-full border border-[var(--border)] px-3 py-1 text-[11px] font-semibold text-[var(--muted)] ring-2 ring-violet-500/50 bg-violet-500/10" @click="filterTl('all', $event.target)">All</button>
                        <button type="button" class="tl-chip rounded-full border border-[var(--border)] px-3 py-1 text-[11px] font-semibold text-[var(--muted)]" @click="filterTl('status_change', $event.target)">Status</button>
                        <button type="button" class="tl-chip rounded-full border border-[var(--border)] px-3 py-1 text-[11px] font-semibold text-[var(--muted)]" @click="filterTl('file', $event.target)">Files</button>
                        <button type="button" class="tl-chip rounded-full border border-[var(--border)] px-3 py-1 text-[11px] font-semibold text-[var(--muted)]" @click="filterTl('note', $event.target)">Notes</button>
                    </div>
                    <div class="flowos-timeline-list flowos-timeline-list--scroll max-h-[480px] p-4">
                        @forelse ($timelineRows as $tl)
                            @php
                                $hasStatus = ! empty($tl->status_confirmed);
                                $et = (string) ($tl->entry_type ?? 'note');
                                $tlType = $hasStatus ? 'status_change' : $et;
                            @endphp
                            <div class="flowos-timeline-entry flowos-timeline-entry--row" data-tl-type="{{ $tlType }}">
                                <div class="flowos-timeline-entry__icon flex h-8 w-8 shrink-0 items-center justify-center rounded-full border border-violet-500/30 bg-violet-500/10 text-sm text-violet-200">{{ $hasStatus ? '↻' : ($et === 'file' ? '📎' : '✏️') }}</div>
                                <div class="flowos-timeline-entry__body">
                                    <div class="flowos-timeline-entry__meta flex flex-wrap items-center gap-2 text-[11px]">
                                        <span class="font-semibold text-[var(--text)]">{{ $tl->emp_name ?? '—' }}</span>
                                        <span>·</span>
                                        <span>{{ ! empty($tl->created_at) ? Carbon::parse($tl->created_at)->format('d M Y, h:i A') : '' }}</span>
                                        @if (! empty($tl->via))
                                            <span class="rounded bg-[var(--surface2)] px-1.5 py-0.5 text-[9px] font-bold uppercase">{{ $tl->via }}</span>
                                        @endif
                                    </div>
                                    @if (! empty($tl->update_text))
                                        <p class="flowos-timeline-entry__text mt-2 whitespace-pre-wrap leading-relaxed">{!! nl2br(e($tl->update_text)) !!}</p>
                                    @endif
                                    @if (! empty($tl->file_path) && ($tl->file_type ?? '') === 'image')
                                        <a href="{{ asset(ltrim((string) $tl->file_path, '/')) }}" target="_blank" class="mt-2 block overflow-hidden rounded-lg border border-[var(--border)]">
                                            <img src="{{ asset(ltrim((string) $tl->file_path, '/')) }}" alt="" class="max-h-40 w-full object-cover">
                                        </a>
                                    @elseif (! empty($tl->file_path))
                                        <a href="{{ asset(ltrim((string) $tl->file_path, '/')) }}" target="_blank" class="mt-2 flex items-center gap-2 rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2 text-[12px] font-semibold text-violet-300">📄 {{ $tl->file_name ?? 'File' }}</a>
                                    @endif
                                    @if ($hasStatus)
                                        <div class="mt-2 flex items-center gap-2 border-l-2 border-violet-500/50 bg-violet-500/5 py-2 pl-3 text-[12px]">
                                            <span class="font-bold text-violet-200">{{ $tl->status_confirmed }}</span>
                                            @if (($tl->status_confirmed ?? '') === 'On Hold' && ! empty($tl->on_hold_reason))
                                                <span class="text-[var(--muted)]">— {{ $tl->on_hold_reason }}</span>
                                            @endif
                                        </div>
                                    @endif
                                </div>
                            </div>
                        @empty
                            <p class="py-8 text-center text-[13px] text-[var(--muted)]">No timeline entries yet.</p>
                        @endforelse
                    </div>

                    @if ($canEdit)
                        <form method="post" action="{{ route('employee.jobs.cp.store', $jobId) }}" enctype="multipart/form-data" id="cpTimelineForm" class="space-y-3 border-t border-[var(--border)] p-5">
                            @csrf
                            <input type="hidden" name="action" value="add_timeline">
                            <textarea name="update_text" rows="3" class="w-full rounded-xl border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)]" placeholder="Add an update…"></textarea>
                            <label class="flex cursor-pointer items-center gap-2 rounded-lg border border-dashed border-violet-500/30 bg-[var(--surface2)] px-3 py-2 text-[12px] text-[var(--muted)]">
                                <input type="file" name="tl_file" class="text-[11px]" accept=".jpg,.jpeg,.png,.gif,.pdf,.doc,.docx">
                                <span>Attach file (max 10 MB)</span>
                            </label>
                            <div class="flex flex-wrap gap-2">
                                <select name="new_status" x-model="newStatus" class="min-w-[180px] flex-1 rounded-xl border border-[var(--border)] bg-[var(--surface2)] px-3 py-2 text-[13px]">
                                    <option value="">— Keep current status —</option>
                                    @foreach ($allowedStatuses as $st)
                                        <option value="{{ $st }}">{{ $st }}</option>
                                    @endforeach
                                </select>
                                <button type="submit" class="rounded-xl bg-gradient-to-r from-violet-600 to-violet-500 px-5 py-2 text-[12px] font-bold text-white">Add update</button>
                            </div>
                            <div x-show="showCheckout" x-cloak class="rounded-xl border border-violet-500/25 bg-violet-500/5 p-3">
                                <label class="flex items-start gap-2 text-[13px] font-semibold text-violet-200">
                                    <input type="checkbox" name="checkout_confirmed" value="1" class="mt-1 rounded border-[var(--border)]">
                                    <span>I confirm the print order is complete and packed for delivery</span>
                                </label>
                            </div>
                            <div x-show="showOnHold" x-cloak>
                                <label class="text-[11px] text-[var(--muted)]">On hold reason</label>
                                <select name="on_hold_reason" class="mt-1 w-full rounded-xl border border-[var(--border)] bg-[var(--surface2)] px-3 py-2 text-[13px]">
                                    <option value="">— Select —</option>
                                    <option value="Customer Approval">Customer approval</option>
                                    <option value="Stock/Parts">Stock / materials</option>
                                    <option value="Internal Delay">Internal delay</option>
                                    <option value="Other">Other</option>
                                </select>
                            </div>
                            <select name="phase_tag" class="w-full rounded-xl border border-[var(--border)] bg-[var(--surface2)] px-3 py-2 text-[13px]">
                                @foreach ($phaseTags as $val => $label)
                                    <option value="{{ $val }}" @selected((string) ($job->phase_tag ?? '') === (string) $val)>{{ $label }}</option>
                                @endforeach
                            </select>
                            <p class="text-[11px] text-[var(--muted)]">Change status, phase, or attach a file.</p>
                        </form>
                    @endif
                </section>

                @include('employee.jobs.partials.flowchat-embed')
            </div>

            {{-- Right column --}}
            <div class="space-y-6">
                <section class="overflow-hidden rounded-2xl border border-[var(--border)] bg-[var(--surface)] shadow-sm">
                    <div class="border-b border-[var(--border)] px-5 py-4">
                        <h2 class="text-[14px] font-bold text-[var(--text)]">Print order</h2>
                    </div>
                    <div class="space-y-2 p-5 text-[13px]">
                        @if ($printQuot)
                            <div class="flex justify-between gap-2 border-b border-[var(--border)]/60 py-2"><span class="text-[var(--muted)]">Product</span><span class="font-semibold text-[var(--text)]">{{ $productLabels[$printQuot->product_type ?? ''] ?? ucfirst((string) ($printQuot->product_type ?? '—')) }}</span></div>
                            <div class="flex justify-between gap-2 border-b border-[var(--border)]/60 py-2"><span class="text-[var(--muted)]">Quantity</span><span class="font-semibold">{{ number_format((int) ($printQuot->quantity ?? 0)) }} pcs</span></div>
                            <div class="flex justify-between gap-2 border-b border-[var(--border)]/60 py-2"><span class="text-[var(--muted)]">Size</span><span class="font-semibold">{{ $sizeLabels[$printQuot->size ?? ''] ?? ($printQuot->size ?? '—') }}</span></div>
                            <div class="flex justify-between gap-2 border-b border-[var(--border)]/60 py-2"><span class="text-[var(--muted)]">Board</span><span class="font-semibold">{{ $boardLabels[$printQuot->board_type ?? ''] ?? ($printQuot->board_type ?? '—') }}</span></div>
                            <div class="flex justify-between gap-2 border-b border-[var(--border)]/60 py-2"><span class="text-[var(--muted)]">Print</span><span class="font-semibold">{{ $printLabels[$printQuot->print_type ?? ''] ?? ($printQuot->print_type ?? '—') }}</span></div>
                            @if (! empty($printQuot->with_cover))
                                <div class="flex justify-between gap-2 py-2"><span class="text-[var(--muted)]">Cover</span><span class="font-semibold text-violet-300">✓ With cover</span></div>
                            @endif
                            <div class="flex justify-between gap-2 pt-2"><span class="text-[var(--muted)]">Total</span><span class="text-lg font-bold text-violet-200">₹{{ number_format((float) ($printQuot->grand_total ?? 0), 2) }}</span></div>
                            @if (! empty($printQuot->notes))
                                <p class="mt-2 rounded-lg bg-[var(--surface2)] p-3 text-[12px] text-[var(--muted)] whitespace-pre-wrap">{{ $printQuot->notes }}</p>
                            @endif
                        @else
                            <p class="text-[13px] text-[var(--muted)]">No quotation linked to this job yet.</p>
                        @endif
                    </div>
                </section>

                <section class="overflow-hidden rounded-2xl border border-[var(--border)] bg-[var(--surface)] shadow-sm">
                    <div class="border-b border-[var(--border)] px-5 py-4">
                        <h2 class="text-[14px] font-bold text-[var(--text)]">Job info</h2>
                    </div>
                    <div class="space-y-3 p-5 text-[13px]">
                        <div class="flex justify-between gap-2"><span class="text-[var(--muted)]">Job no.</span><span class="font-bold text-[var(--text)]">{{ $job->job_number }}</span></div>
                        <div class="flex justify-between gap-2"><span class="text-[var(--muted)]">Division</span><span class="rounded-full bg-violet-500/15 px-2 py-0.5 text-[10px] font-bold text-violet-200 ring-1 ring-violet-500/30">CP</span></div>
                        @if (! empty($job->service_type))
                            <div class="flex justify-between gap-2"><span class="text-[var(--muted)]">Service</span><span>{{ $job->service_type }}</span></div>
                        @endif
                        <div class="flex justify-between gap-2"><span class="text-[var(--muted)]">Status</span><span class="inline-flex rounded-full px-2.5 py-0.5 text-[10px] font-bold ring-1 {{ $statusBadge }}">{{ $job->status }}</span></div>
                        @if (! empty($job->assigned_name))
                            <div class="flex justify-between gap-2"><span class="text-[var(--muted)]">Assigned</span><span>{{ $job->assigned_name }}</span></div>
                        @endif
                        @if (! empty($job->description))
                            <p class="rounded-lg bg-[var(--surface2)] p-3 text-[12px] leading-relaxed text-[var(--muted)] whitespace-pre-wrap">{{ $job->description }}</p>
                        @endif
                    </div>
                </section>

                @if ($totalAmount > 0)
                    <section class="overflow-hidden rounded-2xl border border-[var(--border)] bg-[var(--surface)] shadow-sm">
                        <div class="border-b border-[var(--border)] px-5 py-4">
                            <h2 class="text-[14px] font-bold text-[var(--text)]">Payment</h2>
                        </div>
                        <div class="p-5">
                            @if (count($jobInvoices) === 0)
                                <div class="mb-4 rounded-lg border border-amber-500/35 bg-amber-500/10 p-3 text-[12px] text-amber-100">
                                    No billing invoice linked yet — totals may come from the job record only.
                                    @if ($canCpInvoice)
                                        <a href="{{ $cpInvoiceCreateUrl }}" class="mt-2 block font-semibold text-violet-300">Create CP invoice →</a>
                                    @endif
                                </div>
                            @endif
                            <div class="mb-2 flex justify-between text-[11px] font-bold">
                                <span class="text-emerald-400">₹{{ number_format($amountPaid, 0) }} paid</span>
                                @if ($balance > 0)
                                    <span class="text-red-300">₹{{ number_format($balance, 0) }} due</span>
                                @else
                                    <span class="text-emerald-400">Fully paid</span>
                                @endif
                            </div>
                            <div class="h-2 w-full overflow-hidden rounded-full bg-[var(--surface2)]">
                                <svg class="h-full w-full" viewBox="0 0 100 8" preserveAspectRatio="none" aria-hidden="true">
                                    <defs>
                                        <linearGradient id="cpPayBarGrad" x1="0" y1="0" x2="1" y2="0">
                                            <stop offset="0%" stop-color="#7c3aed" />
                                            <stop offset="100%" stop-color="#a78bfa" />
                                        </linearGradient>
                                    </defs>
                                    <rect x="0" y="0" width="{{ min(100, (int) $payPct) }}" height="8" rx="4" fill="url(#cpPayBarGrad)" />
                                </svg>
                            </div>
                            <p class="mt-1 text-[10px] text-[var(--muted)]">{{ $payPct }}% collected · Total ₹{{ number_format($totalAmount, 0) }}</p>
                            <div class="mt-4 flex flex-wrap gap-2">
                                @if (count($jobInvoices) > 0 && $balance > 0.01)
                                    <details class="min-w-[200px] flex-1">
                                        <summary class="cursor-pointer list-none rounded-xl bg-emerald-600 px-4 py-2 text-center text-[12px] font-bold text-white">Record payment</summary>
                                        <form method="post" action="{{ route('employee.jobs.cp.store', $jobId) }}" class="mt-3 space-y-2 rounded-xl border border-[var(--border)] bg-[var(--surface2)] p-3">
                                            @csrf
                                            <input type="hidden" name="action" value="record_payment_job">
                                            <label class="text-[10px] text-[var(--muted)]">Invoice</label>
                                            <select name="pay_invoice_id" required class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface)] px-2 py-2 text-[12px]">
                                                @foreach ($jobInvoices as $ji)
                                                    <option value="{{ (int) $ji['id'] }}">{{ $ji['invoice_number'] ?? $ji['id'] }} · Bal ₹{{ number_format((float) ($ji['balance'] ?? 0), 0) }}</option>
                                                @endforeach
                                            </select>
                                            <div class="grid grid-cols-2 gap-2">
                                                <div>
                                                    <label class="text-[10px] text-[var(--muted)]">Amount</label>
                                                    <input type="number" name="pay_amount" min="0.01" step="0.01" required class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface)] px-2 py-1.5 text-[12px]">
                                                </div>
                                                <div>
                                                    <label class="text-[10px] text-[var(--muted)]">Mode</label>
                                                    <select name="pay_mode" class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface)] px-2 py-1.5 text-[12px]">
                                                        <option value="cash">Cash</option>
                                                        <option value="gpay">GPay</option>
                                                        <option value="gpay_sir">GPay (Sir)</option>
                                                        <option value="neft">NEFT</option>
                                                        <option value="credit">Credit</option>
                                                        <option value="n_a">N/A</option>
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
                                    <a href="{{ $pdfUrl }}" target="_blank" class="rounded-xl border border-[var(--border)] px-3 py-2 text-[11px] font-semibold text-[var(--text)] no-underline hover:border-violet-500/35">PDF</a>
                                @endif
                                @if (! empty($shareUrl) && strlen($waNumber) >= 10 && $primaryInvoice)
                                    <a href="https://wa.me/{{ $waNumber }}?text={{ rawurlencode('Invoice '.($primaryInvoice['invoice_number'] ?? '').' — '.$shareUrl) }}" target="_blank" class="rounded-xl border border-emerald-500/35 px-3 py-2 text-[11px] font-semibold text-emerald-300 no-underline">WA invoice</a>
                                @endif
                            </div>
                            @if (count($paymentHistory) > 0)
                                <details class="mt-4">
                                    <summary class="cursor-pointer text-[11px] text-[var(--muted)]">Payment history ({{ count($paymentHistory) }})</summary>
                                    <ul class="mt-2 list-inside list-disc space-y-1 text-[11px] text-[var(--muted)]">
                                        @foreach (array_slice($paymentHistory, 0, 15) as $ph)
                                            <li>{{ ! empty($ph['created_at']) ? Carbon::parse($ph['created_at'])->format('d M Y') : '' }} — ₹{{ number_format((float) ($ph['amount'] ?? 0), 2) }} · {{ $ph['payment_mode'] ?? '' }}</li>
                                        @endforeach
                                    </ul>
                                </details>
                            @endif
                        </div>
                    </section>
                @endif

                <section class="overflow-hidden rounded-2xl border border-[var(--border)] bg-[var(--surface)] shadow-sm">
                    <div class="border-b border-[var(--border)] px-5 py-4">
                        <h2 class="text-[14px] font-bold text-[var(--text)]">Customer</h2>
                    </div>
                    <div class="space-y-3 p-5 text-[13px]">
                        <div>
                            <p class="text-[11px] text-[var(--muted)]">Name</p>
                            @if (! empty($crmCustomerUrl))
                                <a href="{{ $crmCustomerUrl }}" class="font-semibold text-violet-300 no-underline hover:underline">{{ $job->customer_name }}</a>
                            @else
                                <p class="font-semibold">{{ $job->customer_name }}</p>
                            @endif
                        </div>
                        @if (! empty($job->mobile))
                            <div>
                                <p class="text-[11px] text-[var(--muted)]">Mobile</p>
                                <a href="tel:{{ $job->mobile }}" class="font-semibold text-violet-300 no-underline">{{ $job->mobile }}</a>
                            </div>
                        @endif
                        <p class="text-[12px] text-[var(--muted)]">
                            <span class="font-semibold text-[var(--text)]">{{ $customerStats['segment'] }}</span>
                            · {{ $customerStats['count'] }} jobs
                            @if (! empty($customerStats['last_at']))
                                · Last {{ Carbon::parse($customerStats['last_at'])->format('d M Y') }}
                            @endif
                        </p>
                        @if (! empty($job->area))
                            <p class="text-[12px] text-[var(--muted)]">{{ $job->area }}</p>
                        @endif
                    </div>
                </section>

                <section class="overflow-hidden rounded-2xl border border-[var(--border)] bg-[var(--surface)] shadow-sm">
                    <div class="border-b border-[var(--border)] px-5 py-4">
                        <h2 class="text-[14px] font-bold text-[var(--text)]">Quick actions</h2>
                    </div>
                    <div class="grid grid-cols-2 gap-2 p-4">
                        <a href="{{ $flowchatHref }}" class="flex items-center justify-center gap-2 rounded-xl border border-violet-500/30 bg-violet-500/10 px-3 py-2.5 text-[11px] font-semibold text-violet-200 no-underline">FlowChat</a>
                        <a href="{{ $cpInvoiceCreateUrl }}" class="flex items-center justify-center gap-2 rounded-xl border border-violet-500/30 bg-violet-500/10 px-3 py-2.5 text-[11px] font-semibold text-violet-200 no-underline">CP invoice</a>
                        @if ($role === 'employee' && $canEdit)
                            <a href="{{ $employeeEditUrl }}" class="flex items-center justify-center gap-2 rounded-xl border border-sky-500/30 bg-sky-500/10 px-3 py-2.5 text-[11px] font-semibold text-sky-200 no-underline">Edit job</a>
                        @endif
                        <a href="{{ $newJobUrl }}" class="flex items-center justify-center gap-2 rounded-xl border border-[var(--border)] px-3 py-2.5 text-[11px] font-semibold text-[var(--text)] no-underline">New job</a>
                    </div>
                </section>
            </div>
        </div>

        {{-- Mobile sticky --}}
        <div class="fixed bottom-0 left-0 right-0 z-[100] flex flex-wrap gap-2 border-t border-[var(--border)] bg-[var(--surface2)]/95 p-2 pb-[max(0.5rem,env(safe-area-inset-bottom))] backdrop-blur lg:hidden">
            @if (! empty($job->mobile))
                <a href="tel:{{ $job->mobile }}" class="flex flex-1 min-w-[30%] flex-col items-center gap-1 rounded-xl bg-amber-500/15 py-2 text-[10px] font-bold text-amber-200">📞 Call</a>
            @endif
            @if ($waHref !== '')
                <a href="{{ $waHref }}" target="_blank" class="flex flex-1 min-w-[30%] flex-col items-center gap-1 rounded-xl bg-emerald-500/15 py-2 text-[10px] font-bold text-emerald-300">WA</a>
            @endif
            <a href="{{ $flowchatHref }}" class="flex flex-1 min-w-[30%] flex-col items-center gap-1 rounded-xl bg-violet-500/15 py-2 text-[10px] font-bold text-violet-200">Chat</a>
            @if ($canEdit)
                <button type="submit" form="cpTimelineForm" class="flex flex-1 min-w-[30%] flex-col items-center gap-1 rounded-xl bg-emerald-600/30 py-2 text-[10px] font-bold text-emerald-100">Update</button>
            @endif
        </div>
    </div>
@endsection
