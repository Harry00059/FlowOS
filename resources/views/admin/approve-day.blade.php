@php
    use Illuminate\Support\Carbon;
    $divBadgeTw = [
        'GC' => 'bg-yellow-500 text-gray-900',
        'CP' => 'bg-violet-600 text-white',
        'DC' => 'bg-emerald-600 text-white',
        'AU' => 'bg-amber-600 text-white',
    ];
    $statusBadgeTw = [
        'Pending' => 'border-amber-500/40 bg-amber-500/15 text-amber-300',
        'In Progress' => 'border-yellow-400/40 bg-yellow-400/10 text-yellow-200',
        'On Hold' => 'border-red-500/40 bg-red-500/15 text-red-300',
        'Completed' => 'border-emerald-500/40 bg-emerald-500/15 text-emerald-300',
        'Delivered' => 'border-teal-500/40 bg-teal-500/15 text-teal-300',
        'Cancelled' => 'border-gray-500/50 bg-gray-700/60 text-gray-400',
    ];
@endphp
@extends('layouts.shell', ['mobileNavActive' => 'approve-day'])

@section('title', 'Daily job approval — SST Ventures OS')

@section('content')
    @include('admin.partials.breadcrumb', [
        'segments' => [
            ['label' => 'Daily job approval'],
        ],
    ])

    <header class="mb-6 border-b border-[var(--border)] pb-4">
        <div class="flex flex-wrap items-center gap-3">
            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-[var(--border)] bg-[var(--surface2)] text-[var(--muted)]">
                <x-flowos-icon name="clipboard" class="h-5 w-5" />
            </span>
            <h1 class="text-lg font-bold text-[var(--text)]">Daily job approval</h1>
        </div>
        <p class="mt-2 text-[12px] text-[var(--muted)]">
            {{ Carbon::parse($today)->format('l, d F Y') }}
            · {{ count($todayJobs) }} job{{ count($todayJobs) !== 1 ? 's' : '' }} today
            <span class="text-[var(--muted)]">· Cutoff {{ $cutoff }}</span>
        </p>
    </header>

    @if (session('success'))
        <div class="mb-5 rounded-lg border border-emerald-500/35 bg-emerald-500/10 px-4 py-3 text-[14px] text-emerald-100" role="status">
            {{ session('success') }}
        </div>
    @endif

    @if (session('error'))
        <div class="mb-5 rounded-lg border border-red-500/35 bg-red-500/10 px-4 py-3 text-[14px] text-red-200" role="status">
            {{ session('error') }}
        </div>
    @endif

    @if (! $hasApprovalColumns)
        <div class="rounded-xl border border-amber-500/30 bg-amber-500/10 px-5 py-4 text-[13px] text-amber-100" role="status">
            The <code class="rounded bg-black/20 px-1.5">jobs</code> table does not have <code class="rounded bg-black/20 px-1.5">admin_approved</code> (and related columns). Run your legacy migration or add these columns.
        </div>
    @elseif (count($todayJobs) === 0)
        <div class="py-16 text-center text-[var(--muted)]">
            <div class="mb-4 flex justify-center opacity-40" aria-hidden="true">
                <x-flowos-icon name="clipboard" class="h-14 w-14" />
            </div>
            <p class="text-[1.15rem] font-medium text-[var(--text)]">No jobs today yet.</p>
            <p class="mt-2 text-[12px]">Jobs dated today (on or after the cutoff) will appear here for end-of-day approval.</p>
        </div>
    @else
        @foreach ($byDivision as $code => $jobs)
            @php
                $first = $jobs[0] ?? null;
            @endphp
            <section class="mb-8">
                <div class="mb-3 flex items-center gap-3 border-b border-[var(--border)] pb-2">
                    <span class="rounded-full px-3 py-1 text-[12px] font-bold {{ $divBadgeTw[$code] ?? 'bg-gray-600 text-white' }}">{{ $code }}</span>
                    <h2 class="text-[14px] font-bold text-[var(--text)]">
                        {{ $first->division_name ?? $code }} — {{ count($jobs) }} job{{ count($jobs) !== 1 ? 's' : '' }}
                    </h2>
                </div>
                <div class="grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-3">
                    @foreach ($jobs as $j)
                        @php
                            $stTw = $statusBadgeTw[$j->status ?? ''] ?? 'border-gray-500/50 bg-gray-700/60 text-gray-400';
                            $isApproved = ! empty($j->admin_approved);
                            $custId = (int) ($j->customer_id ?? 0);
                        @endphp
                        <article
                            class="rounded-[var(--radius,12px)] border p-4 transition hover:border-[var(--accent-border)]/30 {{ $isApproved ? 'border-emerald-500/25 bg-emerald-500/[0.08] opacity-95' : 'border-[var(--border)] bg-[var(--surface)]' }}"
                        >
                            <div class="mb-2 flex items-start justify-between gap-2">
                                <a
                                    href="{{ route('admin.jobs.index', ['q' => $j->job_number ?? '']) }}"
                                    class="font-mono text-[13px] font-bold text-[var(--accent)] no-underline hover:underline"
                                >{{ $j->job_number }}</a>
                                <span class="flex h-8 w-8 items-center justify-center text-[var(--muted)]" title="{{ $isApproved ? 'Approved' : 'Pending approval' }}">
                                    @if ($isApproved)
                                        <x-flowos-icon name="lock" class="h-5 w-5 text-emerald-400/90" />
                                    @else
                                        <x-flowos-icon name="clock" class="h-5 w-5 text-amber-300/90" />
                                    @endif
                                </span>
                            </div>
                            <div class="mb-1 text-[13px] font-semibold text-[var(--text)]">
                                @if ($custId > 0)
                                    <a href="{{ route('crm.customers.show', $custId) }}" class="text-inherit no-underline hover:text-[var(--accent)]">{{ $j->customer_name ?? '—' }}</a>
                                @else
                                    {{ $j->customer_name ?? '—' }}
                                @endif
                            </div>
                            <p class="mb-2 text-[12px] text-[var(--muted)]">{{ $j->service_type ?? '—' }}</p>
                            <div class="flex flex-wrap items-center gap-2 text-[11px] text-[var(--muted)]">
                                <span class="inline-flex rounded-full border px-2.5 py-0.5 text-[10px] font-bold {{ $stTw }}">{{ $j->status ?? '—' }}</span>
                                <span class="inline-flex items-center gap-1"><x-flowos-icon name="user" class="h-3.5 w-3.5 opacity-80" /> {{ $j->created_by_name ?? '—' }}</span>
                                <span class="inline-flex items-center gap-1"><x-flowos-icon name="file-text" class="h-3.5 w-3.5 opacity-80" /> {{ (int) ($j->timeline_count ?? 0) }} timeline</span>
                            </div>
                            <div class="mt-2 flex flex-wrap gap-2 text-[11px]">
                                @if ($isApproved)
                                    <span class="inline-flex items-center gap-1 font-semibold text-emerald-300">
                                        <x-flowos-icon name="check" class="h-3.5 w-3.5" /> Approved
                                    </span>
                                    @if (! empty($j->approved_at))
                                        <span class="text-[var(--muted)]">{{ Carbon::parse($j->approved_at)->format('d M Y, h:i A') }}</span>
                                    @endif
                                @else
                                    <span class="inline-flex items-center gap-1 font-semibold text-amber-200">
                                        <x-flowos-icon name="clock" class="h-3.5 w-3.5" /> Pending
                                    </span>
                                @endif
                            </div>
                        </article>
                    @endforeach
                </div>
            </section>
        @endforeach

        <div class="sticky bottom-0 z-20 -mx-1 mt-8 flex flex-wrap items-center justify-between gap-4 border-t border-[var(--border)] bg-[var(--bg)]/95 px-1 py-5 backdrop-blur sm:-mx-0">
            <p class="text-[13px] text-[var(--muted)]">
                {{ $unapprovedCount }} job{{ $unapprovedCount !== 1 ? 's' : '' }} pending approval
            </p>
            <form method="post" action="{{ route('admin.approve-day.approve') }}" class="w-full sm:w-auto">
                @csrf
                <input type="hidden" name="approve_all" value="1">
                <button
                    type="submit"
                    class="inline-flex w-full items-center justify-center gap-2 rounded-xl bg-gradient-to-br from-emerald-600 to-emerald-500 px-8 py-4 text-[15px] font-bold text-white shadow-lg transition hover:-translate-y-0.5 hover:shadow-emerald-500/30 disabled:cursor-not-allowed disabled:opacity-50 disabled:hover:translate-y-0 sm:w-auto"
                    @disabled($unapprovedCount === 0)
                >
                    <x-flowos-icon name="check" class="h-5 w-5 text-white" />
                    Approve all today’s jobs
                </button>
            </form>
        </div>
    @endif
@endsection
