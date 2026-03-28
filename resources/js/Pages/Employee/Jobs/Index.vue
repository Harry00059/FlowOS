<script setup>
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed, onMounted, onUnmounted } from 'vue';
import DataTable from '../../../Components/DataTable.vue';
import StatusBadge from '../../../Components/StatusBadge.vue';
import AppShell from '../../../Layouts/AppShell.vue';

const page = usePage();
const p = computed(() => page.props);

const columns = [
    { key: 'job_number', label: 'Job' },
    { key: 'customer_name', label: 'Customer' },
    { key: 'short_code', label: 'Div' },
    { key: 'status', label: 'Status' },
    { key: 'priority', label: 'Priority' },
];

const rows = computed(() => p.value.jobs || []);

function showUrl(id) {
    const tpl = p.value.jobShowUrlTpl || '';
    if (!tpl || !id) {
        return '#';
    }

    return tpl.split('__ID__').join(String(id));
}

function panelHref(id) {
    const u = new URL(page.url, window.location.origin);
    u.searchParams.set('panel', String(id));

    return u.pathname + u.search;
}

function closePanel() {
    const u = new URL(page.url, window.location.origin);
    u.searchParams.delete('panel');
    router.visit(u.pathname + u.search, { preserveScroll: true });
}

function onKey(e) {
    if (e.key === 'Escape' && p.value.panelJobId) {
        closePanel();
    }
}

onMounted(() => document.addEventListener('keydown', onKey));
onUnmounted(() => document.removeEventListener('keydown', onKey));
</script>

<template>
    <AppShell title="My jobs">
        <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
            <p class="text-sm text-[var(--muted)]">{{ p.pageHeadingSubtitle }}</p>
            <Link
                v-if="p.employeeJobsCreateUrl"
                :href="p.employeeJobsCreateUrl"
                class="rounded-xl bg-[var(--accent-bg)] px-4 py-2 text-sm font-semibold text-[var(--accent)] ring-1 ring-[var(--accent-border)] flowos-lift"
            >
                New job
            </Link>
        </div>

        <DataTable :columns="columns" :rows="rows" row-key="id">
            <template #cell-job_number="{ row }">
                <Link :href="panelHref(row.id)" class="font-mono text-[var(--accent)] hover:underline" preserve-scroll>
                    {{ row.job_number }}
                </Link>
            </template>
            <template #cell-status="{ row }">
                <StatusBadge :status="row.status" :label="row.status" />
            </template>
            <template #cell-priority="{ row }">
                <StatusBadge :status="row.priority" :label="row.priority" />
            </template>
            <template #summary>
                <span class="text-[var(--muted)]">Total listed:</span> {{ p.total }} ·
                <span class="tabular-nums text-[var(--text)]">{{ p.stats?.pending ?? 0 }} pending</span>
            </template>
        </DataTable>

        <div
            v-if="p.panelJob && p.panelJobId"
            class="fixed inset-y-0 right-0 z-[100] flex w-full max-w-md flex-col border-l border-[var(--border)] bg-[var(--surface)] shadow-2xl"
        >
            <div class="flex items-center justify-between border-b border-[var(--border)] p-4">
                <h3 class="font-mono text-sm font-bold">{{ p.panelJob.job_number }}</h3>
                <button type="button" class="rounded-lg border border-[var(--border)] px-2 py-1 text-[12px]" @click="closePanel">
                    Close
                </button>
            </div>
            <div class="flex-1 overflow-auto p-4 text-sm">
                <StatusBadge :status="p.panelJob.status" :label="p.panelJob.status" />
                <p class="mt-3 text-[var(--text)]">{{ p.panelJob.customer_name }}</p>
                <p class="text-[var(--muted)]">{{ p.panelJob.mobile }}</p>
                <p class="mt-2 text-[var(--muted)]">{{ p.panelJob.service_type }}</p>
                <p v-if="p.panelJob.total_amount != null" class="mt-3 tabular-nums text-lg font-semibold">
                    ₹{{ Number(p.panelJob.total_amount).toLocaleString('en-IN') }}
                </p>
                <Link :href="showUrl(p.panelJob.id)" class="mt-6 inline-block text-[var(--accent)] hover:underline"> Full page → </Link>
            </div>
        </div>
        <div v-if="p.panelJob && p.panelJobId" class="fixed inset-0 z-[90] bg-black/40 md:bg-black/30" @click="closePanel" />
    </AppShell>
</template>
