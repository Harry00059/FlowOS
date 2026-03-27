@extends('layouts.public')

@section('title', ($inv['invoice_number'] ?? 'Invoice').' — '.($cs['company_name'] ?? 'SST Ventures'))

@section('content')
    @php
        $chromeTw = \App\Support\InvoicePresentation::paymentStatusChromeTw((string) ($inv['payment_status'] ?? 'pending'), false);
        $divTw = \App\Support\InvoicePresentation::divisionTextTw($inv['short_code'] ?? null, false);
    @endphp
    <div
        class="mx-auto max-w-3xl px-4 py-6 sm:px-6"
        x-data="{ autoPrint: @js($autoPrint) }"
        x-init="if (autoPrint) { setTimeout(() => window.print(), 400) }"
    >
        {{-- Share bar (hidden when printing) --}}
        <div class="mb-5 flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-[var(--border)] bg-[var(--surface)] px-5 py-4 shadow-[var(--shadow-1)] print:hidden">
            <p class="text-[14px] font-bold text-[var(--text)]">
                {{ $cs['company_name'] ?? 'Company' }} — Invoice {{ $inv['invoice_number'] ?? '' }}
            </p>
            <div class="flex flex-wrap items-center gap-2">
                <a
                    href="{{ $pdfUrl }}"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="inline-flex items-center gap-2 rounded-xl bg-[#25D366] px-4 py-2.5 text-[13px] font-bold text-white no-underline shadow-sm transition hover:bg-[#1ebe5d]"
                >
                    Download PDF
                </a>
                <button
                    type="button"
                    class="inline-flex items-center gap-2 rounded-xl border border-[var(--border)] bg-[var(--surface2)] px-4 py-2.5 text-[13px] font-bold text-[var(--text)] transition hover:bg-[var(--surface)]"
                    @click="window.print()"
                >
                    Print
                </button>
            </div>
        </div>

        {{-- Document --}}
        <article class="overflow-hidden rounded-2xl border border-[var(--border)] bg-white shadow-[var(--shadow-2)] print:rounded-none print:border-0 print:shadow-none">
            <div class="grid gap-6 border-b border-slate-100 p-6 sm:grid-cols-2 sm:p-8">
                <div class="min-w-0">
                    @if ($brandLogoUrl !== '')
                        <img
                            src="{{ $brandLogoUrl }}"
                            alt=""
                            class="mb-3 h-11 w-auto max-w-[180px] object-contain object-left"
                        />
                    @endif
                    <h1 class="text-xl font-extrabold tracking-tight text-slate-900">{{ $cs['company_name'] ?? '' }}</h1>
                    <p class="mt-1 text-[11px] font-bold uppercase tracking-[0.1em] {{ $divTw }}">
                        {{ $inv['division_name'] ?? '' }}
                    </p>
                    <div class="mt-3 text-[13px] leading-relaxed text-slate-600">
                        {!! nl2br(e($cs['address'] ?? '')) !!}<br>
                        <span class="text-slate-800">{{ $cs['email'] ?? '' }}</span>
                        <span class="text-slate-400"> · </span>
                        <span class="text-slate-800">{{ $cs['phone'] ?? '' }}</span>
                        @if ((float) ($inv['gst_amount'] ?? 0) > 0)
                            <br>
                            <strong class="text-slate-800">GSTIN: {{ $cs['gstin'] ?? '' }}</strong>
                        @endif
                    </div>
                </div>
                <div class="text-left sm:text-right">
                    <p class="text-[10px] font-bold uppercase tracking-[0.14em] text-slate-400">
                        {{ (float) ($inv['gst_amount'] ?? 0) > 0 ? 'Tax Invoice' : 'Invoice' }}
                    </p>
                    <p class="mt-1 break-words font-mono text-2xl font-extrabold text-slate-900">{{ $inv['invoice_number'] ?? '' }}</p>
                    <p class="mt-2 text-[13px] text-slate-500">Date: {{ $createdAt->format('d M Y') }}</p>
                    @if (! empty($inv['job_number']))
                        <p class="mt-1 text-[13px] text-slate-500">Job: {{ $inv['job_number'] }}</p>
                    @endif
                    <span class="mt-4 inline-flex rounded-full px-3 py-1.5 text-[11px] font-bold uppercase tracking-wide {{ $chromeTw['statusPill'] }}">
                        {{ $psLabel }}
                    </span>
                </div>
            </div>

            <div class="grid gap-0 border-b border-slate-100 sm:grid-cols-2">
                <div class="border-b border-slate-100 bg-slate-50/80 p-6 sm:border-b-0 sm:border-r sm:p-8">
                    <p class="text-[10px] font-bold uppercase tracking-[0.12em] text-slate-400">Bill To</p>
                    <p class="mt-2 text-[15px] font-bold text-slate-900">{{ $inv['customer_name'] ?? '' }}</p>
                    <div class="mt-2 space-y-0.5 text-[13px] text-slate-600">
                        @if (! empty($inv['mobile']))
                            <p>{{ $inv['mobile'] }}</p>
                        @endif
                        @if (! empty($inv['mobile2']))
                            <p>{{ $inv['mobile2'] }}</p>
                        @endif
                        @if (! empty($inv['customer_email']))
                            <p>{{ $inv['customer_email'] }}</p>
                        @endif
                        @if (! empty($inv['area']))
                            <p>{{ $inv['area'] }}</p>
                        @endif
                        @if (! empty($inv['address']))
                            <p>{{ $inv['address'] }}</p>
                        @endif
                    </div>
                </div>
                <div class="bg-white p-6 sm:p-8">
                    <p class="text-[10px] font-bold uppercase tracking-[0.12em] text-slate-400">Payment Details</p>
                    <div class="mt-2 text-[13px] leading-relaxed text-slate-600">
                        <p><span class="font-medium text-slate-800">Mode:</span> {{ $paymentModeLbl }}</p>
                        <p class="mt-1"><span class="font-medium text-slate-800">Created by:</span> {{ $inv['created_by_name'] ?? '—' }}</p>
                        @if (! empty($inv['notes']))
                            <p class="mt-2 text-[12px] italic text-slate-700">{{ $inv['notes'] }}</p>
                        @endif
                    </div>
                </div>
            </div>

            <div class="px-6 py-6 sm:px-8">
                <p class="mb-4 text-[10px] font-bold uppercase tracking-[0.12em] text-slate-400">Items &amp; Services</p>
                <div class="-mx-2 overflow-x-auto sm:mx-0">
                    <table class="w-full min-w-[520px] border-collapse text-left text-[13px]">
                        <thead>
                            <tr class="border-b-2 border-slate-200 bg-slate-50">
                                <th class="px-2 py-3 text-[10px] font-bold uppercase tracking-wide text-slate-500">S.No.</th>
                                <th class="px-2 py-3 text-[10px] font-bold uppercase tracking-wide text-slate-500">Description</th>
                                <th class="px-2 py-3 text-center text-[10px] font-bold uppercase tracking-wide text-slate-500">Qty</th>
                                <th class="px-2 py-3 text-right text-[10px] font-bold uppercase tracking-wide text-slate-500">Rate</th>
                                <th class="px-2 py-3 text-right text-[10px] font-bold uppercase tracking-wide text-slate-500">Amount</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($items as $item)
                                <tr class="border-b border-slate-100">
                                    <td class="px-2 py-3 text-[12px] text-slate-400">{{ $loop->iteration }}</td>
                                    <td class="px-2 py-3 font-medium text-slate-800">{{ $item['item_name'] ?? '' }}</td>
                                    <td class="px-2 py-3 text-center tabular-nums text-slate-800">{{ (int) ($item['qty'] ?? 0) }}</td>
                                    <td class="px-2 py-3 text-right tabular-nums text-slate-800">{{ \App\Support\InvoicePresentation::money($item['selling_price'] ?? 0) }}</td>
                                    <td class="px-2 py-3 text-right font-semibold tabular-nums text-slate-900">{{ \App\Support\InvoicePresentation::money($item['total'] ?? 0) }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="px-2 py-10 text-center text-[13px] text-slate-400">No items</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="border-t border-slate-100 px-6 py-4 sm:px-8">
                <div class="ml-auto max-w-sm space-y-2">
                    <div class="flex justify-between text-[13px] text-slate-600">
                        <span>Subtotal</span>
                        <span class="tabular-nums font-semibold text-slate-900">{{ \App\Support\InvoicePresentation::money($inv['subtotal'] ?? 0) }}</span>
                    </div>
                    @if ((float) ($inv['gst_amount'] ?? 0) > 0)
                        <div class="flex justify-between text-[13px] text-amber-700">
                            <span>GST</span>
                            <span class="tabular-nums font-semibold">{{ \App\Support\InvoicePresentation::money($inv['gst_amount'] ?? 0) }}</span>
                        </div>
                    @endif
                    <div class="flex justify-between border-t-2 border-slate-200 pt-3 text-lg font-extrabold text-slate-900">
                        <span>Total</span>
                        <span class="tabular-nums text-emerald-700">{{ \App\Support\InvoicePresentation::money($inv['final_total'] ?? 0) }}</span>
                    </div>
                </div>
            </div>

            @if (! empty($payments))
                <div class="border-t border-emerald-100 bg-emerald-50/80 px-6 py-4 sm:px-8">
                    <p class="mb-3 text-[10px] font-bold uppercase tracking-[0.12em] text-emerald-800">Payments Received</p>
                    <div class="space-y-2">
                        @foreach ($payments as $p)
                            <div class="flex flex-wrap items-center justify-between gap-2 text-[13px] text-slate-700">
                                <span>
                                    @if (! empty($p['created_at']))
                                        {{ \Illuminate\Support\Carbon::parse($p['created_at'])->format('d M Y') }}
                                    @else
                                        —
                                    @endif
                                    · {{ \App\Support\InvoicePresentation::PAYMENT_MODE_LABELS[$p['payment_mode'] ?? ''] ?? ucfirst((string) ($p['payment_mode'] ?? '')) }}
                                    · {{ ucfirst((string) ($p['payment_type'] ?? '')) }}
                                </span>
                                <span class="font-bold tabular-nums text-slate-900">{{ \App\Support\InvoicePresentation::money($p['amount'] ?? 0) }}</span>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            <div class="mx-6 mb-6 flex flex-col gap-3 rounded-xl border px-5 py-4 sm:flex-row sm:items-center sm:justify-between {{ $chromeTw['balanceCard'] }}">
                <div>
                    <p class="text-[14px] font-bold {{ $chromeTw['balanceLabel'] }}">{{ $balanceLabel }}</p>
                    @if ((float) ($inv['amount_paid'] ?? 0) > 0)
                        <p class="mt-1 text-[12px] text-slate-600">
                            Paid: {{ \App\Support\InvoicePresentation::money($inv['amount_paid'] ?? 0) }}
                        </p>
                    @endif
                </div>
                <p class="text-2xl font-extrabold tabular-nums {{ $chromeTw['balanceAmount'] }}">{{ $balanceAmountDisplay }}</p>
            </div>

            <footer class="border-t border-slate-100 px-6 py-6 text-center sm:px-8">
                <p class="text-[13px] font-semibold text-slate-700">{{ $cs['invoice_footer'] ?? '' }}</p>
                <div class="mt-4 text-[10px] font-semibold uppercase tracking-wide text-slate-400">
                    Powered by FlowOS
                </div>
                <p class="mt-1 text-[12px] font-semibold text-slate-500">{{ $cs['company_name'] ?? '' }}</p>
            </footer>
        </article>
    </div>
@endsection
