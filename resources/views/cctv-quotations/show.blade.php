@extends('layouts.shell', [
    'mobileNavActive' => $mobileNavActive,
])

@section('title', ($q->estimate_no ?? 'Quotation').' — SST Ventures OS')

@php
    $money = static fn ($n): string => '₹'.number_format((float) $n, 2);
    $statusCfg = [
        'pending' => ['color' => '#F59E0B', 'bg' => '#FEF3C7', 'label' => '⏳ Pending', 'tw' => 'border-amber-500/40 bg-amber-500/15 text-amber-300'],
        'approved' => ['color' => '#10B981', 'bg' => '#D1FAE5', 'label' => '✅ Approved', 'tw' => 'border-emerald-500/40 bg-emerald-500/15 text-emerald-300'],
        'cancelled' => ['color' => '#EF4444', 'bg' => '#FEE2E2', 'label' => '❌ Cancelled', 'tw' => 'border-red-500/40 bg-red-500/15 text-red-300'],
        'converted' => ['color' => '#7C3AED', 'bg' => '#EDE9FE', 'label' => '🔄 Converted', 'tw' => 'border-violet-500/40 bg-violet-500/15 text-violet-200'],
    ];
    $st = strtolower((string) ($q->status ?? 'pending'));
    $sc = $statusCfg[$st] ?? $statusCfg['pending'];
    $d = preg_replace('/\D/', '', (string) ($q->customer_mobile ?? ''));
    if (strlen($d) === 10) {
        $d = '91'.$d;
    }
    $waMsg = 'Your CCTV quotation '.($q->estimate_no ?? '').' from '.$companyNameForWa.'. Total '.$money($q->total_selling).' · Margin '.number_format((float) $q->margin_pct, 1)."%\n\nView / Download: ".$shareUrl;
    $waHref = strlen($d) >= 10 ? 'https://wa.me/'.$d.'?text='.rawurlencode($waMsg) : null;
@endphp

@section('content')
    <div class="space-y-6 print:space-y-4">
        @include('admin.partials.breadcrumb', [
            'breadcrumbRootUrl' => $breadcrumbRoot,
            'breadcrumbRootLabel' => 'Home',
            'segments' => [
                ['label' => 'CCTV quotations', 'url' => route('cctv-quotations.index')],
                ['label' => $q->estimate_no ?? 'Quotation'],
            ],
        ])

        <div class="flex flex-wrap items-center gap-2 print:hidden">
            <a
                href="{{ route('cctv-quotations.index') }}"
                class="inline-flex items-center gap-2 rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-4 py-2 text-[12px] font-bold text-[var(--text)] no-underline hover:border-[var(--accent-border)]"
            >
                ← All quotations
            </a>
            <button
                type="button"
                class="inline-flex items-center gap-2 rounded-lg bg-gradient-to-r from-[#FFEE32] to-amber-600 px-4 py-2 text-[12px] font-bold text-neutral-900 shadow-sm hover:brightness-105"
                onclick="window.print()"
            >
                Print
            </button>
            @if ($waHref)
                <a
                    href="{{ $waHref }}"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="inline-flex items-center gap-2 rounded-lg bg-[#25D366] px-4 py-2 text-[12px] font-bold text-white no-underline hover:bg-[#1ebe5d]"
                >
                    Send PDF via WhatsApp
                </a>
            @endif
            <a
                href="{{ $invoiceCreateUrl }}"
                class="inline-flex items-center gap-2 rounded-lg border border-emerald-500/40 bg-emerald-500/10 px-4 py-2 text-[12px] font-bold text-emerald-200 no-underline hover:bg-emerald-500/20"
            >
                Create invoice
            </a>
            @if ($isNew)
                <span class="inline-flex items-center rounded-full bg-emerald-500/90 px-3 py-1 text-[11px] font-bold text-white">Saved!</span>
            @endif
        </div>

        @if (session('status'))
            <div class="rounded-xl border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-[13px] text-emerald-100 print:hidden" role="status">
                {{ session('status') }}
            </div>
        @endif

        <div class="rounded-2xl border border-emerald-500/25 bg-emerald-500/5 p-5 print:hidden">
            <h2 class="text-[11px] font-bold uppercase tracking-wider text-emerald-200/90">Customer share link</h2>
            <p class="mt-1 text-[12px] text-[var(--muted)]">No login required — send for print or PDF.</p>
            <div class="mt-3 flex flex-col gap-2 sm:flex-row sm:items-center">
                <input
                    type="text"
                    readonly
                    id="cctvShareUrl"
                    value="{{ $shareUrl }}"
                    class="min-w-0 flex-1 rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2 font-mono text-[12px] text-[var(--text)]"
                >
                <div class="flex flex-wrap gap-2">
                    <button
                        type="button"
                        class="rounded-lg border border-emerald-500/40 bg-emerald-500/15 px-4 py-2 text-[12px] font-semibold text-emerald-100 hover:bg-emerald-500/25"
                        onclick="navigator.clipboard.writeText(document.getElementById('cctvShareUrl').value)"
                    >
                        Copy
                    </button>
                    <a
                        href="{{ $shareUrl }}"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-4 py-2 text-[12px] font-semibold text-[var(--accent)] no-underline hover:border-[var(--accent-border)]"
                    >
                        Open
                    </a>
                </div>
            </div>
        </div>

        <div class="overflow-hidden rounded-2xl border border-[var(--border)] border-t-[3px] border-t-[#FFEE32] bg-[var(--surface)]">
            <div class="border-b border-[var(--border)] px-6 py-6 sm:px-8">
                <div class="text-[18px] font-extrabold text-[var(--text)]">{{ $companyNameForWa }}</div>
                <div class="mt-1 text-[11px] font-bold uppercase tracking-wide text-[#FFEE32]">CCTV · IT Service · GC Division</div>
                <div class="mt-1 text-[12px] text-[var(--muted)]">Quotation · {{ $q->estimate_no }}</div>
                @if (! empty($q->created_by_name))
                    <p class="mt-2 text-[12px] text-[var(--muted)]">Prepared by {{ $q->created_by_name }}</p>
                @endif
                <span class="mt-3 inline-block rounded-full border px-3 py-1 text-[11px] font-bold {{ $sc['tw'] ?? 'border-gray-600 bg-gray-800 text-gray-300' }}">
                    {{ $sc['label'] }}
                </span>
            </div>

            <div class="border-b border-[var(--border)] px-6 py-5 sm:px-8">
                <div class="text-[10px] font-bold uppercase tracking-wider text-[var(--muted)]">Customer</div>
                <div class="mt-2 text-[15px] font-semibold text-[var(--text)]">
                    @if (! empty($q->customer_id))
                        <a href="{{ route('crm.customers.show', $q->customer_id) }}" class="text-inherit no-underline hover:text-violet-300">
                            {{ $q->customer_name ?? '—' }}
                        </a>
                    @else
                        {{ $q->customer_name ?? '—' }}
                    @endif
                </div>
                <div class="mt-1 text-[13px] text-[var(--muted)]">
                    {{ $q->customer_mobile ?? '' }}
                    @if (! empty($q->customer_area))
                        @if (! empty($q->customer_mobile)) · @endif{{ $q->customer_area }}
                    @endif
                </div>
                @if (! empty($q->job_number))
                    <p class="mt-3 text-[12px] text-[var(--muted)]">
                        Job: {{ $q->job_number }} @if (! empty($q->service_type)) — {{ $q->service_type }} @endif
                    </p>
                @endif
            </div>

            <div class="px-6 py-5 sm:px-8">
                <div class="text-[10px] font-bold uppercase tracking-wider text-[var(--muted)]">Items</div>
                <div class="mt-3 flowos-data-table__scroll">
                    <table class="min-w-full text-left text-[13px]">
                        <thead class="border-b border-[var(--border)] text-[10px] font-bold uppercase tracking-wider text-[var(--muted)]">
                            <tr>
                                <th class="py-2 pr-3">Description</th>
                                <th class="py-2 pr-3">Type</th>
                                <th class="py-2 pr-3 text-right">Qty</th>
                                <th class="py-2 pr-3 text-right">Cost</th>
                                <th class="py-2 pr-3 text-right">Selling</th>
                                <th class="py-2 text-right">Total</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($items as $line)
                                @php
                                    $lineAmt = (float) $line->qty * (float) $line->selling_price;
                                @endphp
                                <tr class="border-b border-[var(--border)]/60">
                                    <td class="py-2.5 pr-3 align-top">{{ $line->description }}</td>
                                    <td class="py-2.5 pr-3 align-top">{{ ucfirst((string) ($line->item_type ?? 'equipment')) }}</td>
                                    <td class="py-2.5 pr-3 text-right align-top">{{ $line->qty }}</td>
                                    <td class="py-2.5 pr-3 text-right align-top">{{ $money($line->cost) }}</td>
                                    <td class="py-2.5 pr-3 text-right align-top">{{ $money($line->selling_price) }}</td>
                                    <td class="py-2.5 text-right font-semibold align-top">{{ $money($lineAmt) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="flex justify-end border-t border-[var(--border)] px-6 py-5 sm:px-8">
                <table class="w-full max-w-[260px] text-[13px]">
                    <tr>
                        <td class="py-1 text-[var(--muted)]">Total cost</td>
                        <td class="py-1 text-right font-semibold">{{ $money($q->total_cost) }}</td>
                    </tr>
                    <tr>
                        <td class="py-1 text-[var(--muted)]">Total selling</td>
                        <td class="py-1 text-right font-semibold">{{ $money($q->total_selling) }}</td>
                    </tr>
                    <tr>
                        <td class="py-1 text-[var(--muted)]">Margin ({{ $q->margin_pct }}%)</td>
                        <td class="py-1 text-right font-semibold text-emerald-400">{{ $money($q->margin_amount) }}</td>
                    </tr>
                    <tr>
                        <td class="border-t border-[var(--border)] py-2 pt-3 text-[16px] font-extrabold text-[#FFEE32]">Grand total</td>
                        <td class="border-t border-[var(--border)] py-2 pt-3 text-right text-[16px] font-extrabold text-[#FFEE32]">{{ $money($q->total_selling) }}</td>
                    </tr>
                    <tr>
                        <td class="py-1 text-[var(--muted)]">Advance</td>
                        <td class="py-1 text-right font-semibold text-emerald-400">{{ $money($q->advance) }}</td>
                    </tr>
                    <tr>
                        <td class="py-1 text-[var(--muted)]">Balance due</td>
                        <td class="py-1 text-right font-bold text-amber-400">{{ $money($q->balance) }}</td>
                    </tr>
                </table>
            </div>

            @if (! empty($q->valid_until))
                <p class="border-t border-[var(--border)] px-6 py-3 text-[12px] text-[var(--muted)] sm:px-8">
                    Valid until <strong class="text-[var(--text)]">{{ \Illuminate\Support\Carbon::parse($q->valid_until)->format('M j, Y') }}</strong>
                </p>
            @endif

            @if (! empty($q->notes))
                <div class="border-t border-[var(--border)] px-6 py-5 sm:px-8">
                    <div class="text-[10px] font-bold uppercase tracking-wider text-[var(--muted)]">Notes</div>
                    <p class="mt-2 whitespace-pre-wrap text-[14px] text-[var(--text)]">{{ $q->notes }}</p>
                </div>
            @endif
        </div>
    </div>
@endsection
