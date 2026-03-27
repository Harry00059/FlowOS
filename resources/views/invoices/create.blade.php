@extends('layouts.shell', [
    'mobileNavActive' => $mobileNavActive,
])

@section('title', ($pageIsEdit ? 'Edit invoice' : 'New invoice').' — SST Ventures OS')

@section('content')
    @php
        $subtitle = $pageIsEdit
            ? 'Invoice #'.($editInvoice['invoice_number'] ?? '')
            : ($preJob
                ? 'For job '.($preJob['job_number'] ?? '#'.$preJob['id'])
                : 'Create invoice for any job or direct');
        $breadcrumbSegments = [
            ['label' => $pageIsEdit ? 'Edit invoice' : 'New invoice'],
        ];
        if (auth()->user()->role === 'admin') {
            array_unshift($breadcrumbSegments, ['label' => 'Invoices', 'url' => route('invoices.index')]);
        }
    @endphp

    <div
        class="space-y-6"
        x-data="normalInvoiceForm({
            searchUrl: @js(route('customers.search')),
            todayCheckUrl: @js(route('invoices.today')),
            createUrl: @js(route('invoices.create')),
            initialCustomer: @js($initialCustomer),
            pageIsEdit: @js($pageIsEdit),
            initialItems: @js($initialItems),
            gstType: @js($fillGstType),
            amountPaid: @js($fillAmountPaid),
        })"
    >
        @include('admin.partials.breadcrumb', [
            'breadcrumbRootUrl' => match (auth()->user()->role) {
                'employee' => route('employee.dashboard'),
                'accountant' => route('accountant.dashboard'),
                'hr' => route('hr.dashboard'),
                default => route('admin.dashboard'),
            },
            'breadcrumbRootLabel' => 'Home',
            'segments' => $breadcrumbSegments,
        ])

        <div class="flex flex-col gap-3 border-b border-[var(--border)] pb-5 sm:flex-row sm:items-start sm:justify-between">
            <div class="flex items-start gap-3">
                <a
                    href="{{ $backUrl }}"
                    class="mt-0.5 flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-[var(--border)] bg-[var(--surface)] text-[var(--muted)] no-underline transition hover:border-violet-500 hover:text-violet-400"
                    aria-label="Back"
                >
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="15 18 9 12 15 6"/></svg>
                </a>
                <div>
                    @include('admin.partials.page_heading', [
                        'title' => $pageIsEdit ? 'Edit invoice' : 'New invoice',
                        'subtitle' => $subtitle,
                    ])
                </div>
            </div>
        </div>

        @if (session('error'))
            <div class="rounded-xl border border-red-500/30 bg-red-500/10 px-4 py-3 text-[13px] text-red-200" role="alert">
                {{ session('error') }}
            </div>
        @endif

        @if (! $hasInvoicesTable)
            <div class="rounded-xl border border-amber-500/30 bg-amber-500/10 px-5 py-4 text-[13px] text-amber-100" role="status">
                The <code class="rounded bg-black/20 px-1.5 py-0.5 text-[12px]">invoices</code> table is missing. Import your legacy schema before using this screen.
            </div>
        @endif

        <form
            x-ref="invoiceForm"
            method="post"
            action="{{ route('invoices.store') }}"
            class="space-y-5"
            @submit.prevent="onFormSubmit($event)"
        >
            @csrf
            @if ($pageIsEdit)
                <input type="hidden" name="edit_invoice_id" value="{{ (int) $editId }}">
            @endif
            <input type="hidden" name="confirm_duplicate_today" x-bind:value="confirmDuplicate ? 1 : 0">
            <input type="hidden" name="post_action" x-bind:value="postAction">

            <section class="overflow-hidden rounded-2xl border border-[var(--border)] bg-[var(--surface)]">
                <div class="flex items-center gap-3 border-b border-[var(--border)] px-5 py-4">
                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-sky-500/15 text-sky-300" aria-hidden="true">
                        <x-flowos-icon name="user" class="h-5 w-5" />
                    </span>
                    <div>
                        <h2 class="text-[13px] font-bold text-[var(--text)]">Customer &amp; division</h2>
                        <p class="text-[11px] text-[var(--muted)]">Who is this invoice for?</p>
                    </div>
                </div>
                <div class="space-y-5 p-5">
                    <div class="grid gap-5 md:grid-cols-2">
                        <div class="space-y-2">
                            <label class="text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Customer <span class="text-red-400">*</span></label>
                            <div class="relative" @click.outside="openResults = false">
                                <input
                                    type="search"
                                    x-show="showSearchInput"
                                    x-cloak
                                    x-model="query"
                                    autocomplete="off"
                                    placeholder="Search customer by name or mobile…"
                                    class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)] outline-none placeholder:text-[var(--muted)] focus:border-violet-500 focus:ring-2 focus:ring-violet-500/20"
                                >
                                <div
                                    x-show="!showSearchInput"
                                    x-cloak
                                    class="flex items-center justify-between gap-3 rounded-lg border border-violet-500/30 bg-violet-500/10 px-3 py-2.5"
                                >
                                    <div class="min-w-0">
                                        <div class="truncate text-[13px] font-semibold text-[var(--text)]" x-text="selectedName"></div>
                                        <div class="truncate text-[11px] text-[var(--muted)]" x-text="selectedSub"></div>
                                    </div>
                                    <button
                                        type="button"
                                        class="shrink-0 text-[12px] text-[var(--muted)] hover:text-[var(--text)]"
                                        x-show="!pageIsEdit"
                                        x-cloak
                                        @click="clearCustomer()"
                                    >✕</button>
                                </div>
                                <input type="hidden" name="customer_id" :value="customerId">
                                <div
                                    x-show="openResults && results.length"
                                    x-cloak
                                    x-transition
                                    class="absolute left-0 right-0 top-full z-30 mt-1 max-h-52 overflow-auto rounded-xl border border-[var(--border)] bg-[var(--surface2)] py-1 shadow-lg"
                                    role="listbox"
                                >
                                    <template x-for="row in results" :key="row.id">
                                        <button
                                            type="button"
                                            class="flex w-full flex-col border-b border-[var(--border)] px-3 py-2.5 text-left last:border-0 hover:bg-violet-500/10"
                                            @click="pickCustomer(row)"
                                        >
                                            <span class="text-[13px] font-semibold text-[var(--text)]" x-text="row.name"></span>
                                            <span class="text-[11px] text-[var(--muted)]" x-text="row.subtext || row.mobile"></span>
                                        </button>
                                    </template>
                                </div>
                                <span class="pointer-events-none absolute right-3 top-2.5 text-[11px] text-[var(--muted)]" x-show="loadingSearch" x-cloak>…</span>
                            </div>
                        </div>
                        <div class="space-y-2">
                            <label for="division_id" class="text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Division <span class="text-red-400">*</span></label>
                            <select
                                id="division_id"
                                name="division_id"
                                required
                                class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)] outline-none focus:border-violet-500 focus:ring-2 focus:ring-violet-500/20"
                            >
                                <option value="">— Select —</option>
                                @foreach ($divisions as $d)
                                    <option value="{{ $d['id'] }}" @selected((int) $fillDivisionId === (int) $d['id'])>
                                        {{ $d['short_code'] }} — {{ $d['name'] }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div class="grid gap-5 md:grid-cols-2">
                        <div class="space-y-2">
                            <label for="job_id" class="text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Linked job</label>
                            <input
                                type="number"
                                name="job_id"
                                id="job_id"
                                value="{{ $fillJobId ?: '' }}"
                                class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)] outline-none focus:border-violet-500 focus:ring-2 focus:ring-violet-500/20"
                                placeholder="Job ID (optional)"
                                min="0"
                            >
                            <p class="text-[10px] text-[var(--muted)]">Leave blank for walk-in / direct billing</p>
                        </div>
                        <div class="space-y-2">
                            <label for="payment_mode" class="text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Payment mode</label>
                            <select
                                name="payment_mode"
                                id="payment_mode"
                                class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)] outline-none focus:border-violet-500 focus:ring-2 focus:ring-violet-500/20"
                            >
                                <option value="cash" @selected($fillPaymentMode === 'cash')>Cash</option>
                                <option value="gpay" @selected($fillPaymentMode === 'gpay')>GPay (Customer)</option>
                                <option value="gpay_sir" @selected($fillPaymentMode === 'gpay_sir')>GPay (Sir)</option>
                                <option value="neft" @selected($fillPaymentMode === 'neft')>🏦 NEFT</option>
                                <option value="n_a" @selected($fillPaymentMode === 'n_a')>— N/A</option>
                                <option value="credit" @selected($fillPaymentMode === 'credit')>Credit</option>
                                <option value="mixed" @selected($fillPaymentMode === 'mixed')>🔀 Mixed</option>
                            </select>
                        </div>
                    </div>
                </div>
            </section>

            <section class="overflow-hidden rounded-2xl border border-[var(--border)] bg-[var(--surface)]">
                <div class="flex items-center gap-3 border-b border-[var(--border)] px-5 py-4">
                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-emerald-500/15 text-emerald-300" aria-hidden="true">
                        <x-flowos-icon name="package" class="h-5 w-5" />
                    </span>
                    <div>
                        <h2 class="text-[13px] font-bold text-[var(--text)]">Line items</h2>
                        <p class="text-[11px] text-[var(--muted)]">Parts, labour, services — add each separately</p>
                    </div>
                </div>
                <div class="space-y-4 p-5">
                    <div class="flowos-data-table__scroll">
                        <table class="w-full min-w-[640px] border-collapse text-[12px]">
                            <thead>
                                <tr class="border-b border-[var(--border)] text-left text-[10px] font-bold uppercase tracking-wider text-[var(--muted)]">
                                    <th class="w-[35%] pb-2 pr-2">Item / service</th>
                                    <th class="w-[8%] pb-2 pr-2">Qty</th>
                                    <th class="w-[13%] pb-2 pr-2">Vendor ₹</th>
                                    <th class="w-[13%] pb-2 pr-2">Selling ₹</th>
                                    <th class="w-[12%] pb-2 pr-2">Source</th>
                                    <th class="w-[10%] pb-2 pr-2 text-right">Total</th>
                                    <th class="w-[5%] pb-2"></th>
                                </tr>
                            </thead>
                            <tbody>
                                <template x-for="(row, idx) in items" :key="idx">
                                    <tr class="border-b border-[var(--border)] border-opacity-50">
                                        <td class="py-1.5 pr-2 align-top">
                                            <input
                                                type="text"
                                                :name="'item_name[]'"
                                                x-model="row.name"
                                                placeholder="e.g. CCTV Camera 2MP"
                                                class="w-full rounded-md border border-[var(--border)] bg-[var(--surface2)] px-2 py-1.5 text-[12px] text-[var(--text)] outline-none focus:border-violet-500"
                                                :required="idx === 0"
                                            >
                                        </td>
                                        <td class="py-1.5 pr-2 align-top">
                                            <input
                                                type="number"
                                                name="item_qty[]"
                                                x-model.number="row.qty"
                                                min="1"
                                                class="w-full rounded-md border border-[var(--border)] bg-[var(--surface2)] px-2 py-1.5 text-center text-[12px] outline-none focus:border-violet-500"
                                            >
                                        </td>
                                        <td class="py-1.5 pr-2 align-top">
                                            <input
                                                type="number"
                                                name="item_vendor[]"
                                                x-model.number="row.vendor"
                                                min="0"
                                                step="0.01"
                                                placeholder="0"
                                                class="w-full rounded-md border border-[var(--border)] bg-[var(--surface2)] px-2 py-1.5 text-[12px] outline-none focus:border-violet-500"
                                            >
                                        </td>
                                        <td class="py-1.5 pr-2 align-top">
                                            <input
                                                type="number"
                                                name="item_selling[]"
                                                x-model.number="row.selling"
                                                min="0"
                                                step="0.01"
                                                placeholder="0"
                                                required
                                                class="w-full rounded-md border border-[var(--border)] bg-[var(--surface2)] px-2 py-1.5 text-[12px] outline-none focus:border-violet-500"
                                            >
                                        </td>
                                        <td class="py-1.5 pr-2 align-top">
                                            <select
                                                :name="'item_source[]'"
                                                x-model="row.source"
                                                class="w-full rounded-md border border-[var(--border)] bg-[var(--surface2)] px-1.5 py-1.5 text-[11px] outline-none focus:border-violet-500"
                                            >
                                                <option value="vendor">Vendor</option>
                                                <option value="stock">Stock</option>
                                                <option value="exchange">Exchange</option>
                                            </select>
                                        </td>
                                        <td class="py-1.5 pr-2 text-right align-middle">
                                            <span class="whitespace-nowrap font-bold text-[var(--text)]" x-text="fmtInr(lineTotal(row))"></span>
                                        </td>
                                        <td class="py-1.5 align-middle">
                                            <button
                                                type="button"
                                                class="rounded px-2 py-1 text-[var(--muted)] hover:bg-red-500/10 hover:text-red-300"
                                                @click="removeRow(idx)"
                                            >✕</button>
                                        </td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                    </div>
                    <button
                        type="button"
                        class="w-full rounded-xl border border-dashed border-violet-500/40 bg-violet-500/5 py-2.5 text-[12px] font-semibold text-violet-300 transition hover:bg-violet-500/10"
                        @click="addRow()"
                    >
                        ＋ Add item
                    </button>

                    <div class="rounded-xl border border-[var(--border)] bg-[var(--surface2)] p-4">
                        <div class="flex justify-between border-b border-[var(--border)] border-opacity-50 py-1.5 text-[13px] first:pt-0">
                            <span class="text-[var(--muted)]">Vendor total (cost)</span>
                            <span class="font-medium text-[var(--text)]" x-text="fmtInr(vendorTotal)"></span>
                        </div>
                        <div class="flex justify-between py-1.5 text-[13px]">
                            <span class="text-[var(--muted)]">Subtotal (selling)</span>
                            <span class="font-medium text-[var(--text)]" x-text="fmtInr(subtotal)"></span>
                        </div>
                        <div class="flex justify-between py-1.5 text-[13px]">
                            <span class="text-[var(--muted)]">Margin</span>
                            <span
                                class="font-medium"
                                :class="margin >= 0 ? 'text-emerald-300' : 'text-red-300'"
                                x-text="fmtInr(margin)"
                            ></span>
                        </div>
                        <div class="flex justify-between py-1.5 text-[13px]" x-show="gstAmount > 0" x-cloak>
                            <span class="text-[var(--muted)]">GST</span>
                            <span class="font-medium text-[var(--text)]" x-text="fmtInr(gstAmount)"></span>
                        </div>
                        <div class="mt-2 flex justify-between border-t border-[var(--border)] pt-3 text-[15px] font-extrabold">
                            <span class="text-[var(--muted)]">Final total</span>
                            <span class="text-sky-300" x-text="fmtInr(finalTotal)"></span>
                        </div>
                    </div>
                </div>
            </section>

            <section class="overflow-hidden rounded-2xl border border-[var(--border)] bg-[var(--surface)]">
                <div class="flex items-center gap-3 border-b border-[var(--border)] px-5 py-4">
                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-amber-500/15 text-lg" aria-hidden="true">💰</span>
                    <div>
                        <h2 class="text-[13px] font-bold text-[var(--text)]">GST &amp; payment</h2>
                    </div>
                </div>
                <div class="p-5">
                    <div class="grid gap-5 lg:grid-cols-3">
                        <div class="space-y-2">
                            <label for="gst_type" class="text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">GST</label>
                            <select
                                id="gst_type"
                                name="gst_type"
                                x-model="gstType"
                                class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)] outline-none focus:border-violet-500 focus:ring-2 focus:ring-violet-500/20"
                            >
                                <option value="none">No GST</option>
                                <option value="18_added">+18% GST</option>
                                <option value="18_deducted">18% included (deduct)</option>
                            </select>
                        </div>
                        <div class="space-y-2">
                            <label for="amount_paid" class="text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Amount collected now</label>
                            <input
                                type="number"
                                name="amount_paid"
                                id="amount_paid"
                                x-model.number="amountPaid"
                                min="0"
                                step="0.01"
                                placeholder="0"
                                @if ($pageIsEdit)
                                    readonly
                                    title="Collected amount is managed from the invoice list (Update payment)."
                                @endif
                                class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)] outline-none focus:border-violet-500 focus:ring-2 focus:ring-violet-500/20 @if($pageIsEdit) cursor-not-allowed opacity-90 @endif"
                            >
                            <p class="text-[10px] text-[var(--muted)]">
                                @if ($pageIsEdit)
                                    Locked while editing — record extra payments from All Invoices.
                                @else
                                    0 = credit / will pay later
                                @endif
                            </p>
                        </div>
                        <div class="space-y-2">
                            <span class="text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Balance due</span>
                            <div
                                class="rounded-lg border border-[var(--border)] bg-[var(--surface)] px-3 py-2.5 text-[13px] font-bold"
                                :class="balanceDue > 0 ? 'text-red-300' : 'text-emerald-300'"
                                x-text="balanceDue > 0 ? fmtInr(balanceDue) : '✓ Fully paid'"
                            ></div>
                        </div>
                    </div>
                    <div class="mt-5 space-y-2">
                        <label for="notes" class="text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Notes</label>
                        <textarea
                            name="notes"
                            id="notes"
                            rows="3"
                            placeholder="Any notes for this invoice…"
                            class="w-full resize-y rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)] outline-none placeholder:text-[var(--muted)] focus:border-violet-500 focus:ring-2 focus:ring-violet-500/20"
                        >{{ old('notes', $fillNotes) }}</textarea>
                    </div>
                </div>
            </section>

            <div class="flex flex-wrap gap-3">
                <button
                    type="button"
                    class="inline-flex items-center justify-center rounded-xl bg-gradient-to-br from-violet-500 to-violet-700 px-6 py-2.5 text-[13px] font-bold text-white shadow-sm transition hover:opacity-95"
                    @click="submitWithAction('save')"
                >
                    💾 Save
                </button>
                <button
                    type="button"
                    class="inline-flex items-center justify-center rounded-xl bg-gradient-to-br from-slate-600 to-slate-800 px-6 py-2.5 text-[13px] font-bold text-white shadow-sm transition hover:opacity-95"
                    @click="submitWithAction('print')"
                >
                    🖨 Print
                </button>
                <a
                    href="{{ $backUrl }}"
                    class="inline-flex items-center justify-center rounded-xl border border-[var(--border)] bg-transparent px-5 py-2.5 text-[13px] font-semibold text-[var(--muted)] no-underline transition hover:border-[var(--accent-border)] hover:text-[var(--text)]"
                >
                    Cancel
                </a>
            </div>
        </form>

        <dialog
            x-ref="dupDialog"
            class="w-full max-w-md rounded-2xl border border-[var(--border)] bg-[var(--surface)] p-6 text-[var(--text)] shadow-2xl backdrop:bg-black/50"
            @click.self="$refs.dupDialog.close()"
        >
            <h2 class="text-base font-bold">Invoice already created today</h2>
            <p class="mt-2 text-[13px] text-[var(--muted)]">This customer already has at least one invoice dated today. Choose how to continue:</p>
            <ul class="my-4 list-disc space-y-1 pl-5 text-[13px] text-[var(--text)]">
                <template x-for="row in dupRows" :key="row.id">
                    <li><strong x-text="row.invoice_number || ('#' + row.id)"></strong></li>
                </template>
            </ul>
            <div class="flex flex-col gap-2">
                <button
                    type="button"
                    class="rounded-xl border border-[var(--border)] bg-[var(--surface2)] py-2.5 text-[13px] font-semibold text-[var(--text)]"
                    @click="goEditTodayInvoice()"
                >
                    Update today’s invoice
                </button>
                <button
                    type="button"
                    class="rounded-xl bg-gradient-to-br from-violet-500 to-violet-700 py-2.5 text-[13px] font-bold text-white"
                    @click="confirmDuplicateAnyway()"
                >
                    Create new invoice anyway
                </button>
                <button
                    type="button"
                    class="rounded-xl border border-transparent py-2.5 text-[13px] font-semibold text-[var(--muted)] hover:text-[var(--text)]"
                    @click="$refs.dupDialog.close()"
                >
                    Cancel
                </button>
            </div>
        </dialog>
    </div>
@endsection
