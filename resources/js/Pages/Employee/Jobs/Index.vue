<script setup>
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed, onMounted, onUnmounted, ref } from 'vue';
import DataTable from '../../../Components/DataTable.vue';
import StatusBadge from '../../../Components/StatusBadge.vue';
import AppShell from '../../../Layouts/AppShell.vue';
import { useDialogFocusTrap } from '../../../composables/useDialogFocusTrap';
import { priorityRowEdgeClass } from '../../../lib/employeeJobBadges';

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

const panelOpen = computed(() => !!(p.value.panelJob && p.value.panelJobId));
const panelRef = ref(null);
const copyHint = ref('');

useDialogFocusTrap(panelRef, panelOpen);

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

function rowClassFn(row) {
    return priorityRowEdgeClass(row.priority);
}

async function copyText(label, text) {
    try {
        await navigator.clipboard.writeText(text);
        copyHint.value = label;
        setTimeout(() => {
            copyHint.value = '';
        }, 2000);
    } catch {
        copyHint.value = 'Copy failed';
        setTimeout(() => {
            copyHint.value = '';
        }, 2000);
    }
}

function copyPanelUrl() {
    if (!p.value.panelJobId) {
        return;
    }
    const u = new URL(page.url, window.location.origin);
    copyText('Link copied', u.toString());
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
                class="rounded-xl bg-[var(--accent-bg)] px-4 py-2 text-sm font-semibold text-[var(--accent)] ring-1 ring-[var(--accent-border)] transition hover:opacity-95"
            >
                New job
            </Link>
        </div>

        <div
            v-if="!rows.length"
            class="data-surface rounded-2xl border border-[var(--border)]/60 px-6 py-14 text-center transition-opacity duration-200"
        >
            <p class="text-[15px] font-semibold text-[var(--text)]">No jobs yet</p>
            <p class="mt-2 text-[13px] text-[var(--muted)]">Create a job to see it listed here.</p>
            <Link
                v-if="p.employeeJobsCreateUrl"
                :href="p.employeeJobsCreateUrl"
                class="mt-6 inline-flex rounded-xl bg-[var(--accent-bg)] px-5 py-2.5 text-sm font-bold text-[var(--accent)] ring-1 ring-[var(--accent-border)] no-underline transition hover:opacity-95"
            >
                New job
            </Link>
        </div>

        <DataTable
            v-else
            caption="My jobs"
            :columns="columns"
            :rows="rows"
            row-key="id"
            :row-class-fn="rowClassFn"
        >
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

        <p v-if="p.panelJob && p.panelJobId" class="sr-only" role="status">
            Quick view: job {{ p.panelJob.job_number }}
        </p>

        <div
            v-if="p.panelJob && p.panelJobId"
            ref="panelRef"
            role="dialog"
            aria-modal="true"
            :aria-labelledby="'job-panel-title'"
            tabindex="-1"
            class="fixed inset-y-0 right-0 z-[100] flex w-full max-w-md flex-col border-l border-[var(--border)] bg-[var(--surface)] shadow-2xl outline-none"
            @keydown.escape.prevent="closePanel"
        >
                <div class="flex items-center justify-between border-b border-[var(--border)] p-4">
                    <h3 id="job-panel-title" class="font-mono text-sm font-bold">{{ p.panelJob.job_number }}</h3>
                    <button
                        type="button"
                        class="rounded-lg border border-[var(--border)] px-2 py-1 text-[12px] transition hover:bg-white/[0.06]"
                        @click="closePanel"
                    >
                        Close
                    </button>
                </div>
                <div class="flex-1 overflow-auto p-4 text-sm">
                    <p v-if="copyHint" class="mb-3 text-[11px] text-emerald-300" role="status">{{ copyHint }}</p>
                    <StatusBadge :status="p.panelJob.status" :label="p.panelJob.status" />
                    <p class="mt-3 text-[var(--text)]">{{ p.panelJob.customer_name }}</p>
                    <p class="text-[var(--muted)]">{{ p.panelJob.mobile }}</p>
                    <p class="mt-2 text-[var(--muted)]">{{ p.panelJob.service_type }}</p>
                    <p v-if="p.panelJob.total_amount != null" class="mt-3 text-lg font-semibold tabular-nums">
                        ₹{{ Number(p.panelJob.total_amount).toLocaleString('en-IN') }}
                    </p>
                    <div class="mt-5 flex flex-wrap gap-2">
                        <button
                            type="button"
                            class="rounded-lg border border-[var(--border)] px-3 py-1.5 text-[11px] font-semibold transition hover:bg-white/[0.06]"
                            @click="copyText('Job number copied', String(p.panelJob.job_number || ''))"
                        >
                            Copy number
                        </button>
                        <button
                            type="button"
                            class="rounded-lg border border-[var(--border)] px-3 py-1.5 text-[11px] font-semibold transition hover:bg-white/[0.06]"
                            @click="copyPanelUrl"
                        >
                            Copy link
                        </button>
                    </div>
                    <Link :href="showUrl(p.panelJob.id)" class="mt-6 inline-block text-[var(--accent)] hover:underline"> Full page → </Link>
                </div>
        </div>
        <div
            v-if="p.panelJob && p.panelJobId"
            class="fixed inset-0 z-[90] bg-black/40 md:bg-black/30"
            aria-hidden="true"
            @click="closePanel"
        />
    </AppShell>
</template>
