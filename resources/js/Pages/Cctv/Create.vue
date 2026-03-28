<script setup>
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppShell from '../../Layouts/AppShell.vue';
import { useCctvQuotationCreate } from '../../composables/useCctvQuotationCreate';

const page = usePage();

const props = defineProps({
    hasTable: { type: Boolean, default: true },
    gcDivisionId: { type: Number, default: 1 },
    preJob: { type: Object, default: null },
    preJobId: { type: Number, default: 0 },
    customerId: { type: Number, default: 0 },
    customerName: { type: String, default: '' },
    breadcrumbRoot: { type: String, default: '/' },
    defaultValidUntil: { type: String, default: '' },
    routes: { type: Object, default: () => ({}) },
});

const csrf = computed(() => page.props.csrf_token || '');

const {
    customerId: custId,
    customerName: custName,
    customerSearch,
    customerResults,
    customerResultsOpen,
    targetProfit,
    advance,
    validUntil,
    notes,
    rows,
    sCost,
    sSelling,
    sTargetProfit,
    sAdvance,
    sBalance,
    previewMeta,
    addRow,
    removeRow,
    clearCustomer,
    onCustomerInput,
    pickCustomer,
    onItemNameInput,
    pickItemAc,
} = useCctvQuotationCreate(props, () => csrf.value);

const breadcrumbs = computed(() => [
    { label: 'Home', href: props.breadcrumbRoot },
    { label: 'CCTV quotations', href: props.routes.index },
    { label: 'New quotation' },
]);

const jobIdHidden = computed(() => (props.preJob ? Number(props.preJob.id) || '' : ''));

function submitForm(e) {
    e.preventDefault();
    const id = Number(custId.value) || 0;
    if (id < 1) {
        window.alert('Please select a customer.');
        return;
    }
    const hasLine = rows.value.some((r) => {
        const name = (r.name || '').trim();
        const vendor = Number(r.vendor) || 0;
        return name !== '' && vendor > 0;
    });
    if (!hasLine) {
        window.alert('Add at least one item with name and vendor price.');
        return;
    }

    router.post(props.routes.store, {
        customer_id: id,
        job_id: jobIdHidden.value ? Number(jobIdHidden.value) : null,
        division_id: props.gcDivisionId,
        target_profit: Number(targetProfit.value) || 20,
        advance: Number(advance.value) || 0,
        valid_until: validUntil.value || null,
        notes: notes.value || '',
        item_name: rows.value.map((r) => r.name || ''),
        item_qty: rows.value.map((r) => r.qty),
        item_vendor: rows.value.map((r) => r.vendor),
    });
}
</script>

<template>
    <div>
        <Head title="CCTV quotation — New — SST Ventures OS" />

        <AppShell title="New CCTV quotation" :breadcrumbs="breadcrumbs">
            <div class="space-y-6">
                <div class="flex flex-col gap-3 border-b border-[var(--border)] pb-5 sm:flex-row sm:items-start sm:justify-between">
                    <div class="flex items-start gap-3">
                        <Link
                            :href="routes.index"
                            class="mt-0.5 flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-[var(--border)] bg-[var(--surface)] text-[var(--muted)] no-underline transition hover:border-violet-500 hover:text-violet-400"
                            aria-label="Back"
                        >
                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <polyline points="15 18 9 12 15 6" />
                            </svg>
                        </Link>
                        <div>
                            <h1 class="text-xl font-extrabold text-[var(--text)]">AI margin aligner calculator</h1>
                            <p class="mt-1 text-[13px] text-[var(--muted)]">CCTV installation · GC division · smart margin pricing</p>
                        </div>
                    </div>
                </div>

                <div v-if="page.props.flash?.error" class="rounded-xl border border-red-500/30 bg-red-500/10 px-4 py-3 text-[13px] text-red-200" role="alert">
                    {{ page.props.flash.error }}
                </div>

                <div v-if="!hasTable" class="rounded-xl border border-amber-500/30 bg-amber-500/10 px-5 py-4 text-[13px] text-amber-100" role="status">
                    The CCTV quotation tables are missing. Run
                    <code class="rounded bg-black/20 px-1.5 py-0.5 text-[12px]">php artisan migrate</code>
                    .
                </div>

                <form v-else class="grid gap-6 lg:grid-cols-[1fr_320px] lg:items-start" @submit="submitForm">
                    <input type="hidden" name="customer_id" :value="custId" />

                    <div class="space-y-5">
                        <div class="rounded-2xl border border-[var(--border)] bg-[var(--surface)] p-5">
                            <h2 class="text-[11px] font-bold uppercase tracking-wider text-[var(--muted)]">Customer &amp; job</h2>
                            <template v-if="Number(customerId) > 0">
                                <div class="mt-4 grid gap-4 sm:grid-cols-2">
                                    <div>
                                        <label class="block text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Customer</label>
                                        <input
                                            type="text"
                                            class="mt-1 w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2 text-[14px] text-[var(--text)]"
                                            :value="customerName"
                                            readonly
                                            disabled
                                        />
                                    </div>
                                    <div v-if="preJob">
                                        <label class="block text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Job</label>
                                        <input
                                            type="text"
                                            class="mt-1 w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2 text-[14px] text-[var(--text)]"
                                            :value="`${preJob.job_number || ''} — ${preJob.service_type || ''}`"
                                            readonly
                                            disabled
                                        />
                                    </div>
                                </div>
                            </template>
                            <div v-else class="mt-4">
                                <label class="block text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]"
                                    >Customer <span class="text-red-400">*</span></label
                                >
                                <div class="relative mt-1">
                                    <input
                                        v-model="customerSearch"
                                        type="text"
                                        class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2 text-[14px] text-[var(--text)]"
                                        placeholder="Search by name or mobile…"
                                        autocomplete="off"
                                        @input="onCustomerInput"
                                    />
                                    <div
                                        v-show="customerResultsOpen && customerResults.length"
                                        class="absolute left-0 right-0 z-[200] mt-1 max-h-48 overflow-y-auto rounded-lg border border-[var(--border)] bg-[var(--surface2)] shadow-lg"
                                    >
                                        <button
                                            v-for="c in customerResults"
                                            :key="c.id"
                                            type="button"
                                            class="block w-full border-0 bg-transparent px-3 py-2 text-left text-[13px] text-[var(--text)] hover:bg-[var(--surface)]"
                                            @click="pickCustomer(c)"
                                        >
                                            {{ c.name }}
                                            <span v-if="c.mobile" class="text-[var(--muted)]"> · {{ c.mobile }}</span>
                                        </button>
                                    </div>
                                </div>
                                <div
                                    v-show="custId"
                                    class="mt-3 rounded-lg border border-violet-500/30 bg-violet-500/10 px-3 py-2 text-[13px] text-violet-100"
                                >
                                    {{ custName }}
                                    <button type="button" class="ml-2 text-[12px] text-[var(--muted)] hover:text-[var(--text)]" @click="clearCustomer">Clear</button>
                                </div>
                            </div>
                        </div>

                        <div class="rounded-2xl border border-[var(--border)] bg-[var(--surface)] p-5">
                            <h2 class="text-[11px] font-bold uppercase tracking-wider text-[var(--muted)]">Target profit %</h2>
                            <p class="mt-1 text-[12px] text-[var(--muted)]">Margin engine distributes selling prices to reach this target on equipment cost.</p>
                            <input
                                v-model.number="targetProfit"
                                type="number"
                                min="0"
                                max="100"
                                step="0.5"
                                class="mt-3 w-full max-w-[200px] rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2 text-[14px] text-[var(--text)]"
                            />
                        </div>

                        <div class="rounded-2xl border border-[var(--border)] bg-[var(--surface)] p-5">
                            <h2 class="text-[11px] font-bold uppercase tracking-wider text-[var(--muted)]">Line items</h2>
                            <p class="mt-1 text-[12px] text-[var(--muted)]">Enter vendor price per unit. Live preview uses the same margin engine as save.</p>

                            <div
                                class="mt-4 grid grid-cols-2 text-[10px] font-bold uppercase tracking-wide text-[var(--muted)] sm:grid-cols-[minmax(0,2fr)_72px_88px_88px_72px_36px] sm:gap-2"
                            >
                                <span class="col-span-2 sm:col-span-1">Item</span>
                                <span>Qty</span>
                                <span>Vendor ₹</span>
                                <span class="hidden sm:inline">Est. sell</span>
                                <span class="hidden sm:inline">Margin</span>
                                <span class="hidden sm:inline" />
                            </div>

                            <div class="mt-2 space-y-2">
                                <div
                                    v-for="(row, i) in rows"
                                    :key="i"
                                    class="grid grid-cols-2 gap-2 sm:grid-cols-[minmax(0,2fr)_72px_88px_88px_72px_36px] sm:items-end"
                                >
                                    <div class="relative col-span-2 sm:col-span-1">
                                        <input
                                            v-model="row.name"
                                            type="text"
                                            class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-2 py-1.5 text-[13px] text-[var(--text)]"
                                            placeholder="e.g. 2MP Dome Camera"
                                            autocomplete="off"
                                            @input="onItemNameInput(i, $event)"
                                        />
                                        <div
                                            v-if="row._ac && row._ac.length"
                                            class="absolute left-0 right-0 z-[100] mt-1 max-h-40 overflow-y-auto rounded-lg border border-[var(--border)] bg-[var(--surface2)] shadow-lg"
                                        >
                                            <button
                                                v-for="(sug, si) in row._ac"
                                                :key="si"
                                                type="button"
                                                class="block w-full border-0 bg-transparent px-2 py-1.5 text-left text-[12px] hover:bg-[var(--surface)]"
                                                @click="pickItemAc(i, sug)"
                                            >
                                                {{ typeof sug === 'string' ? sug : sug.label || sug.name || sug }}
                                            </button>
                                        </div>
                                    </div>
                                    <input
                                        v-model.number="row.qty"
                                        type="number"
                                        min="0.1"
                                        step="0.1"
                                        class="rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-2 py-1.5 text-[13px]"
                                    />
                                    <input
                                        v-model.number="row.vendor"
                                        type="number"
                                        min="0"
                                        step="0.01"
                                        class="rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-2 py-1.5 text-[13px]"
                                        placeholder="0"
                                    />
                                    <span class="hidden text-[12px] font-semibold text-[var(--muted)] sm:block">{{ row.est }}</span>
                                    <span class="hidden text-[12px] font-semibold text-[var(--muted)] sm:block">{{ row.headroom }}</span>
                                    <button
                                        type="button"
                                        class="flex h-9 w-9 items-center justify-center rounded-lg border border-[var(--border)] bg-[var(--surface2)] text-[var(--muted)] hover:border-red-500/40 hover:text-red-300"
                                        title="Remove"
                                        @click="removeRow(i)"
                                    >
                                        ×
                                    </button>
                                </div>
                            </div>
                            <button
                                type="button"
                                class="mt-3 w-full rounded-lg border border-dashed border-[var(--border)] py-2 text-[12px] font-semibold text-[var(--muted)] hover:border-violet-500/40 hover:text-violet-200"
                                @click="addRow"
                            >
                                + Add item
                            </button>
                        </div>

                        <div class="rounded-2xl border border-[var(--border)] bg-[var(--surface)] p-5">
                            <h2 class="text-[11px] font-bold uppercase tracking-wider text-[var(--muted)]">Advance &amp; validity</h2>
                            <div class="mt-4 grid gap-4 md:grid-cols-3">
                                <div>
                                    <label class="block text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Advance (₹)</label>
                                    <input
                                        v-model.number="advance"
                                        type="number"
                                        min="0"
                                        step="0.01"
                                        class="mt-1 w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2 text-[14px]"
                                    />
                                </div>
                                <div>
                                    <label class="block text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Valid until</label>
                                    <input
                                        v-model="validUntil"
                                        type="date"
                                        class="mt-1 w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2 text-[14px]"
                                    />
                                </div>
                                <div>
                                    <label class="block text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Notes</label>
                                    <input
                                        v-model="notes"
                                        type="text"
                                        class="mt-1 w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2 text-[14px]"
                                        placeholder="Special instructions…"
                                    />
                                </div>
                            </div>
                        </div>

                        <div class="flex flex-wrap gap-3">
                            <button
                                type="submit"
                                class="rounded-xl bg-gradient-to-r from-[#FFEE32] to-amber-600 px-6 py-3 text-[14px] font-bold text-neutral-900 shadow-lg shadow-amber-500/20 hover:brightness-105"
                            >
                                Save quotation
                            </button>
                            <Link :href="routes.index" class="rounded-xl border border-[var(--border)] px-5 py-3 text-[13px] font-semibold text-[var(--muted)] no-underline hover:text-[var(--text)]"
                                >Cancel</Link
                            >
                        </div>
                    </div>

                    <aside class="space-y-4 rounded-2xl border border-[var(--border)] bg-[var(--surface2)] p-5 lg:sticky lg:top-4">
                        <h3 class="text-[11px] font-bold uppercase tracking-wider text-[var(--muted)]">Live preview</h3>
                        <dl class="space-y-2 text-[13px]">
                            <div class="flex justify-between gap-2">
                                <dt class="text-[var(--muted)]">Vendor cost</dt>
                                <dd class="font-semibold">{{ sCost }}</dd>
                            </div>
                            <div class="flex justify-between gap-2">
                                <dt class="text-[var(--muted)]">Selling total</dt>
                                <dd class="font-semibold text-[#FFEE32]">₹{{ sSelling }}</dd>
                            </div>
                            <div class="flex justify-between gap-2">
                                <dt class="text-[var(--muted)]">Target profit</dt>
                                <dd class="font-semibold">{{ sTargetProfit }}</dd>
                            </div>
                            <div class="flex justify-between gap-2">
                                <dt class="text-[var(--muted)]">Advance</dt>
                                <dd>{{ sAdvance }}</dd>
                            </div>
                            <div class="flex justify-between gap-2 border-t border-[var(--border)] pt-2">
                                <dt class="text-[var(--muted)]">Balance</dt>
                                <dd class="font-bold text-amber-300">{{ sBalance }}</dd>
                            </div>
                        </dl>
                        <p v-if="previewMeta" class="text-[11px] leading-relaxed text-[var(--muted)]">{{ previewMeta }}</p>
                    </aside>
                </form>
            </div>
        </AppShell>
    </div>
</template>
