@extends('layouts.shell', [
    'mobileNavActive' => 'customers-directory',
])

@section('title', 'Add Customer — SST Ventures OS')

@section('content')
    @include('admin.partials.breadcrumb', [
        'segments' => [
            ['label' => 'Customers', 'url' => route('employee.customers.index')],
            ['label' => 'Add Customer'],
        ],
    ])

    @include('admin.partials.page_heading', [
        'title' => 'Add New Customer',
        'subtitle' => 'Fill in customer details below',
    ])

    @if (! $hasCustomersTable)
        <div
            class="rounded-xl border border-amber-500/30 bg-amber-500/10 px-5 py-4 text-[13px] text-amber-100"
            role="status"
        >
            The <code class="rounded bg-black/20 px-1.5 py-0.5 text-[12px]">customers</code> table is missing. Run migrations or import the legacy schema, then return here.
        </div>
    @else
        <div x-data="{ submitting: false }">
            @if (session('success'))
                <div
                    class="mb-5 flex flex-col gap-3 rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-[13px] text-emerald-100 sm:flex-row sm:items-center"
                    role="status"
                >
                    <span class="flex-1">
                        {{ session('success') }}
                        @if (session('new_customer_id'))
                            <span class="mt-1 block text-[12px] text-[var(--muted)]">
                                Customer ID {{ session('new_customer_id') }}
                            </span>
                        @endif
                    </span>
                    <a
                        href="{{ route('employee.customers.create') }}"
                        class="inline-flex shrink-0 items-center rounded-lg bg-emerald-600/30 px-3 py-1.5 text-[12px] font-semibold text-emerald-50 no-underline ring-1 ring-emerald-500/40 transition hover:bg-emerald-600/40"
                    >
                        + Add another
                    </a>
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

            <x-customer-search-combobox
                class="mb-6"
                :search-url="route('customers.search')"
                :crm-url-tpl="$customerSearchCrmUrlTpl"
                :edit-url-tpl="$customerSearchEditUrlTpl"
                label="Quick lookup"
                description="See if this customer already exists before you add a duplicate."
            />

            <form
                method="post"
                action="{{ route('employee.customers.store') }}"
                class="space-y-5"
                @submit="submitting = true"
            >
                @csrf

                <section class="overflow-hidden rounded-[14px] border border-[var(--border)] bg-[var(--surface)]">
                    <div class="flex items-start gap-3 border-b border-[var(--border)] px-5 py-4">
                        <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-blue-500/15 text-lg" aria-hidden="true">👤</span>
                        <div>
                            <h2 class="text-[13px] font-bold text-[var(--text)]">Basic Information</h2>
                            <p class="mt-0.5 text-[11px] text-[var(--muted)]">Customer name and contact details</p>
                        </div>
                    </div>
                    <div class="grid gap-4 px-5 py-5 sm:grid-cols-2">
                        <div class="flex flex-col gap-1.5">
                            <label class="text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]" for="cust-name">
                                Full Name <span class="text-red-500">*</span>
                            </label>
                            <input
                                id="cust-name"
                                type="text"
                                name="name"
                                value="{{ old('name') }}"
                                required
                                autocomplete="name"
                                placeholder="e.g. Ravi Kumar"
                                class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)] outline-none transition placeholder:text-[var(--muted)] focus:border-[var(--accent)] focus:ring-2 focus:ring-[var(--accent-bg)]"
                            >
                        </div>
                        <div class="flex flex-col gap-1.5">
                            <label class="text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]" for="cust-mobile">
                                Mobile Number <span class="text-red-500">*</span>
                            </label>
                            <input
                                id="cust-mobile"
                                type="text"
                                name="mobile"
                                value="{{ old('mobile') }}"
                                required
                                inputmode="numeric"
                                autocomplete="tel"
                                maxlength="15"
                                placeholder="10 digit mobile number"
                                class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)] outline-none transition placeholder:text-[var(--muted)] focus:border-[var(--accent)] focus:ring-2 focus:ring-[var(--accent-bg)]"
                            >
                            <p class="text-[10px] text-[var(--muted)]">Used for WhatsApp communication</p>
                        </div>
                        <div class="flex flex-col gap-1.5">
                            <label class="text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]" for="cust-mobile2">
                                Alternate Mobile
                            </label>
                            <input
                                id="cust-mobile2"
                                type="text"
                                name="mobile2"
                                value="{{ old('mobile2') }}"
                                inputmode="numeric"
                                maxlength="15"
                                placeholder="Optional second number"
                                class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)] outline-none transition placeholder:text-[var(--muted)] focus:border-[var(--accent)] focus:ring-2 focus:ring-[var(--accent-bg)]"
                            >
                        </div>
                        <div class="flex flex-col gap-1.5">
                            <label class="text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]" for="cust-email">
                                Email Address
                            </label>
                            <input
                                id="cust-email"
                                type="email"
                                name="email"
                                value="{{ old('email') }}"
                                autocomplete="email"
                                placeholder="Optional email"
                                class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)] outline-none transition placeholder:text-[var(--muted)] focus:border-[var(--accent)] focus:ring-2 focus:ring-[var(--accent-bg)]"
                            >
                        </div>
                    </div>
                </section>

                <section class="overflow-hidden rounded-[14px] border border-[var(--border)] bg-[var(--surface)]">
                    <div class="flex items-start gap-3 border-b border-[var(--border)] px-5 py-4">
                        <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-cyan-500/15 text-lg" aria-hidden="true">📍</span>
                        <div>
                            <h2 class="text-[13px] font-bold text-[var(--text)]">Location Details</h2>
                            <p class="mt-0.5 text-[11px] text-[var(--muted)]">Address and site information</p>
                        </div>
                    </div>
                    <div class="space-y-4 px-5 py-5">
                        <div class="flex flex-col gap-1.5">
                            <label class="text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]" for="cust-address">
                                Full Address
                            </label>
                            <textarea
                                id="cust-address"
                                name="address"
                                rows="3"
                                placeholder="Door no, Street, Landmark…"
                                class="min-h-[80px] w-full resize-y rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)] outline-none transition placeholder:text-[var(--muted)] focus:border-[var(--accent)] focus:ring-2 focus:ring-[var(--accent-bg)]"
                            >{{ old('address') }}</textarea>
                        </div>
                        <div class="grid gap-4 sm:grid-cols-2">
                            <div class="flex flex-col gap-1.5">
                                <label class="text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]" for="cust-area">
                                    Area / Locality
                                </label>
                                <input
                                    id="cust-area"
                                    type="text"
                                    name="area"
                                    value="{{ old('area') }}"
                                    placeholder="e.g. Mudichur, Tambaram"
                                    class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)] outline-none transition placeholder:text-[var(--muted)] focus:border-[var(--accent)] focus:ring-2 focus:ring-[var(--accent-bg)]"
                                >
                            </div>
                            <div class="flex flex-col gap-1.5">
                                <label class="text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]" for="cust-site-type">
                                    Site Type
                                </label>
                                <select
                                    id="cust-site-type"
                                    name="site_type"
                                    class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)] outline-none transition focus:border-[var(--accent)] focus:ring-2 focus:ring-[var(--accent-bg)]"
                                >
                                    <option value="home" @selected(old('site_type', 'home') === 'home')>🏠 Home</option>
                                    <option value="shop" @selected(old('site_type', 'home') === 'shop')>🏪 Shop</option>
                                    <option value="office" @selected(old('site_type', 'home') === 'office')>🏢 Office</option>
                                    <option value="multi_floor" @selected(old('site_type', 'home') === 'multi_floor')>🏬 Multi Floor</option>
                                    <option value="other" @selected(old('site_type', 'home') === 'other')>📌 Other</option>
                                </select>
                                <p class="text-[10px] text-[var(--muted)]">Helps with CCTV camera suggestions</p>
                            </div>
                        </div>
                    </div>
                </section>

                <section class="overflow-hidden rounded-[14px] border border-[var(--border)] bg-[var(--surface)]">
                    <div class="flex items-start gap-3 border-b border-[var(--border)] px-5 py-4">
                        <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-violet-500/15 text-lg" aria-hidden="true">🏷️</span>
                        <div>
                            <h2 class="text-[13px] font-bold text-[var(--text)]">Business Classification</h2>
                            <p class="mt-0.5 text-[11px] text-[var(--muted)]">Division and additional notes</p>
                        </div>
                    </div>
                    <div class="grid gap-4 px-5 py-5 sm:grid-cols-2">
                        <div class="flex flex-col gap-1.5">
                            <label class="text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]" for="cust-division">
                                Primary Division
                            </label>
                            <select
                                id="cust-division"
                                name="division_id"
                                class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)] outline-none transition focus:border-[var(--accent)] focus:ring-2 focus:ring-[var(--accent-bg)]"
                            >
                                <option value="0" @selected((string) old('division_id', '0') === '0')>— Select Division —</option>
                                @foreach ($divisions as $div)
                                    <option value="{{ $div->id }}" @selected((string) old('division_id') === (string) $div->id)>
                                        {{ $div->short_code }} — {{ $div->name }}
                                    </option>
                                @endforeach
                            </select>
                            <p class="text-[10px] text-[var(--muted)]">Which division handles this customer</p>
                        </div>
                        <div class="flex flex-col gap-1.5">
                            <label class="text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]" for="cust-notes">
                                Notes
                            </label>
                            <textarea
                                id="cust-notes"
                                name="notes"
                                rows="3"
                                placeholder="Any special notes about this customer…"
                                class="min-h-[60px] w-full resize-y rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)] outline-none transition placeholder:text-[var(--muted)] focus:border-[var(--accent)] focus:ring-2 focus:ring-[var(--accent-bg)]"
                            >{{ old('notes') }}</textarea>
                        </div>
                    </div>
                </section>

                <div class="flex flex-wrap items-center gap-3">
                    <button
                        type="submit"
                        class="inline-flex items-center justify-center rounded-lg bg-gradient-to-br from-[var(--accent-secondary,#6366f1)] to-[var(--accent,#4f46e5)] px-6 py-2.5 text-[13px] font-bold text-white shadow-sm transition hover:-translate-y-px hover:opacity-95 disabled:cursor-not-allowed disabled:opacity-60"
                        :disabled="submitting"
                    >
                        <span x-show="! submitting">Save Customer</span>
                        <span x-show="submitting" x-cloak>Saving…</span>
                    </button>
                    <a
                        href="{{ route('employee.dashboard') }}"
                        class="inline-flex items-center justify-center rounded-lg border border-[var(--border)] bg-transparent px-5 py-2.5 text-[13px] font-semibold text-[var(--muted)] no-underline transition hover:border-[var(--accent-border)] hover:text-[var(--text)]"
                    >
                        Cancel
                    </a>
                </div>
            </form>
        </div>
    @endif
@endsection
