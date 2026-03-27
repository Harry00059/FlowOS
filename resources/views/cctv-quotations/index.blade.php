@extends('layouts.shell', [
    'mobileNavActive' => $mobileNavActive,
])

@section('title', 'CCTV quotations — SST Ventures OS')

@php
    $statusCfg = [
        'pending' => ['color' => '#F59E0B', 'label' => 'Pending', 'tw' => 'border-amber-500/40 bg-amber-500/15 text-amber-300'],
        'approved' => ['color' => '#10B981', 'label' => 'Approved', 'tw' => 'border-emerald-500/40 bg-emerald-500/15 text-emerald-300'],
        'cancelled' => ['color' => '#EF4444', 'label' => 'Cancelled', 'tw' => 'border-red-500/40 bg-red-500/15 text-red-300'],
        'converted' => ['color' => '#7C3AED', 'label' => 'Converted', 'tw' => 'border-violet-500/40 bg-violet-500/15 text-violet-200'],
    ];
@endphp

@section('content')
    <div class="space-y-6">
        @include('admin.partials.breadcrumb', [
            'breadcrumbRootUrl' => $breadcrumbRoot,
            'breadcrumbRootLabel' => 'Home',
            'segments' => [
                ['label' => 'CCTV quotations'],
            ],
        ])

        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                @include('admin.partials.page_heading', [
                    'title' => 'CCTV quotations',
                    'subtitle' => $hasTable ? 'GC division · '.$stats['total'].' total' : 'GC division',
                ])
            </div>
            @if ($hasTable)
                <a
                    href="{{ route('cctv-quotations.create') }}"
                    class="rounded-xl bg-gradient-to-r from-[#FFEE32] to-amber-600 px-4 py-2.5 text-[13px] font-bold text-neutral-900 no-underline shadow-md shadow-amber-500/20 hover:brightness-105"
                >
                    + New quotation
                </a>
            @endif
        </div>

        @if (! $hasTable)
            <div class="rounded-xl border border-amber-500/30 bg-amber-500/10 px-5 py-4 text-[13px] text-amber-100" role="status">
                The <code class="rounded bg-black/20 px-1.5 py-0.5 text-[12px]">gc_cctv_quotations</code> table is missing. Run
                <code class="rounded bg-black/20 px-1.5 py-0.5 text-[12px]">php artisan migrate</code>.
            </div>
        @else
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <div class="rounded-2xl border border-[var(--border)] bg-[var(--surface)] px-4 py-3">
                    <div class="text-[10px] font-bold uppercase tracking-wider text-[var(--muted)]">Total</div>
                    <div class="mt-1 text-[20px] font-bold text-[var(--text)]">{{ $stats['total'] }}</div>
                </div>
                <div class="rounded-2xl border border-amber-500/25 bg-amber-500/5 px-4 py-3">
                    <div class="text-[10px] font-bold uppercase tracking-wider text-amber-200/80">Pending</div>
                    <div class="mt-1 text-[20px] font-bold text-amber-100">{{ $stats['pending'] }}</div>
                </div>
                <div class="rounded-2xl border border-emerald-500/25 bg-emerald-500/5 px-4 py-3">
                    <div class="text-[10px] font-bold uppercase tracking-wider text-emerald-200/80">Approved</div>
                    <div class="mt-1 text-[20px] font-bold text-emerald-100">{{ $stats['approved'] }}</div>
                </div>
                <div class="rounded-2xl border border-violet-500/25 bg-violet-500/5 px-4 py-3">
                    <div class="text-[10px] font-bold uppercase tracking-wider text-violet-200/80">Total value</div>
                    <div class="mt-1 text-[18px] font-bold text-violet-100">₹{{ number_format($stats['total_value'], 2) }}</div>
                </div>
            </div>

            <form method="get" action="{{ route('cctv-quotations.index') }}" class="flex flex-wrap items-end gap-2">
                <div>
                    <label for="cctv-q" class="sr-only">Search</label>
                    <input
                        id="cctv-q"
                        type="search"
                        name="q"
                        value="{{ $search }}"
                        placeholder="Search estimate or customer…"
                        class="min-w-[200px] rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2 text-[13px] text-[var(--text)]"
                    >
                </div>
                @if ($hasStatusColumn ?? false)
                    <div>
                        <label for="cctv-status" class="sr-only">Status</label>
                        <select
                            id="cctv-status"
                            name="status"
                            class="rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2 text-[13px] text-[var(--text)]"
                        >
                            <option value="">All status</option>
                            @foreach (['pending', 'approved', 'cancelled', 'converted'] as $s)
                                <option value="{{ $s }}" @selected($statusFilter === $s)>{{ ucfirst($s) }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif
                <button type="submit" class="rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-4 py-2 text-[12px] font-semibold text-[var(--text)] hover:border-[var(--accent-border)]">
                    Filter
                </button>
                @if ($search !== '' || ($statusFilter ?? '') !== '')
                    <a href="{{ route('cctv-quotations.index') }}" class="text-[12px] font-semibold text-[var(--muted)] no-underline hover:text-[var(--text)]">Reset</a>
                @endif
            </form>

            @if ($quotations->total() === 0)
                <div class="rounded-2xl border border-[var(--border)] bg-[var(--surface)] px-8 py-14 text-center text-[14px] text-[var(--muted)]">
                    @if ($stats['total'] === 0)
                        No CCTV quotations yet.
                        <a href="{{ route('cctv-quotations.create') }}" class="mt-3 inline-block font-semibold text-violet-300 no-underline hover:underline">Create first</a>
                    @else
                        No quotations match your filters.
                        <a href="{{ route('cctv-quotations.index') }}" class="mt-2 block text-[13px] font-semibold text-violet-300 no-underline hover:underline">Clear filters</a>
                    @endif
                </div>
            @else
                <div class="flowos-data-table">
                    <div class="flowos-data-table__scroll">
                    <table class="min-w-full text-left text-[13px]">
                        <thead class="border-b border-[var(--border)] bg-[var(--surface2)] text-[11px] font-bold uppercase tracking-wider text-[var(--muted)]">
                            <tr>
                                <th class="px-4 py-3">Estimate</th>
                                <th class="px-4 py-3">Customer</th>
                                <th class="px-4 py-3 text-right">Total</th>
                                <th class="px-4 py-3 text-right">Margin</th>
                                @if ($hasStatusColumn ?? false)
                                    <th class="px-4 py-3">Status</th>
                                @endif
                                <th class="px-4 py-3">Date</th>
                                <th class="px-4 py-3"></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($quotations as $row)
                                @php
                                    $st = strtolower((string) ($row->status ?? 'pending'));
                                    $sc = $statusCfg[$st] ?? $statusCfg['pending'];
                                @endphp
                                <tr class="border-b border-[var(--border)]/80 hover:bg-[var(--surface2)]/50">
                                    <td class="px-4 py-3">
                                        <a href="{{ route('cctv-quotations.show', $row->id) }}" class="font-bold text-[#FFEE32] no-underline hover:underline">
                                            {{ $row->estimate_no }}
                                        </a>
                                    </td>
                                    <td class="px-4 py-3 text-[var(--text)]">
                                        @if (! empty($row->customer_id))
                                            <a href="{{ route('crm.customers.show', $row->customer_id) }}" class="text-inherit no-underline hover:text-violet-300">
                                                {{ $row->customer_name ?? '—' }}
                                            </a>
                                        @else
                                            {{ $row->customer_name ?? '—' }}
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 text-right font-bold">₹{{ number_format((float) $row->total_selling, 2) }}</td>
                                    <td class="px-4 py-3 text-right font-semibold text-emerald-400">{{ number_format((float) $row->margin_pct, 1) }}%</td>
                                    @if ($hasStatusColumn ?? false)
                                        <td class="px-4 py-3">
                                            <span class="inline-block rounded-full border px-2.5 py-0.5 text-[10px] font-bold {{ $sc['tw'] ?? 'border-gray-600 bg-gray-800 text-gray-400' }}">
                                                {{ $sc['label'] }}
                                            </span>
                                        </td>
                                    @endif
                                    <td class="px-4 py-3 text-[12px] text-[var(--muted)]">
                                        {{ $row->created_at ? \Illuminate\Support\Carbon::parse($row->created_at)->format('d M Y') : '—' }}
                                    </td>
                                    <td class="px-4 py-3 text-right">
                                        <a href="{{ route('cctv-quotations.show', $row->id) }}" class="font-semibold text-violet-300 no-underline hover:underline">View</a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    </div>
                </div>
                @if ($quotations->hasPages())
                    <div class="mt-4 flex justify-end">
                        <div class="flowos-pagination-wrap">{{ $quotations->links() }}</div>
                    </div>
                @endif
            @endif
        @endif
    </div>
@endsection
