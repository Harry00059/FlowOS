@extends('layouts.shell', ['mobileNavActive' => 'settings'])

@section('title', 'CP rate card — SST Ventures OS')

@section('content')
    @include('admin.partials.breadcrumb', [
        'segments' => [
            ['label' => 'Settings', 'url' => route('admin.settings.index')],
            ['label' => 'CP rates'],
        ],
    ])
    @include('admin.partials.page_heading', [
        'title' => 'CP rate card',
        'subtitle' => 'Admin only · Future quotations only',
    ])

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

    @if (! $hasTable)
        <div class="rounded-xl border border-amber-500/30 bg-amber-500/10 px-5 py-4 text-[13px] text-amber-100" role="status">
            Table <code class="rounded bg-black/20 px-1.5 py-0.5 text-[12px]">cp_pricing_settings</code> is missing. Import your legacy schema or run migrations.
        </div>
    @elseif ($categories->isEmpty())
        <div class="rounded-xl border border-[var(--border)] bg-[var(--surface)] px-5 py-10 text-center text-[13px] text-[var(--muted)]">
            No pricing rows found. Seed <code class="rounded bg-[var(--surface2)] px-1">cp_pricing_settings</code> to manage rates here.
        </div>
    @else
        <div class="mb-6 flex gap-3 rounded-xl border border-[var(--accent-border)] bg-[var(--accent-bg)] px-4 py-3.5 text-[13px] text-[var(--accent)]">
            <span class="flex shrink-0 items-start pt-0.5 text-amber-400" aria-hidden="true">
                <x-flowos-icon name="alert" class="h-5 w-5" />
            </span>
            <div>
                <strong class="text-[var(--text)]">Admin control</strong>
                <span class="text-[var(--muted)]"> — These rates power the quotation calculator. Changes apply to </span>
                <strong class="text-[var(--text)]">new</strong>
                <span class="text-[var(--muted)]"> quotations only; saved quotes are unchanged.</span>
            </div>
        </div>

        <form action="{{ route('admin.cp-rates.update') }}" method="post" x-data="cpRatesForm({{ \Illuminate\Support\Js::from((object) $originals) }})">
            @csrf
            @foreach ($categories as $cat => $rows)
                @php
                    $cl = $categoryLabels[$cat] ?? ['icon' => '📋', 'label' => \Illuminate\Support\Str::title((string) $cat)];
                @endphp
                <section class="mb-4 overflow-hidden rounded-[var(--radius,12px)] border border-[var(--border)] bg-[var(--surface)]">
                    <div class="flex items-center gap-2.5 border-b border-[var(--border)] px-5 py-3.5">
                        <span class="text-lg" aria-hidden="true">{{ $cl['icon'] }}</span>
                        <div>
                            <h2 class="text-[13px] font-bold text-[var(--text)]">{{ $cl['label'] }}</h2>
                            <p class="mt-0.5 text-[11px] text-[var(--muted)]">{{ $rows->count() }} settings</p>
                        </div>
                    </div>
                    @foreach ($rows as $r)
                        <div class="flex flex-col gap-3 border-b border-[var(--border)] px-5 py-3.5 last:border-b-0 sm:flex-row sm:items-center sm:justify-between sm:gap-4 hover:bg-[var(--accent-bg)]/40">
                            <div class="min-w-0 flex-1">
                                <div class="text-[13px] font-medium text-[var(--text)]">{{ $r->setting_label }}</div>
                                <div class="mt-0.5 font-mono text-[11px] text-[var(--muted)]">{{ $r->setting_key }}</div>
                                @if (! empty($r->updated_at))
                                    <div class="mt-1 text-[10px] text-[var(--muted)]">
                                        Last updated: {{ \Illuminate\Support\Carbon::parse($r->updated_at)->format('d M Y, h:i A') }}
                                    </div>
                                @endif
                            </div>
                            <div class="flex items-center gap-2">
                                <span class="text-sm font-bold text-[var(--accent)]">₹</span>
                                <input
                                    type="number"
                                    name="rates[{{ $r->id }}]"
                                    value="{{ old('rates.'.$r->id, number_format((float) $r->setting_value, 2, '.', '')) }}"
                                    min="0"
                                    step="0.01"
                                    max="100000"
                                    x-on:input="markDirty({{ (int) $r->id }}, $event.target.value)"
                                    :class="dirty[String({{ (int) $r->id }})] ? 'border-amber-400 text-amber-100 ring-1 ring-amber-500/40' : 'border-[var(--border)] text-[var(--text)]'"
                                    class="w-[7rem] rounded-lg border bg-[var(--surface2)] px-3 py-2 text-right text-sm font-bold outline-none transition focus:border-[var(--accent)] focus:ring-2 focus:ring-[var(--accent-bg)]"
                                >
                            </div>
                        </div>
                    @endforeach
                </section>
            @endforeach

            @if ($errors->any())
                <div class="mb-4 rounded-lg border border-amber-500/30 bg-amber-500/10 px-4 py-2 text-[13px] text-amber-100">
                    {{ $errors->first() }}
                </div>
            @endif

            <div class="flex flex-col gap-3 pb-8 sm:flex-row sm:items-center">
                <button
                    type="submit"
                    class="inline-flex items-center justify-center rounded-[10px] bg-gradient-to-br from-[var(--accent-secondary)] to-[var(--accent)] px-8 py-3 text-[14px] font-bold text-[var(--on-accent)] shadow-lg shadow-[var(--accent-bg)] transition hover:-translate-y-px hover:shadow-md"
                >
                    Save all rates
                </button>
                <button
                    type="button"
                    x-on:click="resetAll()"
                    class="inline-flex items-center justify-center rounded-[10px] border border-[var(--border)] bg-transparent px-5 py-3 text-[13px] font-semibold text-[var(--muted)] transition hover:text-[var(--text)]"
                >
                    Reset changes
                </button>
                <a href="{{ route('admin.settings.index') }}" class="text-[13px] font-semibold text-[var(--accent)] no-underline hover:underline sm:ml-auto">Settings hub →</a>
            </div>
        </form>
    @endif
@endsection
