<script setup>
import { Head, Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AppShell from '../../../Layouts/AppShell.vue';

const props = defineProps({
    customer: { type: Object, required: true },
    recentJobs: { type: Array, default: () => [] },
    jobSummary: { type: Object, required: true },
    invoiceSummary: { type: Object, default: null },
    divisionCode: { type: String, default: '' },
    divisionChipClass: { type: String, default: '' },
    crmUrl: { type: String, required: true },
    invoicesUrl: { type: String, required: true },
    jobsFilterUrl: { type: String, required: true },
});

const copied = ref(false);

const breadcrumbs = computed(() => [
    { label: 'Customers', href: '/admin/customers' },
    { label: 'Profile' },
]);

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

function lastJobLabel() {
    const v = props.jobSummary?.last_job_at;
    if (!v) {
        return '—';
    }
    return fmtDate(v);
}

function lastInvLabel() {
    const v = props.invoiceSummary?.last_at;
    if (!v) {
        return '';
    }
    return fmtDate(v);
}

function copyPhone() {
    const m = props.customer?.mobile;
    if (!m || !navigator.clipboard?.writeText) {
        return;
    }
    navigator.clipboard.writeText(String(m));
    copied.value = true;
    setTimeout(() => {
        copied.value = false;
    }, 1600);
}

function goJob(jobId) {
    window.location.href = `/employee/jobs/${jobId}`;
}
</script>

<template>
    <div>
        <Head :title="`${customer.name || 'Customer'} — SST Ventures OS`" />

        <AppShell :title="customer.name || 'Customer'" :breadcrumbs="breadcrumbs">
            <div class="admin-cust-profile space-y-6">
                <div class="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <h1 class="text-xl font-bold text-[var(--text)]">{{ customer.name || 'Customer' }}</h1>
                        <p class="mt-1 text-[13px] text-[var(--muted)]">
                            Customer #{{ customer.id }}<template v-if="divisionCode"> · {{ divisionCode }}</template>
                        </p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <span
                            v-if="divisionCode"
                            class="inline-flex rounded-full border px-3 py-1 text-[11px] font-semibold"
                            :class="divisionChipClass"
                            >{{ divisionCode }}</span
                        >
                        <Link
                            :href="crmUrl"
                            class="inline-flex rounded-lg border border-[var(--accent-border)] bg-[var(--accent-bg)] px-4 py-2 text-[13px] font-semibold text-[var(--accent)] no-underline transition hover:opacity-95"
                            >CRM profile</Link
                        >
                        <Link
                            v-if="invoiceSummary !== null"
                            :href="invoicesUrl"
                            class="inline-flex rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-4 py-2 text-[13px] font-semibold text-[var(--text)] no-underline ring-1 ring-[var(--border)] transition hover:ring-[var(--accent)]"
                            >Invoices</Link
                        >
                        <Link
                            :href="jobsFilterUrl"
                            class="inline-flex rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-4 py-2 text-[13px] font-semibold text-[var(--accent)] no-underline ring-1 ring-[var(--border)] transition hover:ring-[var(--accent)]"
                            >Jobs</Link
                        >
                    </div>
                </div>

                <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    <div class="admin-cust-kpi rounded-xl border border-[var(--border)] bg-[var(--surface)] p-4 shadow-sm">
                        <p class="text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Total jobs</p>
                        <p class="mt-1 text-2xl font-bold tabular-nums text-[var(--text)]">{{ Number(jobSummary.total || 0).toLocaleString() }}</p>
                    </div>
                    <div class="admin-cust-kpi rounded-xl border border-[var(--border)] bg-[var(--surface)] p-4 shadow-sm">
                        <p class="text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Active now</p>
                        <p class="mt-1 text-2xl font-bold tabular-nums text-[var(--accent)]">{{ Number(jobSummary.active || 0).toLocaleString() }}</p>
                    </div>
                    <div class="admin-cust-kpi rounded-xl border border-[var(--border)] bg-[var(--surface)] p-4 shadow-sm">
                        <p class="text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Last activity</p>
                        <p class="mt-1 text-[15px] font-semibold text-[var(--text)]">{{ lastJobLabel() }}</p>
                    </div>
                    <div class="admin-cust-kpi rounded-xl border border-[var(--border)] bg-[var(--surface)] p-4 shadow-sm">
                        <p class="text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Invoices</p>
                        <template v-if="invoiceSummary !== null">
                            <p class="mt-1 text-2xl font-bold tabular-nums text-[var(--text)]">{{ Number(invoiceSummary.count || 0).toLocaleString() }}</p>
                            <p v-if="invoiceSummary.last_at" class="mt-1 text-[11px] text-[var(--muted)]">Latest {{ lastInvLabel() }}</p>
                        </template>
                        <p v-else class="mt-1 text-[13px] text-[var(--muted)]">Not available</p>
                    </div>
                </div>

                <div class="grid gap-6 lg:grid-cols-3">
                    <div class="admin-cust-kpi rounded-xl border border-[var(--border)] bg-[var(--surface)] p-5 lg:col-span-1">
                        <div class="space-y-1 border-b border-[var(--border)] pb-4">
                            <h2 class="text-[13px] font-bold text-[var(--text)]">Contact</h2>
                            <p class="text-[11px] text-[var(--muted)]">Details on file</p>
                        </div>
                        <dl class="space-y-4 pt-6 text-[13px]">
                            <div v-if="customer.mobile">
                                <dt class="text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Phone</dt>
                                <dd class="mt-1 flex flex-wrap items-center gap-2">
                                    <span class="font-mono text-[var(--text)]">{{ customer.mobile }}</span>
                                    <button
                                        type="button"
                                        class="rounded-md border border-[var(--border)] bg-[var(--surface2)] px-2 py-1 text-[11px] font-semibold text-[var(--accent)] transition hover:border-[var(--accent)]"
                                        @click="copyPhone"
                                    >
                                        {{ copied ? 'Copied' : 'Copy' }}
                                    </button>
                                </dd>
                            </div>
                            <div v-if="customer.email">
                                <dt class="text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Email</dt>
                                <dd class="mt-1 break-all text-[var(--text)]">{{ customer.email }}</dd>
                            </div>
                            <div>
                                <dt class="text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Area</dt>
                                <dd class="mt-1 text-[var(--text)]">{{ customer.area || '—' }}</dd>
                            </div>
                        </dl>
                    </div>

                    <div class="overflow-hidden rounded-xl border border-[var(--border)] bg-[var(--surface)] lg:col-span-2">
                        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-[var(--border)] px-6 py-4">
                            <div>
                                <h2 class="text-[13px] font-bold text-[var(--text)]">Recent jobs</h2>
                                <p class="mt-0.5 text-[11px] text-[var(--muted)]">Latest activity — select a row to open the job</p>
                            </div>
                        </div>
                        <div v-if="recentJobs.length === 0" class="px-6 py-10 text-center text-[13px] text-[var(--muted)]">No jobs linked yet.</div>
                        <div v-else class="flowos-data-table__scroll">
                            <table class="w-full min-w-[480px] border-collapse text-left text-[13px]">
                                <thead>
                                    <tr class="border-b border-[var(--border)] bg-[var(--surface2)] text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">
                                        <th class="px-4 py-2.5">Job</th>
                                        <th class="px-4 py-2.5">Status</th>
                                        <th class="px-4 py-2.5">Created</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr
                                        v-for="j in recentJobs"
                                        :key="j.id"
                                        class="cursor-pointer border-b border-[var(--border)] transition last:border-0 hover:bg-[var(--surface2)]/60"
                                        role="link"
                                        tabindex="0"
                                        @click="goJob(j.id)"
                                        @keydown.enter.prevent="goJob(j.id)"
                                    >
                                        <td class="px-4 py-2.5 font-medium text-[var(--accent)] underline-offset-2 hover:underline">{{ j.job_number || '#' + j.id }}</td>
                                        <td class="px-4 py-2.5 text-[var(--muted)]">{{ j.status || '—' }}</td>
                                        <td class="px-4 py-2.5 text-[12px] text-[var(--muted)]">{{ j.created_at ? fmtDate(j.created_at) : '—' }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </AppShell>
    </div>
</template>
