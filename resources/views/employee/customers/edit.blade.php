@extends('layouts.shell', [
    'mobileNavActive' => 'customers-directory',
])

@php
    $c = $customer;
    $name = (string) ($c->name ?? '');
    $parts = $name === '' ? [] : array_values(array_filter(preg_split('/\s+/u', trim($name)) ?: []));
    $initials = $name !== '' ? mb_strtoupper(mb_substr($name, 0, 1)) : '?';
    if (count($parts) >= 2) {
        $initials = mb_strtoupper(mb_substr($parts[0], 0, 1).mb_substr($parts[count($parts) - 1], 0, 1));
    }
    $since = '—';
    if (! empty($c->created_at)) {
        try {
            $since = \Illuminate\Support\Carbon::parse($c->created_at)->format('d M Y');
        } catch (\Throwable) {
            $since = (string) $c->created_at;
        }
    }
    $stOld = old('site_type', $c->site_type ?? 'home');
    if (! in_array($stOld, ['home', 'shop', 'office', 'multi_floor', 'other'], true)) {
        $stOld = 'home';
    }
    $siteTiles = [
        'home' => ['emoji' => '🏠', 'label' => 'Home'],
        'shop' => ['emoji' => '🏪', 'label' => 'Shop'],
        'office' => ['emoji' => '🏢', 'label' => 'Office'],
        'multi_floor' => ['emoji' => '🏬', 'label' => 'Multi Floor'],
        'other' => ['emoji' => '📌', 'label' => 'Other'],
    ];
@endphp

@section('title', $name.' — Edit Customer — SST Ventures OS')

@section('content')
    @include('admin.partials.breadcrumb', [
        'segments' => [
            ['label' => 'Customers', 'url' => route('employee.customers.create')],
            ['label' => $name !== '' ? $name : 'Customer'],
            ['label' => 'Edit'],
        ],
    ])

    @include('admin.partials.page_heading', [
        'title' => 'Edit Customer',
        'subtitle' => $name !== '' ? $name : 'Customer #'.$c->id,
    ])

    <div class="mb-5 flex flex-wrap gap-2">
        <a
            href="{{ route('crm.customers.show', $c->id) }}"
            class="inline-flex rounded-lg border border-[var(--accent-border)] bg-[var(--accent-bg)] px-4 py-2 text-[13px] font-semibold text-[var(--accent)] no-underline transition hover:opacity-95"
        >
            CRM profile · insights &amp; jobs
        </a>
    </div>

    <div
        x-data="{
            submitting: false,
            siteType: @js($stOld),
        }"
    >
        @if (session('success'))
            <div
                class="mb-5 rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-[13px] text-emerald-100"
                role="status"
            >
                {{ session('success') }}
            </div>
        @endif

        @if (session('error'))
            <div
                class="mb-5 rounded-lg border border-red-500/35 bg-red-500/10 px-4 py-3 text-[13px] text-red-100"
                role="alert"
            >
                {{ session('error') }}
            </div>
        @endif

        @if ($errors->any())
            <div
                class="mb-5 rounded-lg border border-red-500/35 bg-red-500/10 px-4 py-3 text-[13px] text-red-100"
                role="alert"
            >
                <ul class="list-inside list-disc space-y-1">
                    @foreach ($errors->all() as $err)
                        <li>{{ $err }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div
            class="mb-5 flex items-center gap-3.5 rounded-[var(--radius,12px)] border border-[var(--border)] bg-[var(--surface)] px-5 py-4"
        >
            <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-indigo-500/10 text-[15px] font-extrabold text-indigo-200 ring-2 ring-indigo-500/40">
                {{ $initials }}
            </div>
            <div class="min-w-0">
                <div class="truncate text-[16px] font-extrabold text-[var(--text)]">{{ $name !== '' ? $name : 'Customer #'.$c->id }}</div>
                <div class="mt-0.5 text-[12px] text-[var(--muted)]">Customer since {{ $since }}</div>
            </div>
        </div>

        <form
            method="post"
            action="{{ route('employee.customers.update', $c->id) }}"
            class="space-y-5"
            @submit="submitting = true"
        >
            @csrf
            @method('PUT')

            <section class="overflow-hidden rounded-[14px] border border-[var(--border)] bg-[var(--surface)]">
                <div class="flex items-start gap-3 border-b border-[var(--border)] px-5 py-4">
                    <span class="text-[16px]" aria-hidden="true">📞</span>
                    <div>
                        <h2 class="text-[13px] font-bold text-[var(--text)]">Contact Details</h2>
                    </div>
                </div>
                <div class="space-y-4 px-5 py-5">
                    <div class="flex flex-col gap-1.5">
                        <label class="text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]" for="edit-name">
                            Full Name <span class="text-red-500">*</span>
                        </label>
                        <input
                            id="edit-name"
                            type="text"
                            name="name"
                            value="{{ old('name', $c->name ?? '') }}"
                            required
                            autocomplete="name"
                            class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)] outline-none transition focus:border-[var(--accent)] focus:ring-2 focus:ring-[var(--accent-bg)]"
                        >
                    </div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="flex flex-col gap-1.5">
                            <label class="text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]" for="edit-mobile">
                                Mobile 1
                            </label>
                            <input
                                id="edit-mobile"
                                type="text"
                                name="mobile"
                                value="{{ old('mobile', $c->mobile ?? '') }}"
                                inputmode="numeric"
                                maxlength="15"
                                placeholder="10-digit number"
                                class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)] outline-none transition focus:border-[var(--accent)] focus:ring-2 focus:ring-[var(--accent-bg)]"
                            >
                        </div>
                        <div class="flex flex-col gap-1.5">
                            <label class="text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]" for="edit-mobile2">
                                Mobile 2
                            </label>
                            <input
                                id="edit-mobile2"
                                type="text"
                                name="mobile2"
                                value="{{ old('mobile2', $c->mobile2 ?? '') }}"
                                inputmode="numeric"
                                maxlength="15"
                                placeholder="Alternate number"
                                class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)] outline-none transition focus:border-[var(--accent)] focus:ring-2 focus:ring-[var(--accent-bg)]"
                            >
                        </div>
                    </div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="flex flex-col gap-1.5">
                            <label class="text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]" for="edit-email">
                                Email
                            </label>
                            <input
                                id="edit-email"
                                type="email"
                                name="email"
                                value="{{ old('email', $c->email ?? '') }}"
                                placeholder="customer@email.com"
                                class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)] outline-none transition focus:border-[var(--accent)] focus:ring-2 focus:ring-[var(--accent-bg)]"
                            >
                        </div>
                        <div class="flex flex-col gap-1.5">
                            <label class="text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]" for="edit-division">
                                Division
                            </label>
                            <select
                                id="edit-division"
                                name="division_id"
                                class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)] outline-none transition focus:border-[var(--accent)] focus:ring-2 focus:ring-[var(--accent-bg)]"
                            >
                                @forelse ($divisions as $d)
                                    <option
                                        value="{{ $d->id }}"
                                        @selected((string) old('division_id', $c->division_id ?? '') === (string) $d->id)
                                    >
                                        {{ $d->short_code }} — {{ $d->name }}
                                    </option>
                                @empty
                                    <option value="{{ old('division_id', $c->division_id ?? 0) }}" selected>
                                        —
                                    </option>
                                @endforelse
                            </select>
                        </div>
                    </div>
                </div>
            </section>

            <section class="overflow-hidden rounded-[14px] border border-[var(--border)] bg-[var(--surface)]">
                <div class="flex items-start gap-3 border-b border-[var(--border)] px-5 py-4">
                    <span class="text-[16px]" aria-hidden="true">📍</span>
                    <div>
                        <h2 class="text-[13px] font-bold text-[var(--text)]">Location</h2>
                    </div>
                </div>
                <div class="space-y-4 px-5 py-5">
                    <div class="flex flex-col gap-1.5">
                        <label class="text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]" for="edit-area">
                            Area / Locality
                        </label>
                        <input
                            id="edit-area"
                            type="text"
                            name="area"
                            value="{{ old('area', $c->area ?? '') }}"
                            placeholder="e.g. Sholinganallur, Perungalathur"
                            class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)] outline-none transition focus:border-[var(--accent)] focus:ring-2 focus:ring-[var(--accent-bg)]"
                        >
                    </div>
                    <div class="flex flex-col gap-1.5">
                        <label class="text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]" for="edit-address">
                            Full Address
                        </label>
                        <textarea
                            id="edit-address"
                            name="address"
                            rows="3"
                            placeholder="Door no, street, landmark…"
                            class="min-h-[80px] w-full resize-y rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)] outline-none transition focus:border-[var(--accent)] focus:ring-2 focus:ring-[var(--accent-bg)]"
                        >{{ old('address', $c->address ?? '') }}</textarea>
                    </div>
                    <div class="flex flex-col gap-2">
                        <span class="text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Site Type</span>
                        <input type="hidden" name="site_type" x-model="siteType">
                        <div class="grid grid-cols-2 gap-2 sm:grid-cols-4 lg:grid-cols-5">
                            @foreach ($siteTiles as $val => $tile)
                                <button
                                    type="button"
                                    class="rounded-lg border px-2 py-2.5 text-center text-[12px] font-semibold transition outline-none focus-visible:ring-2 focus-visible:ring-[var(--accent)]"
                                    :class="siteType === '{{ $val }}'
                                        ? 'border-[var(--accent)] bg-[var(--accent-bg)] text-[var(--accent)]'
                                        : 'border-[var(--border)] bg-[var(--surface2)] text-[var(--muted)] hover:border-[var(--accent-border)] hover:text-[var(--text)]'"
                                    @click="siteType = '{{ $val }}'"
                                >
                                    <span class="mb-1 block text-[1.15rem] leading-none" aria-hidden="true">{{ $tile['emoji'] }}</span>
                                    {{ $tile['label'] }}
                                </button>
                            @endforeach
                        </div>
                    </div>
                </div>
            </section>

            <section class="overflow-hidden rounded-[14px] border border-[var(--border)] bg-[var(--surface)]">
                <div class="flex items-start gap-3 border-b border-[var(--border)] px-5 py-4">
                    <span class="text-[16px]" aria-hidden="true">📝</span>
                    <div>
                        <h2 class="text-[13px] font-bold text-[var(--text)]">Notes</h2>
                    </div>
                </div>
                <div class="px-5 py-5">
                    <div class="flex flex-col gap-1.5">
                        <label class="text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]" for="edit-notes">
                            Internal Notes
                        </label>
                        <textarea
                            id="edit-notes"
                            name="notes"
                            rows="3"
                            placeholder="Any special instructions, preferences…"
                            class="min-h-[80px] w-full resize-y rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)] outline-none transition focus:border-[var(--accent)] focus:ring-2 focus:ring-[var(--accent-bg)]"
                        >{{ old('notes', $c->notes ?? '') }}</textarea>
                    </div>
                    <button
                        type="submit"
                        class="mt-4 flex w-full items-center justify-center rounded-[10px] bg-gradient-to-br from-[var(--accent-secondary,#6366f1)] to-[var(--accent,#4f46e5)] py-3 text-[14px] font-bold text-white shadow-sm transition hover:-translate-y-px hover:opacity-95 disabled:cursor-not-allowed disabled:opacity-60"
                        :disabled="submitting"
                    >
                        <span x-show="! submitting">💾 Save Changes</span>
                        <span x-show="submitting" x-cloak>Saving…</span>
                    </button>
                </div>
            </section>
        </form>
    </div>
@endsection
