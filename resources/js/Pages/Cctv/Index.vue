<script setup>
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import AppShell from '../../Layouts/AppShell.vue';
import { paginationLabel } from '../../lib/paginationLabel';

const page = usePage();

const props = defineProps({
    hasTable: { type: Boolean, default: true },
    hasStatusColumn: { type: Boolean, default: false },
    quotations: { type: Object, default: null },
    stats: { type: Object, default: null },
    search: { type: String, default: '' },
    statusFilter: { type: String, default: '' },
    breadcrumbRoot: { type: String, default: '/' },
    routes: { type: Object, default: () => ({}) },
});

const q = ref(props.search || '');
const status = ref(props.statusFilter || '');

watch(
    () => [props.search, props.statusFilter],
    () => {
        q.value = props.search || '';
        status.value = props.statusFilter || '';
    },
);

const rows = computed(() => props.quotations?.data ?? []);
const meta = computed(() => props.quotations ?? {});

function applyFilters(e) {
    e?.preventDefault?.();
    const params = {};
    if (q.value.trim()) {
        params.q = q.value.trim();
    }
    if (status.value && props.hasStatusColumn) {
        params.status = status.value;
    }
    router.get(props.routes.index || page.url, params, { preserveState: true, replace: true });
}

function goPage(url) {
    if (!url) {
        return;
    }
    router.visit(url, { preserveState: true, preserveScroll: true });
}

const breadcrumbs = computed(() => [
    { label: 'Home', href: props.breadcrumbRoot },
    { label: 'CCTV quotations' },
]);
</script>

<template>
    <div>
        <Head title="CCTV quotations — SST Ventures OS" />

        <AppShell title="CCTV quotations" :breadcrumbs="breadcrumbs">
            <div class="space-y-6">
                <div class="flex flex-col gap-3 border-b border-[var(--border)] pb-5 sm:flex-row sm:items-start sm:justify-between">
                    <div>
                        <h1 class="text-xl font-extrabold tracking-tight text-[var(--text)]">CCTV quotations</h1>
                        <p class="mt-1 text-[13px] text-[var(--muted)]">GC division estimates and margin-aligned pricing.</p>
                    </div>
                    <Link
                        v-if="hasTable"
                        :href="routes.create"
                        class="inline-flex items-center justify-center rounded-xl bg-gradient-to-r from-violet-600 to-violet-500 px-5 py-2.5 text-[13px] font-bold text-white no-underline shadow-lg shadow-violet-500/20 hover:brightness-105"
                    >
                        New quotation
                    </Link>
                </div>

                <div v-if="!hasTable" class="rounded-xl border border-amber-500/30 bg-amber-500/10 px-5 py-4 text-[13px] text-amber-100" role="status">
                    The
                    <code class="rounded bg-black/20 px-1.5 py-0.5 text-[12px]">gc_cctv_quotations</code>
                    table is missing. Run migrations.
                </div>

                <template v-else>
                    <div v-if="stats" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                        <div class="rounded-xl border border-[var(--border)] bg-[var(--surface2)] px-4 py-3">
                            <div class="text-[10px] font-bold uppercase tracking-wider text-[var(--muted)]">Total</div>
                            <div class="mt-1 text-xl font-extrabold text-[var(--text)]">{{ stats.total }}</div>
                        </div>
                        <div v-if="hasStatusColumn" class="rounded-xl border border-[var(--border)] bg-[var(--surface2)] px-4 py-3">
                            <div class="text-[10px] font-bold uppercase tracking-wider text-[var(--muted)]">Pending</div>
                            <div class="mt-1 text-xl font-extrabold text-amber-300">{{ stats.pending }}</div>
                        </div>
                        <div v-if="hasStatusColumn" class="rounded-xl border border-[var(--border)] bg-[var(--surface2)] px-4 py-3">
                            <div class="text-[10px] font-bold uppercase tracking-wider text-[var(--muted)]">Approved</div>
                            <div class="mt-1 text-xl font-extrabold text-emerald-300">{{ stats.approved }}</div>
                        </div>
                        <div class="rounded-xl border border-[var(--border)] bg-[var(--surface2)] px-4 py-3 sm:col-span-2 lg:col-span-1">
                            <div class="text-[10px] font-bold uppercase tracking-wider text-[var(--muted)]">Pipeline value</div>
                            <div class="mt-1 text-xl font-extrabold text-[#FFEE32]">₹{{ Number(stats.total_value || 0).toLocaleString('en-IN') }}</div>
                        </div>
                    </div>

                    <form class="flex flex-wrap items-end gap-2" @submit="applyFilters">
                        <div>
                            <label for="cctv-q" class="sr-only">Search</label>
                            <input
                                id="cctv-q"
                                v-model="q"
                                type="search"
                                placeholder="Estimate # or customer…"
                                class="min-w-[200px] rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2 text-[13px] text-[var(--text)]"
                            />
                        </div>
                        <div v-if="hasStatusColumn">
                            <label for="cctv-status" class="sr-only">Status</label>
                            <select
                                id="cctv-status"
                                v-model="status"
                                class="rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2 text-[13px] text-[var(--text)]"
                            >
                                <option value="">All statuses</option>
                                <option value="pending">Pending</option>
                                <option value="approved">Approved</option>
                                <option value="cancelled">Cancelled</option>
                                <option value="converted">Converted</option>
                            </select>
                        </div>
                        <button
                            type="submit"
                            class="rounded-lg border border-violet-500/40 bg-violet-500/15 px-4 py-2 text-[12px] font-bold text-violet-100 hover:bg-violet-500/25"
                        >
                            Apply
                        </button>
                        <Link :href="routes.index" class="text-[12px] font-semibold text-[var(--muted)] no-underline hover:text-[var(--text)]">Reset</Link>
                    </form>

                    <div v-if="rows.length === 0" class="rounded-2xl border border-[var(--border)] bg-[var(--surface)] px-6 py-12 text-center text-[13px] text-[var(--muted)]">
                        <p>No quotations match your filters.</p>
                        <Link :href="routes.create" class="mt-3 inline-block font-semibold text-violet-300 no-underline hover:underline">Create first</Link>
                    </div>

                    <div v-else class="overflow-hidden rounded-2xl border border-[var(--border)]">
                        <div class="flowos-data-table__scroll">
                            <table class="min-w-full text-left text-[13px]">
                                <thead class="border-b border-[var(--border)] bg-[var(--surface2)] text-[10px] font-bold uppercase tracking-wider text-[var(--muted)]">
                                    <tr>
                                        <th class="px-4 py-3">Estimate</th>
                                        <th class="px-4 py-3">Customer</th>
                                        <th v-if="hasStatusColumn" class="px-4 py-3">Status</th>
                                        <th class="px-4 py-3 text-right">Total</th>
                                        <th class="px-4 py-3">Created</th>
                                        <th class="px-4 py-3 text-right"> </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="row in rows" :key="row.id" class="border-b border-[var(--border)]/60">
                                        <td class="px-4 py-3 font-mono text-[12px] text-[#FFEE32]">{{ row.estimate_no }}</td>
                                        <td class="px-4 py-3">{{ row.customer_name || '—' }}</td>
                                        <td v-if="hasStatusColumn" class="px-4 py-3 capitalize">{{ row.status || '—' }}</td>
                                        <td class="px-4 py-3 text-right font-semibold">₹{{ Number(row.total_selling || 0).toLocaleString('en-IN') }}</td>
                                        <td class="px-4 py-3 text-[12px] text-[var(--muted)]">
                                            {{ row.created_at ? new Date(row.created_at).toLocaleDateString('en-IN', { day: '2-digit', month: 'short', year: 'numeric' }) : '—' }}
                                        </td>
                                        <td class="px-4 py-3 text-right">
                                            <Link
                                                :href="`/cctv-quotations/${row.id}`"
                                                class="text-[12px] font-semibold text-violet-300 no-underline hover:underline"
                                            >
                                                View
                                            </Link>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div v-if="meta.links && meta.links.length > 3" class="flex flex-wrap items-center justify-center gap-2 py-4">
                        <button
                            v-for="(lnk, i) in meta.links"
                            :key="i"
                            type="button"
                            class="min-w-[2.25rem] rounded-lg border border-[var(--border)] px-2 py-1 text-[12px] font-semibold"
                            :class="lnk.active ? 'border-[#FFEE32] bg-[#FFEE32]/10 text-[#FFEE32]' : 'text-[var(--muted)] hover:text-[var(--text)]'"
                            :disabled="!lnk.url"
                            @click="goPage(lnk.url)"
                        >
                            <span>{{ paginationLabel(lnk.label) }}</span>
                        </button>
                    </div>
                </template>
            </div>
        </AppShell>
    </div>
</template>
