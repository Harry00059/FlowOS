<script setup>
import { Link, usePage } from '@inertiajs/vue3';
import { onClickOutside } from '@vueuse/core';
import { computed, ref } from 'vue';
import AppShell from '../../Layouts/AppShell.vue';
import { useCpInvoiceForm } from '../../composables/useCpInvoiceForm';

const page = usePage();
const p = computed(() => page.props);

const {
    query,
    results,
    openResults,
    loadingSearch,
    customerId,
    selectedName,
    selectedSub,
    showSearchInput,
    confirmDuplicate,
    postAction,
    printingCost,
    customerCost,
    gstType,
    amountPaid,
    notes,
    dupRows,
    invoiceForm,
    dupDialog,
    fmtInr,
    margin,
    gstAmount,
    finalTotal,
    balanceDue,
    pickCustomer,
    clearCustomer,
    submitWithAction,
    onFormSubmit,
    confirmDuplicateAnyway,
} = useCpInvoiceForm(page.props.internalUrls || {}, {
    initialCustomer: page.props.initialCustomer,
    fillPrinting: page.props.fillPrinting,
    fillCustomerCost: page.props.fillCustomerCost,
    fillGstType: page.props.fillGstType,
    fillAmountPaid: page.props.fillAmountPaid,
    fillNotes: page.props.fillNotes,
});

const searchBoxRef = ref(null);
onClickOutside(searchBoxRef, () => {
    openResults.value = false;
});

const jobId = ref(page.props.fillJobId ? String(page.props.fillJobId) : '');
const paymentMode = ref(page.props.fillPaymentMode || 'cash');

const segments = computed(() => p.value.cpInvoiceBreadcrumbSegments || []);
const storeUrl = computed(() => p.value.internalUrls?.invoicesCpStore || '/invoices/cp');
const shellTitle = 'New CP invoice';

function closeDup() {
    dupDialog.value?.close?.();
}
</script>

<template>
    <AppShell :title="shellTitle">
        <div class="space-y-6">
            <nav class="flex flex-wrap items-center gap-2 text-[11px] text-[var(--muted)]">
                <Link :href="p.breadcrumbRootUrl" class="hover:text-[var(--text)]">{{ p.breadcrumbRootLabel }}</Link>
                <template v-for="(seg, si) in segments" :key="si">
                    <span aria-hidden="true">/</span>
                    <Link v-if="seg.url" :href="seg.url" class="hover:text-[var(--text)]">{{ seg.label }}</Link>
                    <span v-else class="text-[var(--text)]">{{ seg.label }}</span>
                </template>
            </nav>

            <div class="flex flex-col gap-3 border-b border-[var(--border)] pb-5 sm:flex-row sm:items-start sm:justify-between">
                <div class="flex items-start gap-3">
                    <Link
                        :href="p.backUrl"
                        class="mt-0.5 flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-[var(--border)] bg-[var(--surface)] text-[var(--muted)] no-underline transition hover:border-violet-500 hover:text-violet-400"
                        aria-label="Back"
                    >
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <polyline points="15 18 9 12 15 6" />
                        </svg>
                    </Link>
                    <div>
                        <h1 class="text-lg font-bold text-[var(--text)]">New CP invoice</h1>
                        <p class="mt-1 text-[12px] text-[var(--muted)]">{{ p.cpInvoicePageSubtitle }}</p>
                        <span
                            class="mt-2 inline-flex items-center gap-1.5 rounded-full bg-violet-500/15 px-2.5 py-1 text-[11px] font-bold text-violet-300 ring-1 ring-violet-500/25"
                        >
                            Cards &amp; Printing
                        </span>
                    </div>
                </div>
            </div>

            <div v-if="page.props.flash?.error" class="rounded-xl border border-red-500/30 bg-red-500/10 px-4 py-3 text-[13px] text-red-200" role="alert">
                {{ page.props.flash.error }}
            </div>

            <div v-if="!p.hasInvoicesTable" class="rounded-xl border border-amber-500/30 bg-amber-500/10 px-5 py-4 text-[13px] text-amber-100" role="status">
                The <code class="rounded bg-black/20 px-1.5 py-0.5 text-[12px]">invoices</code> table is missing. Import your legacy schema before using this screen.
            </div>

            <form ref="invoiceForm" method="post" :action="storeUrl" class="space-y-5" @submit="onFormSubmit">
                <input type="hidden" name="_token" :value="page.props.csrf_token" />
                <input type="hidden" name="confirm_duplicate_today" :value="confirmDuplicate ? 1 : 0" />
                <input type="hidden" name="post_action" :value="postAction" />

                <section class="overflow-hidden rounded-2xl border border-[var(--border)] bg-[var(--surface)]">
                    <div class="flex items-center gap-3 border-b border-[var(--border)] px-5 py-4">
                        <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-sky-500/15 text-sky-300" aria-hidden="true">👤</span>
                        <div>
                            <h2 class="text-[13px] font-bold text-[var(--text)]">Customer &amp; division</h2>
                            <p class="text-[11px] text-[var(--muted)]">Who is this invoice for?</p>
                        </div>
                    </div>
                    <div class="space-y-5 p-5">
                        <div class="grid gap-5 md:grid-cols-2">
                            <div class="space-y-2">
                                <label class="text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Customer <span class="text-red-400">*</span></label>
                                <div ref="searchBoxRef" class="relative">
                                    <input
                                        v-show="showSearchInput"
                                        v-model="query"
                                        type="search"
                                        autocomplete="off"
                                        class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)] outline-none placeholder:text-[var(--muted)] focus:border-violet-500 focus:ring-2 focus:ring-violet-500/20"
                                        placeholder="Search customer by name or mobile…"
                                    />
                                    <div
                                        v-show="!showSearchInput"
                                        class="flex items-center justify-between gap-3 rounded-lg border border-violet-500/30 bg-violet-500/10 px-3 py-2.5"
                                    >
                                        <div class="min-w-0">
                                            <div class="truncate text-[13px] font-semibold text-[var(--text)]">{{ selectedName }}</div>
                                            <div class="truncate text-[11px] text-[var(--muted)]">{{ selectedSub }}</div>
                                        </div>
                                        <button type="button" class="shrink-0 text-[12px] text-[var(--muted)] hover:text-[var(--text)]" @click="clearCustomer">✕</button>
                                    </div>
                                    <input type="hidden" name="customer_id" :value="customerId" />
                                    <div
                                        v-show="openResults && results.length"
                                        class="absolute left-0 right-0 top-full z-30 mt-1 max-h-52 overflow-auto rounded-xl border border-[var(--border)] bg-[var(--surface2)] py-1 shadow-lg"
                                        role="listbox"
                                    >
                                        <button
                                            v-for="row in results"
                                            :key="row.id"
                                            type="button"
                                            class="flex w-full flex-col border-b border-[var(--border)] px-3 py-2.5 text-left last:border-0 hover:bg-violet-500/10"
                                            @click="pickCustomer(row)"
                                        >
                                            <span class="text-[13px] font-semibold text-[var(--text)]">{{ row.name }}</span>
                                            <span class="text-[11px] text-[var(--muted)]">{{ row.subtext || row.mobile }}</span>
                                        </button>
                                    </div>
                                    <span v-show="loadingSearch" class="pointer-events-none absolute right-3 top-2.5 text-[11px] text-[var(--muted)]">…</span>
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
                                    <option :value="String(p.cpDivisionId)" selected>CP — {{ p.cpDivisionName }}</option>
                                </select>
                            </div>
                        </div>
                        <div class="grid gap-5 md:grid-cols-2">
                            <div class="space-y-2">
                                <label for="job_id" class="text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Linked job</label>
                                <input
                                    id="job_id"
                                    v-model="jobId"
                                    type="number"
                                    name="job_id"
                                    min="0"
                                    class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)] outline-none focus:border-violet-500 focus:ring-2 focus:ring-violet-500/20"
                                    placeholder="Job ID (optional)"
                                />
                                <p class="text-[10px] text-[var(--muted)]">Prefilled when opened from a CP job</p>
                            </div>
                            <div class="space-y-2">
                                <label for="payment_mode" class="text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Payment method</label>
                                <select
                                    id="payment_mode"
                                    v-model="paymentMode"
                                    name="payment_mode"
                                    class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)] outline-none focus:border-violet-500 focus:ring-2 focus:ring-violet-500/20"
                                >
                                    <option value="cash">Cash</option>
                                    <option value="gpay">GPay (Customer)</option>
                                    <option value="gpay_sir">GPay (Sir)</option>
                                    <option value="neft">🏦 NEFT</option>
                                    <option value="n_a">— N/A</option>
                                    <option value="credit">Credit</option>
                                    <option value="mixed">🔀 Mixed</option>
                                </select>
                            </div>
                        </div>
                    </div>
                </section>

                <section class="overflow-hidden rounded-2xl border border-[var(--border)] bg-[var(--surface)]">
                    <div class="flex items-center gap-3 border-b border-[var(--border)] px-5 py-4">
                        <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-violet-500/15 text-lg" aria-hidden="true">🖨</span>
                        <div>
                            <h2 class="text-[13px] font-bold text-[var(--text)]">CP printing &amp; pricing</h2>
                            <p class="text-[11px] text-[var(--muted)]">Cost to you vs price to customer (single line)</p>
                        </div>
                    </div>
                    <div class="space-y-5 p-5">
                        <div class="grid gap-5 md:grid-cols-2">
                            <div class="space-y-2">
                                <label for="printing_cost" class="text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Printing cost (₹) <span class="text-red-400">*</span></label>
                                <input
                                    id="printing_cost"
                                    v-model.number="printingCost"
                                    type="number"
                                    name="printing_cost"
                                    min="0"
                                    step="0.01"
                                    required
                                    class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)] outline-none focus:border-violet-500 focus:ring-2 focus:ring-violet-500/20"
                                />
                                <p class="text-[10px] text-[var(--muted)]">Your vendor / press cost</p>
                            </div>
                            <div class="space-y-2">
                                <label for="customer_cost" class="text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Customer cost (₹) <span class="text-red-400">*</span></label>
                                <input
                                    id="customer_cost"
                                    v-model.number="customerCost"
                                    type="number"
                                    name="customer_cost"
                                    min="0"
                                    step="0.01"
                                    required
                                    class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)] outline-none focus:border-violet-500 focus:ring-2 focus:ring-violet-500/20"
                                />
                                <p class="text-[10px] text-[var(--muted)]">Price to customer before GST</p>
                            </div>
                        </div>

                        <div class="rounded-xl border border-[var(--border)] bg-[var(--surface2)] p-4">
                            <div class="flex justify-between border-b border-[var(--border)] border-opacity-50 py-1.5 text-[13px] first:pt-0">
                                <span class="text-[var(--muted)]">Printing cost</span>
                                <span class="font-medium text-[var(--text)]">{{ fmtInr(printingCost) }}</span>
                            </div>
                            <div class="flex justify-between py-1.5 text-[13px]">
                                <span class="text-[var(--muted)]">Customer cost (subtotal)</span>
                                <span class="font-medium text-[var(--text)]">{{ fmtInr(customerCost) }}</span>
                            </div>
                            <div class="flex justify-between py-1.5 text-[13px]">
                                <span class="text-[var(--muted)]">Margin</span>
                                <span class="font-medium" :class="margin >= 0 ? 'text-emerald-300' : 'text-red-300'">{{ fmtInr(margin) }}</span>
                            </div>
                            <div v-show="gstAmount > 0" class="flex justify-between py-1.5 text-[13px]">
                                <span class="text-[var(--muted)]">GST</span>
                                <span class="font-medium text-[var(--text)]">{{ fmtInr(gstAmount) }}</span>
                            </div>
                            <div class="mt-2 flex justify-between border-t border-[var(--border)] pt-3 text-[15px] font-extrabold">
                                <span class="text-[var(--muted)]">Final total</span>
                                <span class="text-violet-300">{{ fmtInr(finalTotal) }}</span>
                            </div>
                        </div>

                        <div class="space-y-2">
                            <label for="notes" class="text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Printing details (notes) <span class="text-red-400">*</span></label>
                            <textarea
                                id="notes"
                                v-model="notes"
                                name="notes"
                                required
                                rows="4"
                                placeholder="Paper, size, qty, finishing, delivery — required for CP invoices"
                                class="w-full resize-y rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)] outline-none placeholder:text-[var(--muted)] focus:border-violet-500 focus:ring-2 focus:ring-violet-500/20"
                            />
                            <p class="text-[10px] text-[var(--muted)]">Mandatory. Shown on invoice where notes appear.</p>
                        </div>
                    </div>
                </section>

                <section class="overflow-hidden rounded-2xl border border-[var(--border)] bg-[var(--surface)]">
                    <div class="flex items-center gap-3 border-b border-[var(--border)] px-5 py-4">
                        <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-amber-500/15 text-lg" aria-hidden="true">💰</span>
                        <div>
                            <h2 class="text-[13px] font-bold text-[var(--text)]">GST &amp; payment</h2>
                            <p class="text-[11px] text-[var(--muted)]">Same as GC invoice</p>
                        </div>
                    </div>
                    <div class="p-5">
                        <div class="grid gap-5 lg:grid-cols-3">
                            <div class="space-y-2">
                                <label for="gst_type" class="text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">GST</label>
                                <select
                                    id="gst_type"
                                    v-model="gstType"
                                    name="gst_type"
                                    class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)] outline-none focus:border-violet-500 focus:ring-2 focus:ring-violet-500/20"
                                >
                                    <option value="none">No GST</option>
                                    <option value="18_added">+18% GST</option>
                                    <option value="18_deducted">18% included (deduct)</option>
                                </select>
                            </div>
                            <div class="space-y-2">
                                <label for="amount_paid" class="text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Advance / amount collected</label>
                                <input
                                    id="amount_paid"
                                    v-model.number="amountPaid"
                                    type="number"
                                    name="amount_paid"
                                    min="0"
                                    step="0.01"
                                    placeholder="0"
                                    class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)] outline-none focus:border-violet-500 focus:ring-2 focus:ring-violet-500/20"
                                />
                                <p class="text-[10px] text-[var(--muted)]">0 = credit / pay later</p>
                            </div>
                            <div class="space-y-2">
                                <span class="text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Balance due</span>
                                <div
                                    class="rounded-lg border border-[var(--border)] bg-[var(--surface)] px-3 py-2.5 text-[13px] font-bold"
                                    :class="balanceDue > 0 ? 'text-red-300' : 'text-emerald-300'"
                                >
                                    {{ balanceDue > 0 ? fmtInr(balanceDue) : '✓ Fully paid' }}
                                </div>
                            </div>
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
                    <Link
                        :href="p.backUrl"
                        class="inline-flex items-center justify-center rounded-xl border border-[var(--border)] bg-transparent px-5 py-2.5 text-[13px] font-semibold text-[var(--muted)] no-underline transition hover:border-[var(--accent-border)] hover:text-[var(--text)]"
                    >
                        Cancel
                    </Link>
                </div>
            </form>

            <dialog
                ref="dupDialog"
                class="w-full max-w-md rounded-2xl border border-[var(--border)] bg-[var(--surface)] p-6 text-[var(--text)] shadow-2xl backdrop:bg-black/50"
                @click.self="closeDup"
            >
                <h2 class="text-base font-bold">Invoice already created today</h2>
                <p class="mt-2 text-[13px] text-[var(--muted)]">This customer already has at least one invoice dated today.</p>
                <ul class="my-4 list-disc space-y-1 pl-5 text-[13px] text-[var(--text)]">
                    <li v-for="row in dupRows" :key="row.id">
                        <strong>{{ row.invoice_number || `#${row.id}` }}</strong>
                    </li>
                </ul>
                <div class="flex flex-col gap-2">
                    <button
                        type="button"
                        class="rounded-xl bg-gradient-to-br from-violet-500 to-violet-700 py-2.5 text-[13px] font-bold text-white"
                        @click="confirmDuplicateAnyway"
                    >
                        Create new invoice anyway
                    </button>
                    <button
                        type="button"
                        class="rounded-xl border border-[var(--border)] bg-[var(--surface2)] py-2.5 text-[13px] font-semibold text-[var(--text)]"
                        @click="closeDup"
                    >
                        Cancel
                    </button>
                </div>
            </dialog>
        </div>
    </AppShell>
</template>
