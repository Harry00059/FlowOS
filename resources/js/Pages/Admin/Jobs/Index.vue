<script setup>
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import DataTable from '../../../Components/DataTable.vue';
import StatusBadge from '../../../Components/StatusBadge.vue';
import AppShell from '../../../Layouts/AppShell.vue';
import { paginationLabel } from '../../../lib/paginationLabel';
import AdminJobsWorkspaceLayout from './AdminJobsWorkspaceLayout.vue';

const ADMIN_JOBS_FILTER_KEY = 'flowos-admin-jobs-filters-v1';

const page = usePage();
const p = computed(() => page.props);

const qLocal = ref(p.value.search || '');
watch(
    () => p.value.search,
    (v) => {
        qLocal.value = v || '';
    },
);

const columns = [
    { key: 'job_number', label: 'Job' },
    { key: 'customer_name', label: 'Customer' },
    { key: 'service_type', label: 'Service' },
    { key: 'short_code', label: 'Div' },
    { key: 'status', label: 'Status' },
    { key: 'priority', label: 'Priority' },
    { key: 'assigned_name', label: 'Assigned' },
    { key: 'total_amount', label: 'Amount', numeric: true },
    { key: '_date_label', label: 'Date' },
];

const rows = computed(() => {
    const data = p.value.jobs?.data;
    if (!Array.isArray(data)) {
        return [];
    }

    return data.map((row) => {
        const desc = String(row.description || '');
        const descShort = desc.length > 40 ? `${desc.slice(0, 40)}…` : desc;
        const dateSrc = row.start_time || row.created_at;
        let _date_label = '—';
        if (dateSrc) {
            try {
                _date_label = new Date(dateSrc).toLocaleDateString(undefined, { day: '2-digit', month: 'short' });
            } catch {
                //
            }
        }

        return { ...row, _desc_short: descShort, _date_label };
    });
});

const statList = computed(() => {
    const s = p.value.stats || {};

    return [
        { key: 'total', label: 'Total jobs', value: s.total ?? 0, accent: 'all' },
        { key: 'pending', label: 'Pending', value: s.pending ?? 0, accent: 'amber' },
        { key: 'in_progress', label: 'In progress', value: s.in_progress ?? 0, accent: 'accent' },
        { key: 'on_hold', label: 'On hold', value: s.on_hold ?? 0, accent: 'red' },
        { key: 'completed', label: 'Completed', value: s.completed ?? 0, accent: 'green' },
        { key: 'delivered', label: 'Delivered', value: s.delivered ?? 0, accent: 'teal' },
    ];
});

const divisionOrder = ['GC', 'CP', 'DC', 'AU'];

const pageRangeLabel = computed(() => {
    const pag = p.value.jobs;
    if (!pag || pag.total === 0) {
        return '';
    }
    const cur = Number(pag.current_page) || 1;
    const per = Number(pag.per_page) || 15;
    const total = Number(pag.total) || 0;
    const from = (cur - 1) * per + 1;
    const to = Math.min(cur * per, total);

    return `Showing ${from}–${to} of ${total}`;
});

const showFilteredEmpty = computed(() => rows.value.length === 0 && p.value.hasActiveFilters);

watch(
    () => [
        p.value.search ?? '',
        p.value.division ?? '',
        p.value.status ?? '',
        p.value.priority ?? '',
        p.value.sort ?? '',
    ],
    () => {
        try {
            sessionStorage.setItem(
                ADMIN_JOBS_FILTER_KEY,
                JSON.stringify({
                    q: p.value.search ?? '',
                    div: p.value.division ?? '',
                    status: p.value.status ?? '',
                    priority: p.value.priority ?? '',
                    sort: p.value.sort ?? '',
                }),
            );
        } catch {
            //
        }
    },
);

/** Stat card key → jobs.status filter (empty clears) */
function statusForStatKey(key) {
    const map = {
        total: '',
        pending: 'Pending',
        in_progress: 'In Progress',
        on_hold: 'On Hold',
        completed: 'Completed',
        delivered: 'Delivered',
    };

    return map[key];
}

function onStatCardClick(statKey) {
    const st = statusForStatKey(statKey);
    if (st === undefined) {
        return;
    }
    applyFilters({ status: st, page: 1 });
}

function jobUrl(id) {
    const tpl = p.value.jobShowUrlTpl || '';
    if (!tpl || !id) {
        return '#';
    }

    return tpl.split('__ID__').join(String(id));
}

function customerUrl(id) {
    const tpl = p.value.customerShowUrlTpl || '';
    if (!tpl || !id) {
        return '#';
    }

    return tpl.split('__ID__').join(String(id));
}

function applyFilters(overrides = {}) {
    const path = p.value.jobsIndexPath || '/admin/jobs';
    const base = {
        q: p.value.search || undefined,
        div: p.value.division || undefined,
        status: p.value.status || undefined,
        priority: p.value.priority || undefined,
        sort: p.value.sort || undefined,
        page: p.value.jobs?.current_page || 1,
    };
    const merged = { ...base, ...overrides };
    if (!Object.prototype.hasOwnProperty.call(overrides, 'page')) {
        merged.page = 1;
    }
    const params = Object.fromEntries(
        Object.entries(merged).filter(([, v]) => v !== undefined && v !== null && String(v) !== ''),
    );

    router.get(path, params, { preserveScroll: true, replace: true });
}

function submitSearch() {
    applyFilters({ q: qLocal.value, page: 1 });
}

function divChipClass(code) {
    const active = p.value.division === code;
    if (code === '') {
        return active
            ? 'border-[var(--accent)] bg-[var(--accent-bg)] text-[var(--accent)]'
            : 'border-[var(--border)] bg-white/[0.03] text-[var(--muted)]';
    }
    const tw = (p.value.divisionChips && p.value.divisionChips[code]) || '';

    return active && tw ? tw : 'border-[var(--border)] bg-white/[0.03] text-[var(--muted)]';
}
</script>

<template>
    <AppShell title="All jobs">
        <div class="flex min-h-0 flex-1 flex-col">
            <AdminJobsWorkspaceLayout>
                <template #header>
                    <div class="grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-6">
                        <button
                            v-for="s in statList"
                            :key="s.key"
                            type="button"
                            class="data-surface rounded-xl border border-[var(--border)]/60 p-3 text-left transition hover:border-[var(--accent-border)]/50 hover:bg-white/[0.02]"
                            @click="onStatCardClick(s.key)"
                        >
                            <p class="text-[10px] font-semibold uppercase tracking-wide text-[var(--muted)]">{{ s.label }}</p>
                            <p
                                class="mt-1 text-xl font-bold tabular-nums"
                                :class="{
                                    'text-amber-300': s.accent === 'amber',
                                    'text-[var(--accent)]': s.accent === 'accent',
                                    'text-red-300': s.accent === 'red',
                                    'text-emerald-300': s.accent === 'green',
                                    'text-teal-300': s.accent === 'teal',
                                }"
                            >
                                {{ s.value }}
                            </p>
                        </button>
                    </div>

                    <form class="flex flex-wrap items-end gap-2" @submit.prevent="submitSearch">
                        <div class="min-w-[200px] flex-1">
                            <label class="mb-1 block text-[10px] font-semibold uppercase text-[var(--muted)]">Search</label>
                            <input
                                v-model="qLocal"
                                type="search"
                                autocomplete="off"
                                placeholder="Job, customer, service…"
                                class="w-full rounded-xl border border-[var(--border)] bg-[var(--surface)] px-3 py-2 text-sm text-[var(--text)] placeholder:text-[var(--muted)]"
                            />
                        </div>
                        <button
                            type="submit"
                            class="rounded-xl border border-[var(--border)] bg-[var(--accent-bg)] px-4 py-2 text-sm font-semibold text-[var(--accent)]"
                        >
                            Search
                        </button>
                    </form>

                    <div class="flex flex-wrap items-center gap-2">
                        <button
                            type="button"
                            class="rounded-lg border px-3 py-1.5 text-[12px] font-medium"
                            :class="divChipClass('')"
                            @click="applyFilters({ div: '', page: 1 })"
                        >
                            All divisions
                        </button>
                        <button
                            v-for="code in divisionOrder"
                            :key="code"
                            type="button"
                            class="rounded-lg border px-3 py-1.5 text-[12px] font-medium"
                            :class="divChipClass(code)"
                            @click="applyFilters({ div: code, page: 1 })"
                        >
                            {{ code }}
                        </button>
                    </div>

                    <div class="flex flex-wrap gap-2">
                        <select
                            class="rounded-xl border border-[var(--border)] bg-[var(--surface)] px-3 py-2 text-[12px] text-[var(--text)]"
                            :value="p.status"
                            @change="applyFilters({ status: $event.target.value, page: 1 })"
                        >
                            <option value="">All status</option>
                            <option v-for="st in p.allowedStatuses || []" :key="st" :value="st">{{ st }}</option>
                        </select>
                        <select
                            class="rounded-xl border border-[var(--border)] bg-[var(--surface)] px-3 py-2 text-[12px] text-[var(--text)]"
                            :value="p.priority"
                            @change="applyFilters({ priority: $event.target.value, page: 1 })"
                        >
                            <option value="">All priority</option>
                            <option value="urgent">Urgent</option>
                            <option value="high">High</option>
                            <option value="normal">Normal</option>
                            <option value="low">Low</option>
                        </select>
                        <select
                            class="rounded-xl border border-[var(--border)] bg-[var(--surface)] px-3 py-2 text-[12px] text-[var(--text)]"
                            :value="p.sort"
                            @change="applyFilters({ sort: $event.target.value, page: 1 })"
                        >
                            <option value="newest">Newest first</option>
                            <option value="oldest">Oldest first</option>
                            <option value="status">By status</option>
                            <option value="priority">By priority</option>
                        </select>
                        <Link
                            v-if="p.hasActiveFilters"
                            :href="p.jobsIndexPath || '/admin/jobs'"
                            class="rounded-xl border border-[var(--border)] px-3 py-2 text-[12px] text-[var(--muted)] hover:text-[var(--text)]"
                        >
                            Clear filters
                        </Link>
                    </div>

                    <p v-if="pageRangeLabel" class="text-[12px] text-[var(--muted)]">{{ pageRangeLabel }}</p>
                </template>

                <template #default>
                    <div
                        v-if="showFilteredEmpty"
                        class="flex flex-col items-center justify-center px-4 py-16 text-center text-[13px] text-[var(--muted)]"
                    >
                        <p>No jobs match these filters.</p>
                        <Link
                            :href="p.jobsIndexPath || '/admin/jobs'"
                            class="mt-3 text-[12px] font-semibold text-[var(--accent)] no-underline hover:underline"
                        >
                            Clear filters
                        </Link>
                    </div>
                    <DataTable v-else caption="All jobs" :columns="columns" :rows="rows" row-key="id">
                        <template #cell-job_number="{ row }">
                            <Link :href="jobUrl(row.id)" class="font-mono font-semibold text-[var(--accent)] hover:underline">
                                {{ row.job_number }}
                            </Link>
                        </template>
                        <template #cell-customer_name="{ row }">
                            <div>
                                <Link
                                    v-if="row.customer_id"
                                    :href="customerUrl(row.customer_id)"
                                    class="font-semibold text-[var(--text)] hover:underline"
                                >
                                    {{ row.customer_name || '—' }}
                                </Link>
                                <span v-else class="font-semibold">{{ row.customer_name || '—' }}</span>
                                <div v-if="row.area || row.mobile" class="text-[11px] text-[var(--muted)]">
                                    <span v-if="row.area">{{ row.area }}</span>
                                    <span v-if="row.area && row.mobile"> · </span>
                                    <span v-if="row.mobile">{{ row.mobile }}</span>
                                </div>
                            </div>
                        </template>
                        <template #cell-service_type="{ row }">
                            <span>{{ row.service_type }}</span>
                            <div v-if="row.description" class="text-[11px] text-[var(--muted)]">{{ row._desc_short }}</div>
                        </template>
                        <template #cell-short_code="{ row }">
                            <span class="font-semibold">{{ row.short_code || '—' }}</span>
                        </template>
                        <template #cell-status="{ row }">
                            <StatusBadge :status="row.status" :label="row.status" />
                        </template>
                        <template #cell-priority="{ row }">
                            <StatusBadge :status="row.priority" :label="row.priority" />
                        </template>
                        <template #cell-total_amount="{ row }">
                            <span v-if="row.total_amount != null" class="tabular-nums">
                                ₹{{ Number(row.total_amount).toLocaleString('en-IN') }}
                            </span>
                            <span v-else>—</span>
                        </template>
                        <template #summary>
                            <span class="text-[var(--muted)]">{{ p.hasActiveFilters ? 'Filtered' : 'All' }}</span>
                            {{ p.jobs?.total ?? 0 }} job<span v-if="p.jobs?.total !== 1">s</span>
                        </template>
                    </DataTable>
                </template>

                <template #footer>
                    <div
                        v-if="p.jobs?.links?.length"
                        class="flex flex-wrap gap-2 border-t border-[var(--border)]/40 pt-3 text-[12px]"
                    >
                        <Link
                            v-for="l in p.jobs.links"
                            v-show="l.url"
                            :key="String(l.label) + l.url"
                            :href="l.url"
                            class="rounded-lg border border-[var(--border)] px-2 py-1"
                            :class="{ 'bg-[var(--accent-bg)]': l.active }"
                            preserve-scroll
                        >
                            {{ paginationLabel(l.label) }}
                        </Link>
                    </div>
                </template>
            </AdminJobsWorkspaceLayout>
        </div>
    </AppShell>
</template>
