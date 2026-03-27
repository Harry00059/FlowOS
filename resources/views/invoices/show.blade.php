@extends('layouts.shell', [
    'mobileNavActive' => $mobileNavActive,
])

@section('title', ($inv['invoice_number'] ?? 'Invoice').' — SST Ventures OS')

@section('content')
    @php
        $chromeTw = \App\Support\InvoicePresentation::paymentStatusChromeTw((string) ($inv['payment_status'] ?? 'pending'), true);
        $divTw = \App\Support\InvoicePresentation::divisionTextTw($inv['short_code'] ?? null, true);
    @endphp
    <div class="space-y-6 print:space-y-4">
        @if (session('success'))
            <div class="rounded-lg border border-emerald-500/40 bg-emerald-500/10 px-4 py-3 text-[13px] text-emerald-100 print:hidden" role="status">
                ✓ {{ session('success') }}
            </div>
        @endif

        @include('admin.partials.breadcrumb', [
            'breadcrumbRootUrl' => $breadcrumbRootUrl,
            'breadcrumbRootLabel' => $breadcrumbRootLabel,
            'segments' => [
                ['label' => 'Invoices', 'url' => route('invoices.index')],
                ['label' => $inv['invoice_number'] ?? 'Invoice'],
            ],
        ])

        {{-- Action bar --}}
        <div
            class="flex flex-wrap items-center gap-2 rounded-2xl border border-[var(--border)] bg-[var(--surface2)]/80 px-3 py-3 shadow-sm backdrop-blur-sm print:hidden sm:px-4"
        >
            <a
                href="{{ route('invoices.index') }}"
                class="inline-flex items-center gap-2 rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3 py-2 text-[12px] font-bold text-[var(--text)] no-underline transition hover:border-[var(--accent-border)]"
            >
                ← All invoices
            </a>
            <a
                href="{{ $pdfUrl }}"
                target="_blank"
                rel="noopener noreferrer"
                class="inline-flex items-center gap-2 rounded-xl bg-gradient-to-r from-[var(--accent-secondary)] to-amber-600 px-3 py-2 text-[12px] font-bold text-neutral-900 shadow-sm no-underline hover:brightness-105"
            >
                Print / PDF
            </a>
            @if ($waUrl)
                <a
                    href="{{ $waUrl }}"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="inline-flex items-center gap-2 rounded-xl bg-[#25D366] px-3 py-2 text-[12px] font-bold text-white no-underline hover:bg-[#1ebe5d]"
                >
                    WhatsApp
                </a>
            @endif
            @if ($jobUrl && $jobNumber)
                <a
                    href="{{ $jobUrl }}"
                    class="inline-flex items-center gap-2 rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3 py-2 text-[12px] font-bold text-[var(--accent)] no-underline hover:border-[var(--accent-border)]"
                >
                    Job {{ $jobNumber }}
                </a>
            @endif
            @if ($isNew)
                <span class="inline-flex items-center rounded-full bg-emerald-500/90 px-3 py-1 text-[11px] font-bold text-white">
                    Invoice saved
                </span>
            @endif
        </div>

        {{-- Document card --}}
        <article
            class="overflow-hidden rounded-2xl border border-[var(--border)] bg-[var(--bg)] shadow-[0_1px_0_rgba(255,255,255,0.04)_inset]"
        >
            <div class="border-b border-[var(--border)] bg-gradient-to-br from-[var(--surface2)] to-[var(--bg)] px-4 py-6 sm:px-8 sm:py-8">
                <div class="flex flex-col gap-8 lg:flex-row lg:items-start lg:justify-between">
                    <div class="min-w-0 flex-1">
                        @if ($brandLogoUrl !== '')
                            <img
                                src="{{ $brandLogoUrl }}"
                                alt=""
                                class="mb-4 h-10 w-auto max-w-[200px] object-contain object-left sm:h-12"
                            />
                        @endif
                        <h2 class="text-xl font-extrabold tracking-tight text-[var(--text)] sm:text-2xl">
                            {{ $cs['company_name'] ?? 'Company' }}
                        </h2>
                        <p class="mt-1 text-[11px] font-bold uppercase tracking-[0.12em] sm:text-[12px] {{ $divTw }}">
                            {{ $inv['division_name'] ?? '' }}
                        </p>
                        <div class="mt-4 max-w-md text-[13px] leading-relaxed text-[var(--muted)]">
                            {!! nl2br(e($cs['address'] ?? '')) !!}<br>
                            <span class="text-[var(--text)]">{{ $cs['email'] ?? '' }}</span>
                            <span class="text-[var(--muted)]"> · </span>
                            <span class="text-[var(--text)]">{{ $cs['phone'] ?? '' }}</span>
                            @if ((float) ($inv['gst_amount'] ?? 0) > 0)
                                <br>
                                <strong class="font-semibold text-[var(--text)]">GSTIN: {{ $cs['gstin'] ?? '' }}</strong>
                            @endif
                        </div>
                    </div>
                    <div class="w-full shrink-0 text-left lg:max-w-sm lg:text-right">
                        <p class="text-[10px] font-bold uppercase tracking-[0.14em] text-[var(--muted)]">
                            {{ (float) ($inv['gst_amount'] ?? 0) > 0 ? 'Tax Invoice' : 'Invoice' }}
                        </p>
                        <p class="mt-1 break-words font-mono text-2xl font-extrabold text-[var(--accent)] sm:text-3xl">
                            {{ $inv['invoice_number'] ?? '' }}
                        </p>
                        <p class="mt-2 text-[13px] text-[var(--muted)]">Date: {{ $createdAt }}</p>
                        @if (! empty($jobNumber))
                            <p class="mt-1 text-[13px] text-[var(--muted)]">Job: {{ $jobNumber }}</p>
                        @endif
                        <span class="mt-4 inline-flex rounded-full px-3 py-1.5 text-[12px] font-bold {{ $chromeTw['statusPill'] }}">
                            {{ $psLabel }}
                        </span>
                    </div>
                </div>
            </div>

            <div class="grid gap-0 border-b border-[var(--border)] sm:grid-cols-2">
                <div class="border-b border-[var(--border)] bg-[var(--surface2)]/50 px-4 py-5 sm:border-b-0 sm:border-r sm:px-8 sm:py-6">
                    <p class="text-[10px] font-bold uppercase tracking-[0.12em] text-[var(--muted)]">Bill To</p>
                    <p class="mt-2 text-[13px] font-bold text-[var(--text)]">{{ $inv['customer_name'] ?? '' }}</p>
                    <div class="mt-2 space-y-1 text-[13px] leading-relaxed text-[var(--muted)]">
                        @if (! empty($inv['mobile']))
                            <p>
                                <a href="tel:{{ $inv['mobile'] }}" class="font-medium text-[var(--accent)] no-underline hover:underline">{{ $inv['mobile'] }}</a>
                            </p>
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
                <div class="bg-[var(--surface2)]/30 px-4 py-5 sm:px-8 sm:py-6">
                    <p class="text-[10px] font-bold uppercase tracking-[0.12em] text-[var(--muted)]">Payment Details</p>
                    <div class="mt-2 text-[13px] leading-relaxed text-[var(--muted)]">
                        <p><span class="text-[var(--text)]">Mode:</span> {{ $paymentModeLbl }}</p>
                        <p class="mt-1"><span class="text-[var(--text)]">Created by:</span> {{ $inv['created_by_name'] ?? '—' }}</p>
                        @if (! empty($inv['notes']))
                            <p class="mt-2 text-[12px] italic text-[var(--text)]">{{ $inv['notes'] }}</p>
                        @endif
                    </div>
                </div>
            </div>

            <div class="px-4 py-6 sm:px-8">
                <p class="mb-4 text-[10px] font-bold uppercase tracking-[0.12em] text-[var(--muted)]">Items &amp; Services</p>
                <div class="-mx-4 flowos-data-table__scroll sm:mx-0">
                    <table class="w-full min-w-[520px] border-collapse text-left text-[13px]">
                        <thead>
                            <tr class="border-b-2 border-[var(--border)] bg-[var(--surface2)]/80">
                                <th class="whitespace-nowrap px-3 py-3 text-[10px] font-bold uppercase tracking-wide text-[var(--muted)]">S.No.</th>
                                <th class="px-3 py-3 text-[10px] font-bold uppercase tracking-wide text-[var(--muted)]">Description</th>
                                <th class="whitespace-nowrap px-3 py-3 text-center text-[10px] font-bold uppercase tracking-wide text-[var(--muted)]">Qty</th>
                                <th class="whitespace-nowrap px-3 py-3 text-right text-[10px] font-bold uppercase tracking-wide text-[var(--muted)]">Rate</th>
                                <th class="whitespace-nowrap px-3 py-3 text-right text-[10px] font-bold uppercase tracking-wide text-[var(--muted)]">Amount</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($items as $item)
                                <tr class="border-b border-[var(--border)]/60 odd:bg-transparent even:bg-[var(--surface2)]/40">
                                    <td class="px-3 py-3 text-[12px] text-[var(--muted)]">{{ $loop->iteration }}</td>
                                    <td class="px-3 py-3 font-medium text-[var(--text)]">{{ $item['item_name'] ?? '' }}</td>
                                    <td class="px-3 py-3 text-center tabular-nums text-[var(--text)]">{{ (int) ($item['qty'] ?? 0) }}</td>
                                    <td class="px-3 py-3 text-right tabular-nums text-[var(--text)]">{{ \App\Support\InvoicePresentation::money($item['selling_price'] ?? 0) }}</td>
                                    <td class="px-3 py-3 text-right font-semibold tabular-nums text-[var(--text)]">{{ \App\Support\InvoicePresentation::money($item['total'] ?? 0) }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="px-3 py-10 text-center text-[13px] text-[var(--muted)]">No invoice lines.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="border-t border-[var(--border)] px-4 py-6 sm:px-8">
                <div class="ml-auto max-w-md space-y-2">
                    <div class="flex justify-between gap-4 text-[13px]">
                        <span class="text-[var(--muted)]">Subtotal</span>
                        <span class="font-semibold tabular-nums text-[var(--text)]">{{ \App\Support\InvoicePresentation::money($inv['subtotal'] ?? 0) }}</span>
                    </div>
                    @if ((float) ($inv['gst_amount'] ?? 0) > 0)
                        <div class="flex justify-between gap-4 text-[13px]">
                            <span class="text-[var(--muted)]">GST</span>
                            <span class="font-semibold tabular-nums text-[var(--text)]">{{ \App\Support\InvoicePresentation::money($inv['gst_amount'] ?? 0) }}</span>
                        </div>
                    @endif
                    <div class="flex justify-between gap-4 border-t border-[var(--border)] pt-3 text-lg font-extrabold">
                        <span class="text-[var(--text)]">Total</span>
                        <span class="tabular-nums text-emerald-200">{{ \App\Support\InvoicePresentation::money($inv['final_total'] ?? 0) }}</span>
                    </div>
                </div>
            </div>

            @if (! empty($payments))
                <div class="border-t border-emerald-500/20 bg-emerald-500/[0.06] px-4 py-5 sm:px-8">
                    <p class="mb-3 text-[10px] font-bold uppercase tracking-[0.12em] text-emerald-200/90">Payments Received</p>
                    <div class="space-y-3">
                        @foreach ($payments as $p)
                            <div class="flex flex-wrap items-center justify-between gap-2 text-[13px]">
                                <span class="text-[var(--muted)]">
                                    @if (! empty($p['created_at']))
                                        {{ \Illuminate\Support\Carbon::parse($p['created_at'])->format('d M Y') }}
                                    @else
                                        —
                                    @endif
                                    · {{ \App\Support\InvoicePresentation::PAYMENT_MODE_LABELS[$p['payment_mode'] ?? ''] ?? ucfirst((string) ($p['payment_mode'] ?? '')) }}
                                    · {{ ucfirst((string) ($p['payment_type'] ?? '')) }}
                                </span>
                                <span class="font-bold tabular-nums text-[var(--text)]">{{ \App\Support\InvoicePresentation::money($p['amount'] ?? 0) }}</span>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            <div class="rounded-xl border px-4 py-5 sm:mx-8 sm:mb-8 {{ $chromeTw['balanceCard'] }}">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <p class="text-[14px] font-bold {{ $chromeTw['balanceLabel'] }}">{{ $balanceLabel }}</p>
                        @if ((float) ($inv['amount_paid'] ?? 0) > 0)
                            <p class="mt-1 text-[12px] text-[var(--muted)]">
                                Paid: {{ \App\Support\InvoicePresentation::money($inv['amount_paid'] ?? 0) }}
                            </p>
                        @endif
                    </div>
                    <p class="text-2xl font-extrabold tabular-nums sm:text-3xl {{ $chromeTw['balanceAmount'] }}">{{ $balanceAmountDisplay }}</p>
                </div>
            </div>

            <footer class="flex flex-col gap-4 border-t border-[var(--border)] px-4 py-6 sm:flex-row sm:items-end sm:justify-between sm:px-8">
                <p class="max-w-lg text-[13px] leading-relaxed text-[var(--muted)]">{{ $cs['invoice_footer'] ?? '' }}</p>
                <div class="text-right">
                    <p class="text-[10px] font-semibold uppercase tracking-wide text-[var(--muted)]">Powered by FlowOS</p>
                    <p class="mt-1 text-[12px] font-bold text-[var(--text)]">{{ $cs['company_name'] ?? '' }}</p>
                </div>
            </footer>
        </article>
    </div>
@endsection
