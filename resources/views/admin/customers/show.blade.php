@extends('layouts.shell', ['mobileNavActive' => 'customers'])

@section('title', ($customer->name ?? 'Customer').' — SST Ventures OS')

@php
    use App\Support\CustomerDirectory;

    $divPresentation = CustomerDirectory::divisionPresentation();
    $divChip = $divisionCode !== '' && isset($divPresentation[$divisionCode])
        ? $divPresentation[$divisionCode]['chip']
        : 'border-[var(--border)] bg-[var(--surface2)] text-[var(--muted)]';
@endphp

@push('styles')
    <style>
        @keyframes admin-cust-fade {
            from { opacity: 0; transform: translateY(8px); }
            to { opacity: 1; transform: translateY(0); }
        }
        @media (prefers-reduced-motion: reduce) {
            .admin-cust-kpi { animation: none !important; }
        }
        .admin-cust-kpi {
            animation: admin-cust-fade .4s ease-out both;
        }
        .admin-cust-kpi:nth-child(1) { animation-delay: .02s; }
        .admin-cust-kpi:nth-child(2) { animation-delay: .06s; }
        .admin-cust-kpi:nth-child(3) { animation-delay: .1s; }
        .admin-cust-kpi:nth-child(4) { animation-delay: .14s; }
    </style>
@endpush

@section('content')
    <x-page class="admin-cust-profile">
        @include('admin.partials.breadcrumb', [
            'segments' => [
                ['label' => 'Customers', 'url' => route('admin.customers.index')],
                ['label' => 'Profile'],
            ],
        ])

        <x-page-header
            :title="$customer->name ?? 'Customer'"
            :subtitle="'Customer #'.$customer->id.($divisionCode !== '' ? ' · '.$divisionCode : '')"
        >
            <x-slot name="actions">
                <div class="flex flex-wrap items-center gap-2">
                    @if ($divisionCode !== '')
                        <span class="inline-flex rounded-full border px-3 py-1 text-[11px] font-semibold {{ $divChip }}">{{ $divisionCode }}</span>
                    @endif
                    <a
                        href="{{ route('crm.customers.show', $customer->id) }}"
                        class="inline-flex rounded-lg border border-[var(--accent-border)] bg-[var(--accent-bg)] px-4 py-2 text-[13px] font-semibold text-[var(--accent)] no-underline transition hover:opacity-95"
                    >
                        CRM profile
                    </a>
                    @if ($invoiceSummary !== null)
                        <a
                            href="{{ route('invoices.index', ['customer_id' => $customer->id]) }}"
                            class="inline-flex rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-4 py-2 text-[13px] font-semibold text-[var(--text)] no-underline ring-1 ring-[var(--border)] transition hover:ring-[var(--accent)]"
                        >
                            Invoices
                        </a>
                    @endif
                    <a
                        href="{{ route('admin.jobs.index', ['q' => $customer->name ?? '']) }}"
                        class="inline-flex rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-4 py-2 text-[13px] font-semibold text-[var(--accent)] no-underline ring-1 ring-[var(--border)] transition hover:ring-[var(--accent)]"
                    >
                        Jobs
                    </a>
                </div>
            </x-slot>
        </x-page-header>

        <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
            <x-card class="admin-cust-kpi">
                <p class="text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Total jobs</p>
                <p class="mt-1 text-2xl font-bold tabular-nums text-[var(--text)]">{{ number_format($jobSummary['total']) }}</p>
            </x-card>
            <x-card class="admin-cust-kpi">
                <p class="text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Active now</p>
                <p class="mt-1 text-2xl font-bold tabular-nums text-[var(--accent)]">{{ number_format($jobSummary['active']) }}</p>
            </x-card>
            <x-card class="admin-cust-kpi">
                <p class="text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Last activity</p>
                <p class="mt-1 text-[15px] font-semibold text-[var(--text)]">
                    @if ($jobSummary['last_job_at'] !== null)
                        {{ $jobSummary['last_job_at']->format('j M Y') }}
                    @else
                        —
                    @endif
                </p>
            </x-card>
            <x-card class="admin-cust-kpi">
                <p class="text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Invoices</p>
                @if ($invoiceSummary !== null)
                    <p class="mt-1 text-2xl font-bold tabular-nums text-[var(--text)]">{{ number_format($invoiceSummary['count']) }}</p>
                    @if ($invoiceSummary['last_at'] !== null)
                        <p class="mt-1 text-[11px] text-[var(--muted)]">Latest {{ $invoiceSummary['last_at']->format('j M Y') }}</p>
                    @endif
                @else
                    <p class="mt-1 text-[13px] text-[var(--muted)]">Not available</p>
                @endif
            </x-card>
        </div>

        <div x-data="{ copied: false }" class="grid gap-6 lg:grid-cols-3">
            <x-card class="admin-cust-kpi lg:col-span-1">
                <div class="space-y-1 border-b border-[var(--border)] pb-4">
                    <h2 class="text-[13px] font-bold text-[var(--text)]">Contact</h2>
                    <p class="text-[11px] text-[var(--muted)]">Details on file</p>
                </div>
                <dl class="space-y-4 pt-6 text-[13px]">
                    @if (! empty($customer->mobile))
                        <div>
                            <dt class="text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Phone</dt>
                            <dd class="mt-1 flex flex-wrap items-center gap-2">
                                <span class="font-mono text-[var(--text)]">{{ $customer->mobile }}</span>
                                <button
                                    type="button"
                                    class="rounded-md border border-[var(--border)] bg-[var(--surface2)] px-2 py-1 text-[11px] font-semibold text-[var(--accent)] transition hover:border-[var(--accent)]"
                                    x-on:click="
                                        if (navigator.clipboard) {
                                            navigator.clipboard.writeText({{ \Illuminate\Support\Js::from($customer->mobile) }});
                                            copied = true;
                                            setTimeout(() => copied = false, 1600);
                                        }
                                    "
                                >
                                    <span x-text="copied ? 'Copied' : 'Copy'"></span>
                                </button>
                            </dd>
                        </div>
                    @endif
                    @if (isset($customer->email) && $customer->email !== '')
                        <div>
                            <dt class="text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Email</dt>
                            <dd class="mt-1 break-all text-[var(--text)]">{{ $customer->email }}</dd>
                        </div>
                    @endif
                    <div>
                        <dt class="text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Area</dt>
                        <dd class="mt-1 text-[var(--text)]">{{ $customer->area ?? '—' }}</dd>
                    </div>
                </dl>
            </x-card>

            <x-card flush class="overflow-hidden lg:col-span-2">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-[var(--border)] px-6 py-4">
                    <div>
                        <h2 class="text-[13px] font-bold text-[var(--text)]">Recent jobs</h2>
                        <p class="mt-0.5 text-[11px] text-[var(--muted)]">Latest activity — select a row to open the job</p>
                    </div>
                </div>
                @if ($recentJobs->isEmpty())
                    <p class="px-6 py-10 text-center text-[13px] text-[var(--muted)]">No jobs linked yet.</p>
                @else
                    <div class="flowos-data-table__scroll">
                        <table class="w-full min-w-[480px] border-collapse text-left text-[13px]">
                            <thead>
                                <tr class="border-b border-[var(--border)] bg-[var(--surface2)] text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">
                                    <th class="px-4 py-2.5">Job</th>
                                    <th class="px-4 py-2.5">Status</th>
                                    <th class="px-4 py-2.5">Created</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($recentJobs as $j)
                                    <tr
                                        class="cursor-pointer border-b border-[var(--border)] transition last:border-0 hover:bg-[var(--surface2)]/60"
                                        data-job-nav="{{ route('employee.jobs.show', $j->id) }}"
                                        role="link"
                                        tabindex="0"
                                    >
                                        <td class="px-4 py-2.5 font-medium text-[var(--accent)] underline-offset-2 hover:underline">
                                            {{ $j->job_number ?? '#'.$j->id }}
                                        </td>
                                        <td class="px-4 py-2.5 text-[var(--muted)]">
                                            {{ $j->status ?? '—' }}
                                        </td>
                                        <td class="px-4 py-2.5 text-[12px] text-[var(--muted)]">
                                            @if (! empty($j->created_at))
                                                {{ \Illuminate\Support\Carbon::parse($j->created_at)->format('j M Y') }}
                                            @else
                                                —
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-card>
        </div>
    </x-page>
@endsection

@push('scripts')
    @if ($recentJobs->isNotEmpty())
        <script>
            (function () {
                document.querySelectorAll('.admin-cust-profile tr[data-job-nav]').forEach(function (row) {
                    var url = row.getAttribute('data-job-nav');
                    if (!url) return;
                    row.addEventListener('click', function () {
                        window.location.href = url;
                    });
                    row.addEventListener('keydown', function (e) {
                        if (e.key === 'Enter' || e.key === ' ') {
                            e.preventDefault();
                            window.location.href = url;
                        }
                    });
                });
            })();
        </script>
    @endif
@endpush
