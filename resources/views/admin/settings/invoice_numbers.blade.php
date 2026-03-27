@extends('layouts.shell', ['mobileNavActive' => 'settings'])

@section('title', 'Reset invoice numbers — SST Ventures OS')

@section('content')
    @include('admin.partials.breadcrumb', [
        'segments' => [
            ['label' => 'Settings', 'url' => route('admin.settings.index')],
            ['label' => 'Invoice numbers'],
        ],
    ])
    @include('admin.partials.page_heading', [
        'title' => 'Next invoice number by division',
        'subtitle' => 'Admin only · Per-division next sequence',
    ])
    <p class="mb-6 max-w-2xl text-[13px] leading-relaxed text-[var(--muted)]">
        Set the next numeric suffix per division. Values are stored in <code class="rounded bg-[var(--surface2)] px-1 py-0.5 text-[11px]">company_settings</code> (e.g. <code class="rounded bg-[var(--surface2)] px-1 py-0.5 text-[11px]">gc_invoice_next</code>).
        If no value is saved yet, the form shows <strong class="text-[var(--text)]">current max + 1</strong> from existing invoices.
    </p>

    <div x-data="{{ \Illuminate\Support\Js::from(['suggested' => $suggestedByKey]) }}">
        @if (session('success'))
            <div class="mb-5 rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-[13px] text-emerald-200" role="status">
                {{ session('success') }}
            </div>
        @endif
        @if (session('error'))
            <div class="mb-5 rounded-lg border border-red-500/30 bg-red-500/10 px-4 py-3 text-[13px] text-red-200" role="alert">
                {{ session('error') }}
            </div>
        @endif

        @if (! $hasDivisionsTable || ! $hasSettingsTable)
            <div class="rounded-xl border border-amber-500/30 bg-amber-500/10 px-5 py-4 text-[13px] text-amber-100" role="status">
                Required tables are missing. Ensure <code class="rounded bg-black/20 px-1">divisions</code> and <code class="rounded bg-black/20 px-1">company_settings</code> exist.
            </div>
        @elseif (empty($divisionRows))
            <div class="rounded-xl border border-[var(--border)] bg-[var(--surface)] px-5 py-10 text-center text-[13px] text-[var(--muted)]">
                No active divisions found.
            </div>
        @else
            <form action="{{ route('admin.settings.invoice-numbers.update') }}" method="post" class="overflow-hidden rounded-[var(--radius,12px)] border border-[var(--border)] bg-[var(--surface)]">
                @csrf
                <div class="border-b border-[var(--border)] px-5 py-3.5">
                    <h2 class="text-[13px] font-bold text-[var(--text)]">Division sequence</h2>
                    <p class="mt-0.5 text-[11px] text-[var(--muted)]">Minimum value 1 · “Current max” is parsed from the latest matching invoice number</p>
                </div>
                <div class="divide-y divide-[var(--border)] px-5 py-2">
                    @foreach ($divisionRows as $row)
                        <div class="flex flex-col gap-3 py-4 sm:flex-row sm:flex-wrap sm:items-center sm:gap-4">
                            <div class="min-w-[100px]">
                                <div class="text-[13px] font-bold text-[var(--text)]">{{ $row['code'] }}</div>
                                @if ($row['name'] !== '')
                                    <div class="text-[11px] text-[var(--muted)]">{{ $row['name'] }}</div>
                                @endif
                            </div>
                            <div class="flex flex-1 flex-wrap items-center gap-3">
                                <div class="flex flex-col gap-1">
                                    <label class="text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]" for="field-{{ $row['setting_key'] }}">Next number</label>
                                    <input
                                        id="field-{{ $row['setting_key'] }}"
                                        type="number"
                                        name="{{ $row['setting_key'] }}"
                                        value="{{ old($row['setting_key'], $row['value']) }}"
                                        min="1"
                                        required
                                        class="w-32 rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)] outline-none focus:border-[var(--accent)] focus:ring-2 focus:ring-[var(--accent-bg)]"
                                        x-on:focus="$el.select()"
                                    >
                                </div>
                                <p class="text-[12px] text-[var(--muted)]">
                                    Current max: <span class="font-semibold text-[var(--text)]">{{ $row['current_max'] }}</span>
                                    · Suggested:
                                    <button
                                        type="button"
                                        class="font-semibold text-[var(--accent)] underline decoration-dotted underline-offset-2 hover:no-underline"
                                        x-on:click="document.getElementById('field-{{ $row['setting_key'] }}').value = suggested['{{ $row['setting_key'] }}']"
                                    >
                                        {{ $row['suggested'] }}
                                    </button>
                                </p>
                            </div>
                        </div>
                    @endforeach
                </div>
                @if ($errors->any())
                    <div class="border-t border-[var(--border)] px-5 py-3 text-[13px] text-red-300">
                        {{ $errors->first() }}
                    </div>
                @endif
                <div class="flex flex-col gap-3 border-t border-[var(--border)] bg-[var(--surface2)]/40 px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
                    <a href="{{ route('admin.settings.index') }}" class="text-[13px] font-semibold text-[var(--accent)] no-underline hover:underline">← Back to settings</a>
                    <button
                        type="submit"
                        class="inline-flex items-center justify-center rounded-lg bg-[var(--accent)] px-6 py-2.5 text-[13px] font-bold text-[var(--on-accent)] transition hover:opacity-95"
                    >
                        Save next numbers
                    </button>
                </div>
            </form>
        @endif
    </div>
@endsection
