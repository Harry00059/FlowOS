@extends('layouts.shell', [
    'mobileNavActive' => $mobileNavActive,
])

@section('title', ($inv['invoice_number'] ?? 'Receipt').' — SST Ventures OS')

@section('content')
    <div
        class="mx-auto max-w-lg space-y-4 pb-8"
        x-data="{ autoPrint: @js($autoPrint) }"
        x-init="if (autoPrint) { setTimeout(() => window.print(), 600) }"
    >
        @if (session('success'))
            <div class="rounded-lg border border-emerald-500/40 bg-emerald-500/10 px-4 py-3 text-[13px] text-emerald-100 print:hidden" role="status">
                ✓ {{ session('success') }}
            </div>
        @endif

        {{-- Action bar --}}
        <div class="flex flex-wrap items-center gap-2 print:hidden">
            <a
                href="{{ route('invoices.quick-bill') }}"
                class="inline-flex items-center gap-2 rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-[12px] font-bold text-slate-700 shadow-sm transition hover:bg-slate-50 dark:border-[var(--border)] dark:bg-[var(--surface2)] dark:text-[var(--text)] dark:hover:bg-[var(--bg)]"
            >
                ← Back
            </a>
            <button
                type="button"
                class="inline-flex items-center gap-2 rounded-xl bg-gradient-to-r from-[#FFEE32] to-amber-400 px-4 py-2.5 text-[12px] font-bold text-neutral-900 shadow-sm transition hover:brightness-105"
                @click="window.print()"
            >
                Print
            </button>
            @if ($waUrl)
                <a
                    href="{{ $waUrl }}"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="inline-flex items-center gap-2 rounded-xl bg-[#25D366] px-4 py-2.5 text-[12px] font-bold text-white no-underline hover:bg-[#1ebe5d]"
                >
                    Send PDF via WhatsApp
                </a>
            @endif
            <a
                href="{{ $pdfUrl }}"
                target="_blank"
                rel="noopener noreferrer"
                class="inline-flex items-center gap-2 rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-[12px] font-bold text-slate-700 no-underline shadow-sm hover:bg-slate-50 dark:border-[var(--border)] dark:bg-[var(--surface2)] dark:text-[var(--text)]"
            >
                Open PDF
            </a>
            <a
                href="{{ route('invoices.quick-bill') }}"
                class="inline-flex items-center gap-2 rounded-xl bg-slate-900 px-4 py-2.5 text-[12px] font-bold text-white no-underline shadow-sm hover:bg-slate-800"
            >
                New bill
            </a>
            @if ($autoPrint)
                <span class="inline-flex items-center rounded-full bg-emerald-500 px-3 py-1 text-[11px] font-bold text-white">Saved</span>
            @endif
        </div>

        {{-- Receipt card --}}
        <article class="overflow-hidden rounded-2xl bg-white shadow-[0_4px_24px_rgba(0,0,0,0.12)] ring-1 ring-black/5 print:shadow-none print:ring-0 dark:bg-[var(--surface)] dark:ring-[var(--border)]">
            {{-- Header --}}
            <header class="bg-gradient-to-br from-[#FFEE32] to-amber-400 px-6 py-6 text-center text-neutral-900">
                @if ($brandLogoUrl !== '')
                    <img
                        src="{{ $brandLogoUrl }}"
                        alt=""
                        class="mx-auto mb-2 h-[52px] w-auto max-w-full object-contain brightness-0 invert"
                    />
                @endif
                <h1 class="text-[17px] font-extrabold leading-tight">{{ $cs['company_name'] ?? 'Company' }}</h1>
                <p class="mt-1 text-[11px] font-semibold uppercase tracking-wide opacity-90">{{ $tagline }}</p>
                <p class="mt-2 text-[11px] opacity-80">
                    {{ $cs['address'] ?? '' }}
                    @if (! empty($cs['phone']))
                        <span class="opacity-70"> · </span>{{ $cs['phone'] }}
                    @endif
                </p>
            </header>

            {{-- Bill meta --}}
            <div class="flex items-start justify-between gap-4 border-b border-sky-200 bg-sky-50 px-6 py-4 dark:border-[var(--border)] dark:bg-sky-950/30">
                <p class="font-mono text-[13px] font-extrabold text-sky-900 dark:text-sky-200">{{ $inv['invoice_number'] ?? '' }}</p>
                <div class="text-right text-[11px] text-sky-800 dark:text-sky-300">
                    <span class="block font-semibold">{{ \Illuminate\Support\Carbon::parse($createdAt)->format('d M Y') }}</span>
                    <span class="block font-semibold">{{ \Illuminate\Support\Carbon::parse($createdAt)->format('h:i A') }}</span>
                </div>
            </div>

            {{-- Customer --}}
            <div class="border-b border-dashed border-slate-200 px-6 py-4 dark:border-[var(--border)]">
                <p class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Bill To</p>
                <p class="mt-1 text-[15px] font-bold text-slate-900 dark:text-[var(--text)]">{{ $inv['customer_name'] ?? 'Walk-in Customer' }}</p>
                @if (! empty($inv['mobile']))
                    <p class="mt-1 text-[12px] text-slate-500 dark:text-[var(--muted)]">{{ $inv['mobile'] }}</p>
                @endif
            </div>

            {{-- Items --}}
            <div class="px-6 py-4">
                <div class="mb-2 flex justify-between border-b border-slate-100 pb-2 text-[10px] font-bold uppercase tracking-wider text-slate-400 dark:border-[var(--border)]">
                    <span>Item / Service</span>
                    <span>Amount</span>
                </div>
                <div class="space-y-0 divide-y divide-slate-100 dark:divide-[var(--border)]">
                    @forelse ($items as $item)
                        <div class="flex justify-between gap-3 py-3 first:pt-0">
                            <div class="min-w-0 flex-1">
                                <p class="text-[13px] font-semibold text-slate-900 dark:text-[var(--text)]">{{ $item['item_name'] ?? '' }}</p>
                                <p class="mt-0.5 text-[11px] text-slate-500 dark:text-[var(--muted)]">
                                    Qty: {{ (int) ($item['qty'] ?? 0) }}
                                    × {{ \App\Support\InvoicePresentation::money($item['selling_price'] ?? 0) }}
                                </p>
                            </div>
                            <p class="shrink-0 text-[13px] font-bold tabular-nums text-slate-900 dark:text-[var(--text)]">
                                {{ \App\Support\InvoicePresentation::money($item['total'] ?? 0) }}
                            </p>
                        </div>
                    @empty
                        <p class="py-6 text-center text-[13px] text-slate-400">No line items.</p>
                    @endforelse
                </div>
            </div>

            {{-- Totals --}}
            <div class="space-y-1 px-6 pb-4">
                <div class="flex justify-between text-[12px] text-slate-500 dark:text-[var(--muted)]">
                    <span>Subtotal</span>
                    <span class="tabular-nums">{{ \App\Support\InvoicePresentation::money($inv['subtotal'] ?? 0) }}</span>
                </div>
                @if ((float) ($inv['gst_amount'] ?? 0) > 0)
                    <div class="flex justify-between text-[12px] text-amber-700 dark:text-amber-400">
                        <span>GST (CGST 9% + SGST 9%)</span>
                        <span class="tabular-nums font-semibold">{{ \App\Support\InvoicePresentation::money($inv['gst_amount'] ?? 0) }}</span>
                    </div>
                @endif
                <div class="mt-2 flex justify-between border-t-2 border-slate-900 pt-3 text-[17px] font-extrabold text-slate-900 dark:border-[var(--text)] dark:text-[var(--text)]">
                    <span>Total</span>
                    <span class="tabular-nums">{{ \App\Support\InvoicePresentation::money($inv['final_total'] ?? 0) }}</span>
                </div>
            </div>

            <div class="mx-6 border-t-2 border-dashed border-slate-200 dark:border-[var(--border)]"></div>

            {{-- Payment strip --}}
            <div class="flex items-center justify-between gap-4 border-b border-dashed border-slate-200 bg-emerald-50 px-6 py-3 dark:border-[var(--border)] dark:bg-emerald-950/20">
                <div>
                    <p class="text-[11px] font-semibold uppercase tracking-wide text-emerald-800 dark:text-emerald-300">Payment</p>
                    <p class="text-[13px] font-bold text-emerald-900 dark:text-emerald-200">{{ $paymentModeLbl }}</p>
                </div>
                <p class="text-[12px] font-extrabold {{ $receiptStatusClass }}">{{ $receiptStatusLabel }}</p>
            </div>

            <footer class="px-6 py-5 text-center">
                <p class="text-[13px] font-bold text-slate-900 dark:text-[var(--text)]">{{ $cs['invoice_footer'] ?? '' }}</p>
                @if (! empty($cs['phone']))
                    <p class="mt-1 text-[11px] text-slate-400 dark:text-[var(--muted)]">For support: {{ $cs['phone'] }}</p>
                @endif
                <p class="mt-3 text-[10px] text-slate-300 dark:text-[var(--muted)]">
                    {{ $cs['company_name'] ?? '' }} · Your Business. One System.
                </p>
            </footer>
        </article>
    </div>
@endsection

@push('styles')
    <style>
        @media print {
            .admin-sidebar,
            .admin-topbar,
            .mobile-bottom-nav {
                display: none !important;
            }
            .admin-main {
                margin-left: 0 !important;
            }
            .admin-page {
                padding: 0 !important;
            }
        }
    </style>
@endpush
