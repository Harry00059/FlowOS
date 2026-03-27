@extends('layouts.shell', ['mobileNavActive' => 'dashboard'])

@section('title', 'Accountant — FlowOS')

@section('content')
    <x-page narrow>
        <div class="mx-auto w-full max-w-2xl space-y-6">
            <x-card>
                <div class="flex flex-wrap items-start gap-4">
                    <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl border border-[var(--border)] bg-[var(--surface2)] text-[var(--muted)]">
                        <x-flowos-icon name="chart" class="h-6 w-6" />
                    </span>
                    <div class="min-w-0 flex-1">
                        <h1 class="admin-page-title">Accountant workspace</h1>
                        <p class="admin-page-sub mt-2">
                            Signed in as <strong class="text-[var(--text)]">{{ auth()->user()->name }}</strong>
                            · {{ ucfirst(auth()->user()->role ?? '') }}
                        </p>
                        <p class="mt-4 text-[13px] leading-relaxed text-[var(--muted)]">
                            Review customer accounts, invoice lists, and payment status from the shortcuts below. Totals and
                            collections appear on invoice lists and exports.
                        </p>
                    </div>
                </div>
            </x-card>

            <div class="grid gap-3 sm:grid-cols-2">
                <a
                    href="{{ route('accountant.customers.index') }}"
                    class="group flex items-start gap-3 rounded-xl border border-[var(--border)] bg-[var(--surface)] p-4 no-underline transition hover:border-[var(--accent-border)] hover:bg-[var(--accent-bg)]/30"
                >
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-sky-500/15 text-sky-300">
                        <x-flowos-icon name="user" class="h-5 w-5 text-sky-300" />
                    </span>
                    <div>
                        <div class="text-[14px] font-bold text-[var(--text)] group-hover:text-[var(--accent)]">Customers</div>
                        <div class="mt-0.5 text-[12px] text-[var(--muted)]">Directory &amp; balances</div>
                    </div>
                </a>
                <a
                    href="{{ route('invoices.index') }}"
                    class="group flex items-start gap-3 rounded-xl border border-[var(--border)] bg-[var(--surface)] p-4 no-underline transition hover:border-[var(--accent-border)] hover:bg-[var(--accent-bg)]/30"
                >
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-emerald-500/15 text-emerald-300">
                        <x-flowos-icon name="file-text" class="h-5 w-5 text-emerald-300" />
                    </span>
                    <div>
                        <div class="text-[14px] font-bold text-[var(--text)] group-hover:text-[var(--accent)]">Invoices</div>
                        <div class="mt-0.5 text-[12px] text-[var(--muted)]">List, filters &amp; PDF</div>
                    </div>
                </a>
            </div>

            <x-card class="border-dashed border-[var(--border)] bg-[var(--surface2)]/40">
                <p class="text-[13px] leading-relaxed text-[var(--muted)]">
                    Tip: use invoice list filters for division, payment status, and date range. Export when you need a
                    spreadsheet for GST or reconciliation.
                </p>
            </x-card>
        </div>
    </x-page>
@endsection
