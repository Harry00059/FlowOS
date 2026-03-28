<script setup>
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppShell from '../../../Layouts/AppShell.vue';

const page = usePage();
const p = computed(() => page.props);

const breadcrumbs = computed(() => [
    { label: 'Dashboard', href: page.props.flowos?.homeUrl || '/admin' },
    { label: 'Reports' },
]);

const subtitle = computed(() => {
    const from = p.value.dateFrom || '';
    const to = p.value.dateTo || '';
    if (!from || !to) {
        return '';
    }
    try {
        const d = new Date(from + 'T12:00:00');

        return `${d.toLocaleString(undefined, { month: 'long', year: 'numeric' })} · ${from} to ${to}`;
    } catch {
        return `${from} to ${to}`;
    }
});

function money(n) {
    const v = Number(n ?? 0);

    return `₹${v.toLocaleString('en-IN', { maximumFractionDigits: 0 })}`;
}

const ms = computed(() => p.value.ms || {});
const is = computed(() => p.value.is || {});

const divisionEntries = computed(() => {
    const m = p.value.divMap || {};

    return Object.entries(m).map(([id, code]) => ({ id: Number(id), code: String(code) }));
});

const ratingsRows = computed(() => {
    const rows = p.value.ratingsBlock?.rows;

    return Array.isArray(rows) ? rows : [];
});

const topCustomersList = computed(() => (Array.isArray(p.value.topCustomers) ? p.value.topCustomers : []));

const dailyEmpRows = computed(() => (Array.isArray(p.value.dailyEmployees) ? p.value.dailyEmployees : []));

const periodKeys = ['today', 'week', 'month', 'custom'];

const periodLabels = {
    today: 'Today',
    week: 'This week',
    month: 'This month',
    custom: 'Custom',
};

function periodChipClass(key) {
    return p.value.filterPeriod === key
        ? 'border-[var(--accent)] bg-[var(--accent-bg)] text-[var(--accent)]'
        : 'border-[var(--border)] bg-white/[0.03] text-[var(--muted)] hover:text-[var(--text)]';
}

function divChipClass(id) {
    const active = Number(p.value.filterDiv) === Number(id);
    const code = p.value.divMap?.[String(id)] || '';
    const tw = (p.value.reportDivChipTw && p.value.reportDivChipTw[code]) || '';

    return active && tw ? tw : 'border-[var(--border)] bg-white/[0.03] text-[var(--muted)]';
}
</script>

<template>
    <AppShell title="Reports" :breadcrumbs="breadcrumbs">
        <p class="mb-4 text-sm text-[var(--muted)]">{{ subtitle }}</p>

        <div class="mb-3 flex flex-wrap gap-2">
            <span class="self-center text-[11px] font-semibold uppercase text-[var(--muted)]">Period</span>
            <Link
                v-for="key in periodKeys"
                :key="key"
                :href="p.reportPeriodUrls?.[key] || '#'"
                class="rounded-lg border px-3 py-1.5 text-[12px] font-medium"
                :class="periodChipClass(key)"
                preserve-scroll
            >
                {{ periodLabels[key] || key }}
            </Link>
        </div>

        <form
            v-if="p.filterPeriod === 'custom'"
            class="mb-4 flex flex-wrap items-end gap-2 rounded-xl border border-[var(--border)] bg-white/[0.02] p-3"
            :action="p.reportsIndexPath || '/admin/reports'"
            method="get"
        >
            <input type="hidden" name="period" value="custom" />
            <input v-if="p.filterDiv > 0" type="hidden" name="div" :value="p.filterDiv" />
            <label class="text-[12px] text-[var(--muted)]">
                From
                <input
                    type="date"
                    name="from"
                    :value="p.dateFrom"
                    class="ml-1 rounded-lg border border-[var(--border)] bg-[var(--surface)] px-2 py-1 text-[var(--text)]"
                />
            </label>
            <label class="text-[12px] text-[var(--muted)]">
                To
                <input
                    type="date"
                    name="to"
                    :value="p.dateTo"
                    class="ml-1 rounded-lg border border-[var(--border)] bg-[var(--surface)] px-2 py-1 text-[var(--text)]"
                />
            </label>
            <button
                type="submit"
                class="rounded-lg border border-[var(--border)] bg-[var(--accent-bg)] px-3 py-1.5 text-[12px] font-semibold text-[var(--accent)]"
            >
                Apply
            </button>
        </form>

        <div class="mb-6 flex flex-wrap gap-2">
            <span class="self-center text-[11px] font-semibold uppercase text-[var(--muted)]">Division</span>
            <Link
                :href="p.reportDivisionUrls?.all || '#'"
                class="rounded-lg border px-3 py-1.5 text-[12px] font-medium"
                :class="Number(p.filterDiv) === 0 ? 'border-[var(--accent)] bg-[var(--accent-bg)] text-[var(--accent)]' : 'border-[var(--border)] bg-white/[0.03] text-[var(--muted)]'"
                preserve-scroll
            >
                All
            </Link>
            <Link
                v-for="entry in divisionEntries"
                :key="entry.id"
                :href="p.reportDivisionUrls?.by_id?.[entry.id] || '#'"
                class="rounded-lg border px-3 py-1.5 text-[12px] font-bold"
                :class="divChipClass(entry.id)"
                preserve-scroll
            >
                {{ entry.code }}
            </Link>
        </div>

        <div v-if="p.filterPeriod === 'today' && p.dailySummary" class="data-surface mb-6 rounded-xl border border-[var(--border)] p-4">
            <h3 class="mb-3 text-sm font-bold text-[var(--text)]">Daily summary</h3>
            <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                <div>
                    <p class="text-[10px] uppercase text-[var(--muted)]">Jobs created</p>
                    <p class="text-lg font-bold tabular-nums">{{ Number(p.dailySummary.jobs_created ?? 0) }}</p>
                </div>
                <div>
                    <p class="text-[10px] uppercase text-[var(--muted)]">Completed</p>
                    <p class="text-lg font-bold tabular-nums">{{ Number(p.dailySummary.jobs_completed ?? 0) }}</p>
                </div>
                <div>
                    <p class="text-[10px] uppercase text-[var(--muted)]">Revenue</p>
                    <p class="text-lg font-bold tabular-nums text-[var(--accent)]">{{ money(p.dailySummary.revenue) }}</p>
                </div>
                <div>
                    <p class="text-[10px] uppercase text-[var(--muted)]">Payments</p>
                    <p class="text-lg font-bold tabular-nums text-emerald-300">{{ money(p.dailySummary.payments) }}</p>
                </div>
            </div>
            <div v-if="dailyEmpRows.length" class="mt-4 overflow-x-auto">
                <table class="w-full border-collapse text-[12px]">
                    <thead>
                        <tr class="border-b border-[var(--border)] text-[var(--muted)]">
                            <th class="py-2 text-left">Employee</th>
                            <th class="py-2 text-right">Created</th>
                            <th class="py-2 text-right">Completed</th>
                            <th class="py-2 text-right">Revenue</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="(emp, i) in dailyEmpRows" :key="i" class="border-b border-[var(--border)]/40">
                            <td class="py-2 font-semibold">{{ emp.emp_name || '—' }}</td>
                            <td class="py-2 text-right tabular-nums">{{ Number(emp.jobs_created ?? 0) }}</td>
                            <td class="py-2 text-right tabular-nums">{{ Number(emp.jobs_completed ?? 0) }}</td>
                            <td class="py-2 text-right tabular-nums text-[var(--accent)]">{{ money(emp.revenue) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="mb-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
            <div class="data-surface rounded-xl border border-[var(--border)] p-4">
                <p class="text-[10px] font-semibold uppercase text-[var(--muted)]">Total revenue</p>
                <p class="mt-1 text-2xl font-bold tabular-nums text-[var(--accent)]">{{ money(ms.total_revenue) }}</p>
                <p class="mt-1 text-[11px] text-[var(--muted)]">{{ Number(ms.total_jobs ?? 0) }} jobs in period</p>
            </div>
            <div class="data-surface rounded-xl border border-[var(--border)] p-4">
                <p class="text-[10px] font-semibold uppercase text-[var(--muted)]">Gross profit</p>
                <p class="mt-1 text-2xl font-bold tabular-nums text-emerald-300">{{ money(ms.total_margin) }}</p>
                <p class="mt-1 text-[11px] text-[var(--muted)]">Margin % of revenue: {{ p.grossMarginPctRev }}%</p>
            </div>
            <div class="data-surface rounded-xl border border-[var(--border)] p-4">
                <p class="text-[10px] font-semibold uppercase text-[var(--muted)]">Cash collected</p>
                <p class="mt-1 text-2xl font-bold tabular-nums text-amber-200">{{ money(is.total_collected) }}</p>
                <p class="mt-1 text-[11px] text-[var(--muted)]">{{ Number(is.total_invoices ?? 0) }} invoices</p>
            </div>
            <div class="data-surface rounded-xl border border-[var(--border)] p-4">
                <p class="text-[10px] font-semibold uppercase text-[var(--muted)]">Outstanding</p>
                <p class="mt-1 text-2xl font-bold tabular-nums text-red-300">{{ money(is.total_outstanding) }}</p>
                <p class="mt-1 text-[11px] text-[var(--muted)]">{{ Number(is.pending_payment ?? 0) }} unpaid invoices</p>
            </div>
            <div class="data-surface rounded-xl border border-[var(--border)] p-4">
                <p class="text-[10px] font-semibold uppercase text-[var(--muted)]">Pending jobs</p>
                <p class="mt-1 text-2xl font-bold tabular-nums text-amber-200">{{ Number(ms.pending ?? 0) }}</p>
            </div>
            <div class="data-surface rounded-xl border border-[var(--border)] p-4">
                <p class="text-[10px] font-semibold uppercase text-[var(--muted)]">Completed jobs</p>
                <p class="mt-1 text-2xl font-bold tabular-nums text-emerald-300">{{ Number(ms.completed ?? 0) }}</p>
            </div>
        </div>

        <div
            v-if="(p.ratingsBlock?.count ?? 0) > 0 || ratingsRows.length"
            class="data-surface mb-6 rounded-xl border border-[var(--border)] p-4"
        >
            <h3 class="mb-3 flex items-center gap-2 text-sm font-bold">Customer satisfaction</h3>
            <div class="mb-3 flex flex-wrap gap-6">
                <div>
                    <p class="text-2xl font-bold text-[var(--accent)]">{{ p.ratingsBlock?.avg ?? '—' }}</p>
                    <p class="text-[11px] text-[var(--muted)]">Average (1–5)</p>
                </div>
                <div>
                    <p class="text-2xl font-bold tabular-nums">{{ p.ratingsBlock?.count ?? 0 }}</p>
                    <p class="text-[11px] text-[var(--muted)]">Ratings in period</p>
                </div>
            </div>
            <div v-if="ratingsRows.length" class="max-h-64 overflow-auto">
                <table class="w-full border-collapse text-[12px]">
                    <thead class="sticky top-0 bg-[var(--surface2)]">
                        <tr class="text-[var(--muted)]">
                            <th class="px-2 py-2 text-left">Date</th>
                            <th class="px-2 py-2 text-left">Job</th>
                            <th class="px-2 py-2 text-left">Customer</th>
                            <th class="px-2 py-2 text-left">★</th>
                            <th class="px-2 py-2 text-left">Note</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="(rw, i) in ratingsRows" :key="i" class="border-t border-[var(--border)]/40">
                            <td class="whitespace-nowrap px-2 py-1.5">{{ String(rw.rating_received_at || '').slice(0, 16) }}</td>
                            <td class="px-2 py-1.5 font-semibold">{{ rw.job_number }}</td>
                            <td class="px-2 py-1.5">{{ rw.customer_name || '—' }}</td>
                            <td class="px-2 py-1.5 font-bold">{{ Number(rw.customer_rating ?? 0) }}</td>
                            <td class="max-w-[240px] px-2 py-1.5 text-[11px] text-[var(--muted)]">{{ rw.rating_note }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="mb-6 grid gap-4 lg:grid-cols-2">
            <div class="data-surface rounded-xl border border-[var(--border)] p-4">
                <h3 class="mb-3 text-sm font-bold">Division comparison</h3>
                <div v-for="(d, i) in p.divisionsWithPct || []" :key="i" class="mb-3 flex items-center gap-2">
                    <div class="w-14 shrink-0 text-[11px] font-bold" :class="d.label_class">{{ d.short_code }}</div>
                    <div class="min-w-0 flex-1">
                        <svg class="h-2 w-full" viewBox="0 0 100 8" preserveAspectRatio="none" aria-hidden="true">
                            <rect x="0" y="0" :width="d.bar_width" height="8" rx="4" :fill="d.color" />
                        </svg>
                    </div>
                    <div class="w-20 shrink-0 text-right text-[11px] tabular-nums">{{ d.revenue_money }}</div>
                </div>
            </div>
            <div class="data-surface rounded-xl border border-[var(--border)] p-4">
                <h3 class="mb-3 text-sm font-bold">Payment modes</h3>
                <template v-if="(p.paymentModesWithPct || []).length">
                    <div v-for="(pm, i) in p.paymentModesWithPct" :key="i" class="mb-3 flex items-center gap-2">
                        <div class="w-24 shrink-0 text-[11px]">{{ pm.label }}</div>
                        <div class="min-w-0 flex-1">
                            <svg class="h-2 w-full" viewBox="0 0 100 8" preserveAspectRatio="none" aria-hidden="true">
                                <rect x="0" y="0" :width="pm.bar_width" height="8" rx="4" :fill="pm.color" />
                            </svg>
                        </div>
                        <div class="w-20 shrink-0 text-right text-[11px] tabular-nums">{{ pm.total_money }}</div>
                    </div>
                </template>
                <p v-else class="text-sm text-[var(--muted)]">No payments in period</p>
            </div>
            <div class="data-surface rounded-xl border border-[var(--border)] p-4">
                <h3 class="mb-3 text-sm font-bold">Top customers</h3>
                <template v-if="topCustomersList.length">
                    <div v-for="(c, i) in topCustomersList" :key="i" class="mb-2 flex items-center gap-2 border-b border-[var(--border)]/30 pb-2">
                        <span class="flex h-7 w-7 items-center justify-center rounded-full bg-[var(--surface2)] text-[11px] font-bold">{{
                            i + 1
                        }}</span>
                        <div class="min-w-0 flex-1">
                            <div class="truncate font-semibold">{{ c.name || '—' }}</div>
                            <div class="text-[11px] text-[var(--muted)]">{{ c.jobs }} job{{ Number(c.jobs) !== 1 ? 's' : '' }}</div>
                        </div>
                        <div class="shrink-0 text-sm font-semibold tabular-nums text-[var(--accent)]">{{ money(c.revenue) }}</div>
                    </div>
                </template>
                <p v-else class="text-sm text-[var(--muted)]">No data in period</p>
            </div>
            <div class="data-surface rounded-xl border border-[var(--border)] p-4 lg:col-span-2">
                <h3 class="mb-1 text-sm font-bold">6-month trend</h3>
                <p class="mb-3 text-[11px] text-[var(--muted)]">Payment-date trend (invoice fallback). Margin % = margin ÷ revenue.</p>
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[640px] border-collapse text-[12px]">
                        <thead>
                            <tr class="border-b border-[var(--border)] text-[var(--muted)]">
                                <th class="py-2 text-left">Month</th>
                                <th class="py-2 text-right">Jobs</th>
                                <th class="py-2 text-right">Revenue</th>
                                <th class="py-2 text-right">Cost</th>
                                <th class="py-2 text-right">Margin</th>
                                <th class="py-2 text-right">Margin %</th>
                                <th class="py-2 text-right">Cancelled</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="(tr, i) in p.trendRows || []" :key="i" class="border-b border-[var(--border)]/40">
                                <td class="py-2 font-semibold">{{ tr.label }}</td>
                                <td class="py-2 text-right tabular-nums">{{ tr.jobs }}</td>
                                <td class="py-2 text-right tabular-nums text-[var(--accent)]">{{ tr.revenue_money }}</td>
                                <td class="py-2 text-right tabular-nums text-amber-200">{{ tr.cost_money }}</td>
                                <td class="py-2 text-right tabular-nums text-emerald-300">{{ tr.margin_money }}</td>
                                <td class="py-2 text-right">{{ tr.margin_pct_cell }}</td>
                                <td class="py-2 text-right font-semibold">{{ tr.cancelled }}</td>
                            </tr>
                            <tr v-if="!(p.trendRows || []).length">
                                <td colspan="7" class="py-4 text-center text-[var(--muted)]">No data</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div v-if="(p.jobTypesWithPct || []).length" class="data-surface rounded-xl border border-[var(--border)] p-4">
            <h3 class="mb-3 text-sm font-bold">Job types</h3>
            <div v-for="(jt, i) in p.jobTypesWithPct" :key="i" class="mb-3 flex items-center gap-2">
                <div class="min-w-0 flex-1 text-[12px]">
                    {{ jt.service_type }}
                    <span class="text-[var(--muted)]">({{ jt.cnt }})</span>
                </div>
                <div class="w-32 shrink-0">
                    <svg class="h-2 w-full text-[var(--accent)]" viewBox="0 0 100 8" preserveAspectRatio="none" aria-hidden="true">
                        <rect class="fill-current" x="0" y="0" :width="jt.bar_width" height="8" rx="4" />
                    </svg>
                </div>
                <div class="w-20 shrink-0 text-right text-[11px] tabular-nums">{{ jt.revenue_money }}</div>
            </div>
        </div>
    </AppShell>
</template>
