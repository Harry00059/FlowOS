<script setup>
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppShell from '../../Layouts/AppShell.vue';

const page = usePage();
const p = computed(() => page.props);

const breadcrumbs = computed(() => [
    { label: 'Dashboard', href: p.value.flowos?.homeUrl || '/admin' },
    { label: 'Daily job approval' },
]);

const divBadgeTw = {
    GC: 'bg-yellow-500 text-gray-900',
    CP: 'bg-violet-600 text-white',
    DC: 'bg-emerald-600 text-white',
    AU: 'bg-amber-600 text-white',
};

const statusBadgeTw = {
    Pending: 'border-amber-500/40 bg-amber-500/15 text-amber-300',
    'In Progress': 'border-yellow-400/40 bg-yellow-400/10 text-yellow-200',
    'On Hold': 'border-red-500/40 bg-red-500/15 text-red-300',
    Completed: 'border-emerald-500/40 bg-emerald-500/15 text-emerald-300',
    Delivered: 'border-teal-500/40 bg-teal-500/15 text-teal-300',
    Cancelled: 'border-gray-500/50 bg-gray-700/60 text-gray-400',
};

const divisionKeys = computed(() => Object.keys(p.value.byDivision || {}));

const todayHeading = computed(() => {
    const t = p.value.today;
    if (!t) {
        return '';
    }
    try {
        return new Date(t + 'T12:00:00').toLocaleDateString(undefined, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
    } catch {
        return t;
    }
});

function jobUrl(jobNumber) {
    const path = p.value.jobsIndexPath || '/admin/jobs';
    const q = jobNumber || '';

    return `${path}?${new URLSearchParams({ q }).toString()}`;
}

function customerUrl(id) {
    const tpl = p.value.customerShowUrlTpl || '';
    if (!tpl || !id) {
        return '#';
    }

    return tpl.split('__ID__').join(String(id));
}

function statusTw(status) {
    return statusBadgeTw[status] || 'border-gray-500/50 bg-gray-700/60 text-gray-400';
}

function divTw(code) {
    return divBadgeTw[code] || 'bg-gray-600 text-white';
}

function formatApprovedAt(iso) {
    if (!iso) {
        return '';
    }
    try {
        return new Date(iso).toLocaleString(undefined, { day: '2-digit', month: 'short', year: 'numeric', hour: 'numeric', minute: '2-digit' });
    } catch {
        return '';
    }
}

function submitApproveAll() {
    router.post(p.value.approveDayUrl, { approve_all: '1' }, { preserveScroll: true });
}
</script>

<template>
    <AppShell title="Daily job approval" :breadcrumbs="breadcrumbs">
        <div class="mb-6">
            <div class="flex flex-wrap items-center gap-3">
                <span
                    class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-[var(--border)] bg-[var(--surface2)] text-[var(--muted)]"
                >
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                        <path
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            d="M9 12h3.75M9 15h3.75M9 18h3.75m3 .75H18a2.25 2.25 0 002.25-2.25V6.108c0-1.135-.845-2.098-1.976-2.192a48.424 48.424 0 00-1.123-.08m-5.801 0c-.065.21-.1.433-.1.664 0 .414.336.75.75.75h4.5a.75.75 0 00.75-.75 2.25 2.25 0 00-.1-.664m-5.8 0A2.251 2.251 0 0113.5 2.25H15c1.012 0 1.867.668 2.15 1.586m-5.8 0c-.376.023-.75.05-1.124.08C9.095 4.01 8.25 4.973 8.25 6.108V8.25m0 0H4.875c-.621 0-1.125.504-1.125 1.125v11.25c0 .621.504 1.125 1.125 1.125h9.75c.621 0 1.125-.504 1.125-1.125V9.375c0-.621-.504-1.125-1.125-1.125H8.25z"
                        />
                    </svg>
                </span>
                <h2 class="text-xl font-bold text-[var(--text)]">Daily job approval</h2>
            </div>
            <p class="mt-2 text-[12px] text-[var(--muted)]">
                {{ todayHeading }}
                · {{ p.todayJobCount }} job{{ p.todayJobCount !== 1 ? 's' : '' }} today
                <span class="text-[var(--muted)]">· Cutoff {{ p.cutoff }}</span>
            </p>
        </div>

        <template v-if="!p.hasApprovalColumns">
            <div class="rounded-xl border border-amber-500/30 bg-amber-500/10 px-5 py-4 text-[13px] text-amber-100" role="status">
                The <code class="rounded bg-black/20 px-1.5">jobs</code> table does not have
                <code class="rounded bg-black/20 px-1.5">admin_approved</code> (and related columns). Run your legacy migration or add these
                columns.
            </div>
        </template>
        <template v-else-if="p.todayJobCount === 0">
            <div class="py-16 text-center text-[var(--muted)]">
                <p class="text-[1.15rem] font-medium text-[var(--text)]">No jobs today yet.</p>
                <p class="mt-2 text-[12px]">
                    Jobs dated today (on or after the cutoff) will appear here for end-of-day approval.
                </p>
            </div>
        </template>
        <template v-else>
            <section v-for="code in divisionKeys" :key="code" class="mb-8">
                <div class="mb-3 flex items-center gap-3 border-b border-[var(--border)] pb-2">
                    <span class="rounded-full px-3 py-1 text-[12px] font-bold" :class="divTw(code)">{{ code }}</span>
                    <h3 class="text-[14px] font-bold text-[var(--text)]">
                        {{ (p.byDivision[code][0] && p.byDivision[code][0].division_name) || code }} —
                        {{ p.byDivision[code].length }} job{{ p.byDivision[code].length !== 1 ? 's' : '' }}
                    </h3>
                </div>
                <div class="grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-3">
                    <article
                        v-for="j in p.byDivision[code]"
                        :key="j.id"
                        class="rounded-[var(--radius,12px)] border p-4 transition hover:border-[var(--accent-border)]/30"
                        :class="
                            j.admin_approved
                                ? 'border-emerald-500/25 bg-emerald-500/[0.08] opacity-95'
                                : 'border-[var(--border)] bg-[var(--surface)]'
                        "
                    >
                        <div class="mb-2 flex items-start justify-between gap-2">
                            <Link :href="jobUrl(j.job_number)" class="font-mono text-[13px] font-bold text-[var(--accent)] no-underline hover:underline">
                                {{ j.job_number }}
                            </Link>
                            <span class="flex h-8 w-8 items-center justify-center text-[var(--muted)]" :title="j.admin_approved ? 'Approved' : 'Pending approval'">
                                <svg v-if="j.admin_approved" class="h-5 w-5 text-emerald-400/90" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
                                </svg>
                                <svg v-else class="h-5 w-5 text-amber-300/90" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                                </svg>
                            </span>
                        </div>
                        <div class="mb-1 text-[13px] font-semibold text-[var(--text)]">
                            <Link
                                v-if="Number(j.customer_id) > 0"
                                :href="customerUrl(j.customer_id)"
                                class="text-inherit no-underline hover:text-[var(--accent)]"
                            >
                                {{ j.customer_name || '—' }}
                            </Link>
                            <span v-else>{{ j.customer_name || '—' }}</span>
                        </div>
                        <p class="mb-2 text-[12px] text-[var(--muted)]">{{ j.service_type || '—' }}</p>
                        <div class="flex flex-wrap items-center gap-2 text-[11px] text-[var(--muted)]">
                            <span class="inline-flex rounded-full border px-2.5 py-0.5 text-[10px] font-bold" :class="statusTw(j.status)">
                                {{ j.status || '—' }}
                            </span>
                            <span class="inline-flex items-center gap-1">
                                <svg class="h-3.5 w-3.5 opacity-80" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                                </svg>
                                {{ j.created_by_name || '—' }}
                            </span>
                            <span class="inline-flex items-center gap-1">
                                <svg class="h-3.5 w-3.5 opacity-80" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                                </svg>
                                {{ Number(j.timeline_count || 0) }} timeline
                            </span>
                        </div>
                        <div class="mt-2 flex flex-wrap gap-2 text-[11px]">
                            <template v-if="j.admin_approved">
                                <span class="inline-flex items-center gap-1 font-semibold text-emerald-300">
                                    <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                                    </svg>
                                    Approved
                                </span>
                                <span v-if="j.approved_at" class="text-[var(--muted)]">{{ formatApprovedAt(j.approved_at) }}</span>
                            </template>
                            <span v-else class="inline-flex items-center gap-1 font-semibold text-amber-200">
                                <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                                </svg>
                                Pending
                            </span>
                        </div>
                    </article>
                </div>
            </section>

            <div
                class="sticky bottom-0 z-20 -mx-1 mt-8 flex flex-wrap items-center justify-between gap-4 border-t border-[var(--border)] bg-[var(--bg)]/95 px-1 py-5 backdrop-blur sm:-mx-0"
            >
                <p class="text-[13px] text-[var(--muted)]">
                    {{ p.unapprovedCount }} job{{ p.unapprovedCount !== 1 ? 's' : '' }} pending approval
                </p>
                <button
                    type="button"
                    class="inline-flex w-full items-center justify-center gap-2 rounded-xl bg-gradient-to-br from-emerald-600 to-emerald-500 px-8 py-4 text-[15px] font-bold text-white shadow-lg transition hover:-translate-y-0.5 hover:shadow-emerald-500/30 disabled:cursor-not-allowed disabled:opacity-50 disabled:hover:translate-y-0 sm:w-auto"
                    :disabled="p.unapprovedCount === 0"
                    @click="submitApproveAll"
                >
                    <svg class="h-5 w-5 text-white" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                    </svg>
                    Approve all today’s jobs
                </button>
            </div>
        </template>
    </AppShell>
</template>
