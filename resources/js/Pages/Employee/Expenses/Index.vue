<script setup>
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import AppShell from '../../../Layouts/AppShell.vue';

const page = usePage();

const props = defineProps({
    hasTable: { type: Boolean, default: false },
    filterMonth: { type: String, default: '' },
    filterType: { type: String, default: '' },
    monthLabel: { type: String, default: '' },
    stats: { type: Object, required: true },
    pagination: { type: Object, required: true },
    expenses: { type: Array, default: () => [] },
    myJobs: { type: Array, default: () => [] },
    expenseTypeMeta: { type: Object, default: () => ({}) },
    hasMultipleCreate: { type: Boolean, default: false },
    canQuickBill: { type: Boolean, default: false },
    canCctv: { type: Boolean, default: false },
    canWedding: { type: Boolean, default: false },
    canOtherPrinting: { type: Boolean, default: false },
    canNormalInvoice: { type: Boolean, default: false },
    expensesStoreUrl: { type: String, required: true },
    expensesIndexUrl: { type: String, required: true },
    invoicesQuickBillUrl: { type: String, default: '' },
    cctvCreateUrl: { type: String, default: '' },
    formOld: { type: Object, default: () => ({}) },
});

const createModalOpen = ref(false);

const breadcrumbs = [{ label: 'Home', href: '/employee' }, { label: 'My expenses' }];

const expenseTypes = ['Travel/Petrol', 'Food/Tea', 'Purchase/Parts', 'Other'];

const fo = computed(() => props.formOld || {});

const form = useForm({
    exp_type: fo.value.exp_type || 'Travel/Petrol',
    amount: fo.value.amount ?? '',
    notes: fo.value.notes ?? '',
    job_id: fo.value.job_id ?? '',
    exp_date: fo.value.exp_date || new Date().toISOString().slice(0, 10),
});

watch(
    () => fo.value,
    (o) => {
        if (o && typeof o === 'object') {
            if (o.exp_type) {
                form.exp_type = o.exp_type;
            }
            if (o.amount !== undefined) {
                form.amount = o.amount;
            }
            if (o.notes !== undefined) {
                form.notes = o.notes;
            }
            if (o.job_id !== undefined) {
                form.job_id = o.job_id;
            }
            if (o.exp_date) {
                form.exp_date = o.exp_date;
            }
        }
    },
    { deep: true },
);

const errors = computed(() => page.props.errors || {});

function indexQuery(overrides = {}) {
    const month = overrides.month ?? props.filterMonth;
    const type = overrides.type !== undefined ? overrides.type : props.filterType;
    const pageNum = overrides.page !== undefined ? overrides.page : props.pagination?.current_page ?? 1;
    const u = new URL(props.expensesIndexUrl, window.location.origin);
    u.searchParams.set('month', month);
    if (type) {
        u.searchParams.set('type', type);
    }
    if (pageNum > 1) {
        u.searchParams.set('page', String(pageNum));
    }
    return u.pathname + u.search;
}

function shortType(t) {
    return String(t).split('/')[0] || t;
}

function fmtDate(iso) {
    if (!iso) {
        return '—';
    }
    try {
        return new Date(iso).toLocaleDateString('en-IN', { day: 'numeric', month: 'short', year: 'numeric' });
    } catch {
        return '—';
    }
}

function submitExpense() {
    form
        .transform((data) => ({
            ...data,
            job_id: data.job_id === '' || data.job_id === null ? null : Number(data.job_id),
        }))
        .post(props.expensesStoreUrl, { preserveScroll: true });
}

function openCreateModal() {
    createModalOpen.value = true;
}

function closeCreateModal() {
    createModalOpen.value = false;
}

function onMonthInput(e) {
    const v = e.target?.value;
    if (!v) {
        return;
    }
    window.location.href = indexQuery({ month: v, page: 1 });
}

const pageNumbers = computed(() => {
    const cur = props.pagination?.current_page ?? 1;
    const last = props.pagination?.last_page ?? 1;
    const from = Math.max(1, cur - 2);
    const to = Math.min(last, cur + 2);
    const out = [];
    for (let i = from; i <= to; i += 1) {
        out.push(i);
    }
    return out;
});
</script>

<template>
    <div>
        <Head title="My expenses" />

        <AppShell title="My expenses" :breadcrumbs="breadcrumbs">
            <div
                class="space-y-6 pb-28"
                @keydown.escape.window="closeCreateModal()"
            >
                <div class="flex flex-col gap-1">
                    <h1 class="text-xl font-bold text-[var(--text)]">💰 My expenses</h1>
                    <p class="text-[13px] text-[var(--muted)]">
                        {{ monthLabel }} · ₹{{ Number(stats.total_amount || 0).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) }} total
                    </p>
                </div>

                <div v-if="!hasTable" class="rounded-2xl border border-amber-500/30 bg-amber-500/10 px-5 py-4 text-[13px] text-amber-100" role="status">
                    The employee_expenses table is not available yet.
                </div>

                <div v-else class="grid grid-cols-1 gap-6 lg:grid-cols-[minmax(0,340px)_1fr] lg:items-start">
                    <div class="lg:sticky lg:top-24">
                        <div class="overflow-hidden rounded-2xl border border-[var(--border)] bg-[var(--surface)] shadow-sm">
                            <div class="flex items-center gap-3 border-b border-[var(--border)] bg-[var(--surface2)] px-5 py-4">
                                <span class="text-lg" aria-hidden="true">➕</span>
                                <h2 class="text-[14px] font-bold text-[var(--text)]">Log expense</h2>
                            </div>
                            <div class="p-5">
                                <form class="space-y-4" @submit.prevent="submitExpense">
                                    <div class="grid grid-cols-2 gap-2">
                                        <button
                                            v-for="etype in expenseTypes"
                                            :key="etype"
                                            type="button"
                                            class="flex flex-col items-center rounded-xl border px-2 py-3 text-center text-[11px] font-semibold transition focus:outline-none focus-visible:ring-2 focus-visible:ring-[var(--accent)]"
                                            :class="
                                                form.exp_type === etype
                                                    ? 'border-[var(--accent-border)] bg-[var(--accent)]/10 text-[var(--text)]'
                                                    : 'border-[var(--border)] bg-[var(--surface2)] text-[var(--muted)] hover:border-[var(--accent-border)]/60'
                                            "
                                            @click="form.exp_type = etype"
                                        >
                                            <span class="mb-1 text-[1.35rem] leading-none" aria-hidden="true">{{
                                                expenseTypeMeta[etype]?.icon || '•'
                                            }}</span>
                                            <span class="leading-tight">{{ etype }}</span>
                                        </button>
                                    </div>
                                    <input type="hidden" name="exp_type" :value="form.exp_type" />

                                    <div>
                                        <label for="exp_amount" class="mb-1 block text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Amount (₹) *</label>
                                        <input
                                            id="exp_amount"
                                            v-model="form.amount"
                                            type="number"
                                            min="0.01"
                                            step="0.01"
                                            required
                                            class="w-full rounded-xl border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)] focus:border-[var(--accent-border)] focus:outline-none focus:ring-1 focus:ring-[var(--accent-border)]/40"
                                            placeholder="0.00"
                                            autocomplete="off"
                                        />
                                        <p v-if="errors.amount" class="mt-1 text-[12px] text-red-300">{{ errors.amount }}</p>
                                    </div>

                                    <div>
                                        <label for="exp_date" class="mb-1 block text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Date</label>
                                        <input
                                            id="exp_date"
                                            v-model="form.exp_date"
                                            type="date"
                                            class="w-full rounded-xl border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)] focus:border-[var(--accent-border)] focus:outline-none focus:ring-1 focus:ring-[var(--accent-border)]/40"
                                        />
                                        <p v-if="errors.exp_date" class="mt-1 text-[12px] text-red-300">{{ errors.exp_date }}</p>
                                    </div>

                                    <div>
                                        <label for="exp_job" class="mb-1 block text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Linked job (optional)</label>
                                        <select
                                            id="exp_job"
                                            v-model="form.job_id"
                                            class="w-full rounded-xl border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)] focus:border-[var(--accent-border)] focus:outline-none"
                                        >
                                            <option value="">— No specific job —</option>
                                            <option v-for="j in myJobs" :key="j.id" :value="String(j.id)">
                                                {{ j.job_number }} · {{ (j.service_type || '').slice(0, 30) }}{{ (j.service_type || '').length > 30 ? '…' : '' }}
                                            </option>
                                        </select>
                                        <p v-if="errors.job_id" class="mt-1 text-[12px] text-red-300">{{ errors.job_id }}</p>
                                    </div>

                                    <div>
                                        <label for="exp_notes" class="mb-1 block text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Notes</label>
                                        <input
                                            id="exp_notes"
                                            v-model="form.notes"
                                            type="text"
                                            class="w-full rounded-xl border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)] focus:border-[var(--accent-border)] focus:outline-none focus:ring-1 focus:ring-[var(--accent-border)]/40"
                                            placeholder="e.g. Petrol for site visit…"
                                            maxlength="500"
                                        />
                                        <p v-if="errors.notes" class="mt-1 text-[12px] text-red-300">{{ errors.notes }}</p>
                                    </div>

                                    <p v-if="errors.exp_type" class="text-[12px] text-red-300">{{ errors.exp_type }}</p>

                                    <button
                                        type="submit"
                                        class="w-full rounded-xl bg-gradient-to-br from-[var(--accent-secondary)] to-[var(--accent)] py-3 text-[14px] font-bold text-[var(--on-accent)] shadow-sm transition hover:opacity-95 disabled:opacity-60"
                                        :disabled="form.processing"
                                    >
                                        {{ form.processing ? 'Saving…' : '💾 Log expense' }}
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>

                    <div class="min-w-0 space-y-4">
                        <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
                            <div class="relative overflow-hidden rounded-2xl border border-[var(--border)] bg-[var(--surface)] p-4 shadow-sm">
                                <div
                                    class="pointer-events-none absolute inset-x-0 top-0 h-1 bg-gradient-to-r from-[var(--accent-secondary)] to-[var(--accent)]"
                                    aria-hidden="true"
                                />
                                <div class="text-[1.25rem] font-extrabold tracking-tight text-[var(--text)]">
                                    ₹{{ Number(stats.total_amount || 0).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) }}
                                </div>
                                <div class="mt-1 text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">This month</div>
                            </div>
                            <div class="relative overflow-hidden rounded-2xl border border-[var(--border)] bg-[var(--surface)] p-4 shadow-sm">
                                <div class="pointer-events-none absolute inset-x-0 top-0 h-1 bg-gradient-to-r from-amber-500 to-orange-600/90" aria-hidden="true" />
                                <div class="text-[1.25rem] font-extrabold tracking-tight text-amber-400">
                                    ₹{{ Number(stats.travel_amount || 0).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) }}
                                </div>
                                <div class="mt-1 text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">🚗 Travel</div>
                            </div>
                            <div class="relative overflow-hidden rounded-2xl border border-[var(--border)] bg-[var(--surface)] p-4 shadow-sm">
                                <div class="pointer-events-none absolute inset-x-0 top-0 h-1 bg-gradient-to-r from-emerald-500 to-[var(--accent)]/80" aria-hidden="true" />
                                <div class="text-[1.25rem] font-extrabold tracking-tight text-emerald-400">{{ stats.total_entries }}</div>
                                <div class="mt-1 text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Entries</div>
                            </div>
                            <div class="relative overflow-hidden rounded-2xl border border-[var(--border)] bg-[var(--surface)] p-4 shadow-sm">
                                <div class="pointer-events-none absolute inset-x-0 top-0 h-1 bg-gradient-to-r from-[var(--accent)] to-emerald-600/80" aria-hidden="true" />
                                <div class="text-[1.25rem] font-extrabold tracking-tight text-sky-400">{{ stats.purchase_count }}</div>
                                <div class="mt-1 text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">🔧 Purchases</div>
                            </div>
                        </div>

                        <form method="get" :action="expensesIndexUrl" class="flex flex-wrap items-center gap-2" @submit.prevent>
                            <input
                                type="month"
                                :value="filterMonth"
                                class="rounded-xl border border-[var(--border)] bg-[var(--surface)] px-3 py-2 text-[12px] text-[var(--text)] focus:border-[var(--accent-border)] focus:outline-none"
                                @change="onMonthInput"
                            />
                            <Link
                                :href="indexQuery({ type: '', page: 1 })"
                                class="rounded-full border px-3 py-1.5 text-[12px] font-semibold no-underline transition"
                                :class="
                                    filterType === ''
                                        ? 'border-[var(--accent-border)] bg-[var(--accent)]/10 text-[var(--accent)]'
                                        : 'border-[var(--border)] text-[var(--muted)] hover:text-[var(--text)]'
                                "
                            >All</Link>
                            <Link
                                v-for="etype in expenseTypes"
                                :key="'f-' + etype"
                                :href="indexQuery({ type: etype, page: 1 })"
                                class="rounded-full border px-3 py-1.5 text-[12px] font-semibold no-underline transition"
                                :class="
                                    filterType === etype
                                        ? 'border-[var(--accent-border)] bg-[var(--accent)]/10 text-[var(--accent)]'
                                        : 'border-[var(--border)] text-[var(--muted)] hover:text-[var(--text)]'
                                "
                            >
                                {{ expenseTypeMeta[etype]?.icon || '' }} {{ shortType(etype) }}
                            </Link>
                        </form>

                        <div v-if="!expenses.length" class="rounded-2xl border border-[var(--border)] bg-[var(--surface)] py-16 text-center text-[14px] text-[var(--muted)]">
                            <div class="text-4xl opacity-30" aria-hidden="true">💰</div>
                            <p class="mt-3">
                                No expenses logged
                                <template v-if="filterType"> for {{ filterType }}</template>
                                this month.
                            </p>
                        </div>
                        <div v-else class="flex flex-col gap-2">
                            <div
                                v-for="e in expenses"
                                :key="e.id"
                                class="flex items-center gap-3 rounded-2xl border border-[var(--border)] bg-[var(--surface)] px-4 py-3 transition hover:border-[var(--accent-border)]/40"
                            >
                                <div
                                    class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl ring-1 text-[1.15rem]"
                                    :class="expenseTypeMeta[e.expense_type]?.badgeClass || expenseTypeMeta['Other']?.badgeClass"
                                    aria-hidden="true"
                                >
                                    {{ expenseTypeMeta[e.expense_type]?.icon || expenseTypeMeta['Other']?.icon }}
                                </div>
                                <div class="min-w-0 flex-1">
                                    <div class="text-[13px] font-bold text-[var(--text)]">{{ e.expense_type }}</div>
                                    <div class="mt-0.5 text-[12px] text-[var(--muted)]">
                                        {{ fmtDate(e.created_at) }}
                                        <template v-if="e.notes"> · {{ e.notes }}</template>
                                    </div>
                                    <div v-if="e.job_number" class="mt-0.5 font-mono text-[11px] text-[var(--accent)]">📋 {{ e.job_number }}</div>
                                </div>
                                <div
                                    class="shrink-0 text-[1.05rem] font-extrabold"
                                    :class="expenseTypeMeta[e.expense_type]?.amountClass || expenseTypeMeta['Other']?.amountClass"
                                >
                                    ₹{{ Number(e.amount).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) }}
                                </div>
                            </div>
                        </div>

                        <div
                            v-if="pagination.last_page > 1"
                            class="flex flex-col gap-3 pt-2 sm:flex-row sm:items-center sm:justify-between"
                        >
                            <div class="text-[12px] text-[var(--muted)]">
                                Page {{ pagination.current_page }} of {{ pagination.last_page }} · {{ pagination.total }} entries
                            </div>
                            <div class="flex flex-wrap gap-1.5">
                                <Link
                                    :href="pagination.prev_url || '#'"
                                    class="rounded-lg border border-[var(--border)] px-3 py-1.5 text-[12px] font-semibold text-[var(--muted)] no-underline hover:text-[var(--text)]"
                                    :class="!pagination.prev_url ? 'pointer-events-none opacity-35' : ''"
                                    preserve-scroll
                                >← Prev</Link>
                                <Link
                                    v-for="pn in pageNumbers"
                                    :key="pn"
                                    :href="indexQuery({ page: pn })"
                                    class="rounded-lg border px-3 py-1.5 text-[12px] font-semibold no-underline"
                                    :class="
                                        pn === pagination.current_page
                                            ? 'border-[var(--accent)] bg-[var(--accent)]/15 text-[var(--accent)]'
                                            : 'border-[var(--border)] text-[var(--muted)] hover:text-[var(--text)]'
                                    "
                                    preserve-scroll
                                >{{ pn }}</Link>
                                <Link
                                    :href="pagination.next_url || '#'"
                                    class="rounded-lg border border-[var(--border)] px-3 py-1.5 text-[12px] font-semibold text-[var(--muted)] no-underline hover:text-[var(--text)]"
                                    :class="!pagination.next_url ? 'pointer-events-none opacity-35' : ''"
                                    preserve-scroll
                                >Next →</Link>
                            </div>
                        </div>
                    </div>
                </div>

                <div
                    v-if="hasMultipleCreate"
                    v-show="createModalOpen"
                    class="fixed inset-0 z-[280] flex items-center justify-center bg-black/50 p-4 backdrop-blur-sm"
                    role="dialog"
                    aria-modal="true"
                    @click.self="closeCreateModal()"
                >
                    <div class="max-h-[90vh] w-full max-w-md overflow-y-auto rounded-2xl border border-[var(--border)] bg-[var(--surface)] p-8 shadow-xl" @click.stop>
                        <h3 class="text-lg font-bold text-[var(--text)]">Create new document</h3>
                        <p class="mt-2 text-[14px] text-[var(--muted)]">Choose what you want to create:</p>
                        <div class="mt-6 space-y-3">
                            <Link
                                v-if="canQuickBill"
                                :href="invoicesQuickBillUrl"
                                class="block rounded-xl border border-[var(--accent-border)] bg-[var(--accent)]/10 px-4 py-4 text-[15px] font-semibold text-[var(--accent)] no-underline ring-1 ring-[var(--accent-border)]/35 hover:bg-[var(--accent)]/15"
                            >Quick bill</Link>
                            <Link
                                v-if="canCctv"
                                :href="cctvCreateUrl"
                                class="block rounded-xl border border-violet-500/35 bg-violet-500/10 px-4 py-4 text-[15px] font-semibold text-violet-200 no-underline hover:bg-violet-500/15"
                            >CCTV quotation</Link>
                            <a
                                v-if="canWedding"
                                href="#"
                                class="block rounded-xl border border-amber-500/30 bg-amber-500/10 px-4 py-4 text-[15px] font-semibold text-amber-200 no-underline hover:bg-amber-500/15"
                            >Wedding card quotation</a>
                            <a
                                v-if="canOtherPrinting"
                                href="#"
                                class="block rounded-xl border border-amber-500/30 bg-amber-500/10 px-4 py-4 text-[15px] font-semibold text-amber-200 no-underline hover:bg-amber-500/15"
                            >Other printing quotation</a>
                            <a
                                v-if="canNormalInvoice"
                                href="#"
                                class="block rounded-xl border border-[var(--accent-border)] bg-[var(--accent)]/10 px-4 py-4 text-[15px] font-semibold text-[var(--accent)] no-underline hover:bg-[var(--accent)]/15"
                            >Normal invoice</a>
                        </div>
                        <button
                            type="button"
                            class="mt-6 w-full rounded-xl border border-[var(--border)] py-3 text-[14px] font-semibold text-[var(--muted)] hover:text-[var(--text)]"
                            @click="closeCreateModal()"
                        >
                            Cancel
                        </button>
                    </div>
                </div>
                <button
                    v-if="hasMultipleCreate"
                    type="button"
                    class="fixed bottom-24 right-5 z-[250] flex h-14 w-14 items-center justify-center rounded-full bg-[var(--accent)] text-2xl font-light text-[var(--on-accent)] shadow-lg ring-1 ring-[var(--accent-border)] transition hover:opacity-95 md:bottom-8"
                    aria-label="Create new document"
                    @click="openCreateModal()"
                >
                    +
                </button>
            </div>
        </AppShell>
    </div>
</template>
