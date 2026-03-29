<script setup>
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed, nextTick, onMounted, ref, watch } from 'vue';
import JobShowSectionNav from '../../../Components/jobs/JobShowSectionNav.vue';
import { statusBadgeClasses } from '../../../lib/employeeJobBadges';
import AppShell from '../../../Layouts/AppShell.vue';
import EmployeeJobShowWorkspaceLayout from './EmployeeJobShowWorkspaceLayout.vue';
import JobShowLeft from './Partials/JobShowLeft.vue';
import JobShowRight from './Partials/JobShowRight.vue';

const page = usePage();

const props = defineProps({
    job: { type: Object, required: true },
    jobId: { type: Number, required: true },
    credentialRevealUrl: { type: String, default: '' },
    aiFinalSummaryUrl: { type: String, default: '' },
    role: { type: String, default: '' },
    canEdit: { type: [Boolean, Number], default: false },
    employeeEditUrl: { type: String, default: '' },
    crmCustomerUrl: { type: String, default: '' },
    crmCustomerShowUrl: { type: String, default: '' },
    callHref: { type: String, default: '' },
    waNumber: { type: String, default: '' },
    phaseTags: { type: Object, default: () => ({}) },
    isApproved: { type: Boolean, default: false },
    features: { type: Object, default: () => ({}) },
    approvedAtDisplay: { type: String, default: '' },
    inEodScope: { type: Boolean, default: true },
    unresolvedNotes: { type: Number, default: 0 },
    isNew: { type: [Boolean, Number], default: false },
    pri: { type: String, default: 'normal' },
    wfPct: { type: [Number, String], default: 0 },
    etaOverdue: { type: Boolean, default: false },
    totalAmount: { type: [Number, String], default: 0 },
    amountPaid: { type: [Number, String], default: 0 },
    balance: { type: [Number, String], default: 0 },
    payPct: { type: [Number, String], default: 0 },
    taxBreakdown: { type: Object, default: null },
    canRecordPay: { type: Boolean, default: false },
    jobInvoices: { type: Array, default: () => [] },
    pdfUrl: { type: String, default: '' },
    printUrl: { type: String, default: '' },
    shareUrl: { type: String, default: '' },
    primaryInvoice: { type: Object, default: null },
    invoiceListUrl: { type: String, required: true },
    paymentHistory: { type: Array, default: () => [] },
    qcTotal: { type: [Number, String], default: 0 },
    qcPct: { type: [Number, String], default: 0 },
    checklistRows: { type: Array, default: () => [] },
    timelineRows: { type: Array, default: () => [] },
    allowedStatuses: { type: Array, default: () => [] },
    viewStoreUrl: { type: String, required: true },
    hasIntake: { type: Boolean, default: false },
    showIntakeBlock: { type: Boolean, default: false },
    showCredential: { type: Boolean, default: false },
    customerStats: { type: Object, default: () => ({}) },
    employeesForAssign: { type: Array, default: () => [] },
    workloadByEmp: { type: Object, default: () => ({}) },
    stLower: { type: String, default: '' },
    canAiFinalSummary: { type: Boolean, default: false },
    aiFinalDescription: { type: String, default: '' },
    showAiGenerate: { type: Boolean, default: false },
    showAiRegenerate: { type: Boolean, default: false },
    aiRegenUsed: { type: Boolean, default: false },
    flowchatHref: { type: String, default: '' },
    newJobUrl: { type: String, default: '' },
    createInvoiceUrl: { type: String, default: '' },
    fcThreadId: { type: Number, default: 0 },
    fcUnread: { type: Number, default: 0 },
    flowchatEmbedApiUrl: { type: String, default: '' },
    flowchatSseUrl: { type: String, default: '' },
    flowchatEmbedPlaceholder: { type: String, default: '' },
    jobsIndexUrl: { type: String, required: true },
});

const tlFilter = ref('all');
const newStatus = ref('');
const showCheckout = ref(false);
const showOnHold = ref(false);
const tlFileLabel = ref('');

watch(newStatus, (v) => {
    showCheckout.value = v === 'Completed';
    showOnHold.value = v === 'On Hold';
});

const shellTitle = computed(() => String(props.job?.job_number ?? 'Job'));
const headTitle = computed(() => `${shellTitle.value} — SST Ventures OS`);

const csrfToken = computed(() => String(page.props.csrf_token || ''));

const sessionSuccess = computed(() => page.props.flash?.success || '');
const sessionError = computed(() => page.props.flash?.error || '');

function initRecent() {
    try {
        const job = {
            id: Number(props.jobId),
            number: String(props.job.job_number ?? ''),
            name: String(props.job.customer_name ?? ''),
        };
        let list = JSON.parse(localStorage.getItem('sst-recent-jobs') || '[]');
        list = list.filter((x) => x.id !== job.id);
        list.unshift(job);
        localStorage.setItem('sst-recent-jobs', JSON.stringify(list.slice(0, 5)));
    } catch {
        //
    }
}

function scrollToChat() {
    const el = document.getElementById('fcJobChatCard');
    if (!el) {
        return;
    }
    el.scrollIntoView({ behavior: 'smooth', block: 'center' });
    el.classList.add('ring-2', 'ring-amber-400/40', 'rounded-2xl');
    setTimeout(() => el.classList.remove('ring-2', 'ring-amber-400/40', 'rounded-2xl'), 1600);
}

onMounted(() => {
    initRecent();
    const h = (location.hash || '').toLowerCase();
    if (h === '#chat' || h === '#flowchat') {
        nextTick(() => scrollToChat());
    }
});

function customerProfileLink() {
    return props.crmCustomerShowUrl || (props.job.customer_id ? props.crmCustomerUrl : '');
}
</script>

<template>
    <Head :title="headTitle" />
    <AppShell :title="shellTitle">
        <div class="flex min-h-0 flex-1 flex-col">
            <EmployeeJobShowWorkspaceLayout>
                <template #header>
                    <div class="flex flex-wrap items-start justify-between gap-4">
                        <div class="flex flex-wrap items-center gap-3">
                    <Link
                        :href="jobsIndexUrl"
                        class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-[var(--border)] text-[var(--muted)] hover:border-amber-500/40 hover:text-amber-200"
                        title="Back"
                    >
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <polyline points="15 18 9 12 15 6" />
                        </svg>
                    </Link>
                        <div>
                        <h1 class="text-lg font-bold text-[var(--text)]">{{ job.job_number }}</h1>
                        <p class="mt-0.5 text-[13px] text-[var(--muted)]">
                            {{ job.service_type || '—' }}
                            <span class="opacity-50">·</span>
                            {{ job.assigned_name ?? 'Unassigned' }}
                            <template v-if="job.customer_id">
                                <span class="opacity-50">·</span>
                                <Link v-if="customerProfileLink()" :href="customerProfileLink()" class="font-semibold text-[var(--accent)] no-underline hover:underline">{{
                                    job.customer_name
                                }}</Link>
                                <template v-else>{{ job.customer_name }}</template>
                            </template>
                        </p>
                        </div>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                    <Link
                        v-if="role === 'employee' && canEdit"
                        :href="employeeEditUrl"
                        class="inline-flex items-center gap-1.5 rounded-xl border border-[var(--border)] px-3 py-2 text-[12px] font-semibold text-[var(--text)] no-underline hover:border-amber-500/35"
                        >Edit job</Link
                    >
                    <a
                        v-else-if="['admin', 'accountant'].includes(role) && crmCustomerUrl"
                        :href="crmCustomerUrl"
                        class="inline-flex items-center gap-1.5 rounded-xl border border-[var(--border)] px-3 py-2 text-[12px] font-semibold text-[var(--accent)] no-underline"
                        >CRM</a
                    >
                    <a
                        v-if="callHref"
                        :href="callHref"
                        class="inline-flex items-center gap-1.5 rounded-xl border border-emerald-500/30 bg-emerald-500/10 px-3 py-2 text-[12px] font-semibold text-emerald-200 no-underline"
                        >Call</a
                    >
                    <a
                        v-if="waNumber"
                        :href="`https://wa.me/${waNumber}`"
                        target="_blank"
                        rel="noopener"
                        class="inline-flex items-center gap-1.5 rounded-xl border border-emerald-500/30 bg-emerald-500/10 px-3 py-2 text-[12px] font-semibold text-emerald-200 no-underline"
                        >WhatsApp</a
                    >
                    <span class="inline-flex rounded-lg px-3 py-1.5 text-[12px] font-bold ring-1" :class="statusBadgeClasses(job.status ?? '')">{{ job.status }}</span>
                    <span
                        v-if="job.phase_tag && phaseTags[job.phase_tag]"
                        class="rounded-full border border-violet-500/30 bg-violet-500/10 px-2.5 py-0.5 text-[11px] font-semibold text-violet-200"
                        >{{ phaseTags[job.phase_tag] }}</span
                    >
                        </div>
                    </div>

                    <div v-if="sessionSuccess" class="rounded-xl border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-[13px] text-emerald-100" role="status">{{ sessionSuccess }}</div>
                    <div v-if="sessionError" class="rounded-xl border border-red-500/30 bg-red-500/10 px-4 py-3 text-[13px] text-red-100" role="alert">{{ sessionError }}</div>

                    <div v-if="isApproved" class="rounded-xl border border-emerald-500/25 bg-emerald-500/10 px-4 py-3 text-[13px] text-emerald-100">
                        Approved by admin
                        <template v-if="features?.has_approved_at && approvedAtDisplay"> on {{ approvedAtDisplay }}</template>
                    </div>
                    <div v-else-if="!inEodScope" class="rounded-xl border border-emerald-500/25 bg-emerald-500/10 px-4 py-3 text-[13px] text-emerald-100">
                        Admin permission granted (before EOD cutoff).
                    </div>
                    <div v-else class="rounded-xl border border-amber-500/30 bg-amber-500/10 px-4 py-3 text-[13px] text-amber-100">Pending admin end-of-day review</div>

                    <Link
                        v-if="unresolvedNotes > 0 && role !== 'admin'"
                        :href="`${employeeEditUrl}#notes`"
                        class="sticky top-0 z-[5] block rounded-xl border border-amber-500/35 bg-amber-500/15 px-4 py-3 text-[13px] font-semibold text-amber-100 no-underline hover:bg-amber-500/25"
                    >
                        {{ unresolvedNotes }} active note(s) — open edit to resolve
                    </Link>

                    <div v-if="isNew" class="rounded-xl border border-emerald-500/25 bg-emerald-500/10 px-4 py-3 text-[13px] text-emerald-100">
                        Job <strong>{{ job.job_number }}</strong> created. Add your first update below.
                    </div>

                    <nav class="flex flex-wrap items-center gap-1.5 text-[12px] text-[var(--muted)]" aria-label="Breadcrumb">
                        <Link :href="jobsIndexUrl" class="font-medium text-[var(--muted)] transition hover:text-[var(--accent)]">My jobs</Link>
                        <span class="opacity-40" aria-hidden="true">/</span>
                        <span class="font-mono font-semibold text-[var(--text)]">{{ job.job_number }}</span>
                    </nav>

                    <JobShowSectionNav :show-money="Number(totalAmount) > 0" :show-qc="Number(qcTotal) > 0" />
                </template>

                <template #default>
                    <div class="grid gap-6 lg:grid-cols-[1fr_340px]">
                <JobShowLeft
                    :job="job"
                    :view-store-url="viewStoreUrl"
                    :wf-pct="wfPct"
                    :pri="pri"
                    :phase-tags="phaseTags"
                    :eta-overdue="etaOverdue"
                    :total-amount="totalAmount"
                    :amount-paid="amountPaid"
                    :balance="balance"
                    :pay-pct="payPct"
                    :tax-breakdown="taxBreakdown"
                    :can-record-pay="canRecordPay"
                    :job-invoices="jobInvoices"
                    :pdf-url="pdfUrl"
                    :print-url="printUrl"
                    :share-url="shareUrl"
                    :primary-invoice="primaryInvoice"
                    :invoice-list-url="invoiceListUrl"
                    :payment-history="paymentHistory"
                    :qc-total="qcTotal"
                    :qc-pct="qcPct"
                    :checklist-rows="checklistRows"
                    :timeline-rows="timelineRows"
                    :allowed-statuses="allowedStatuses"
                    :can-edit="!!canEdit"
                    :wa-number="waNumber"
                    :csrf-token="csrfToken"
                    v-model:tl-filter="tlFilter"
                    v-model:new-status="newStatus"
                    :show-checkout="showCheckout"
                    :show-on-hold="showOnHold"
                    :tl-file-label="tlFileLabel"
                    :fc-thread-id="fcThreadId"
                    :fc-unread="fcUnread"
                    :flowchat-href="flowchatHref"
                    :flowchat-embed-api-url="flowchatEmbedApiUrl"
                    :flowchat-sse-url="flowchatSseUrl"
                    :flowchat-embed-placeholder="flowchatEmbedPlaceholder"
                    @tl-file-change="tlFileLabel = $event"
                />
                <JobShowRight
                    :job="job"
                    :view-store-url="viewStoreUrl"
                    :can-edit="!!canEdit"
                    :role="role"
                    :crm-customer-url="crmCustomerUrl"
                    :crm-customer-show-url="crmCustomerShowUrl"
                    :customer-stats="customerStats"
                    :employees-for-assign="employeesForAssign"
                    :workload-by-emp="workloadByEmp"
                    :has-intake="hasIntake"
                    :show-intake-block="showIntakeBlock"
                    :show-credential="showCredential"
                    :credential-reveal-url="credentialRevealUrl"
                    :st-lower="stLower"
                    :can-ai-final-summary="canAiFinalSummary"
                    :ai-final-description="aiFinalDescription"
                    :show-ai-generate="showAiGenerate"
                    :show-ai-regenerate="showAiRegenerate"
                    :ai-regen-used="aiRegenUsed"
                    :flowchat-href="flowchatHref"
                    :employee-edit-url="employeeEditUrl"
                    :new-job-url="newJobUrl"
                    :create-invoice-url="createInvoiceUrl"
                    :wa-number="waNumber"
                    :csrf-token="csrfToken"
                    :ai-final-summary-url="aiFinalSummaryUrl"
                    @scroll-chat="scrollToChat"
                />
                    </div>
                </template>
            </EmployeeJobShowWorkspaceLayout>

            <div
                class="fixed bottom-0 left-0 right-0 z-[199] flex flex-wrap items-stretch justify-center gap-1 border-t border-[var(--border)] bg-[var(--surface2)] px-2 py-2 pb-[calc(0.5rem+env(safe-area-inset-bottom))] lg:hidden"
            >
                <a
                    v-if="job.mobile"
                    :href="`tel:${job.mobile}`"
                    class="flex min-w-[30%] flex-1 flex-col items-center justify-center gap-1 rounded-lg border border-amber-500/25 bg-amber-500/10 px-1 py-2 text-[10px] font-bold tracking-wide text-amber-100 no-underline"
                >
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path
                            d="M22 16.92v3a2 2 0 01-2.18 2 19.79 19.79 0 01-8.63-3.07A19.5 19.5 0 013.07 9.81a19.79 19.79 0 01-3.07-8.68A2 2 0 012 0h3a2 2 0 012 1.72c.127.96.361 1.903.7 2.81a2 2 0 01-.45 2.11L6.09 7.91a16 16 0 006 6l1.27-1.27a2 2 0 012.11-.45c.907.339 1.85.573 2.81.7A2 2 0 0122 16.92z"
                        />
                    </svg>
                    <span>Call</span>
                </a>
                <a
                    v-if="waNumber"
                    :href="`https://wa.me/${waNumber}`"
                    target="_blank"
                    rel="noopener"
                    class="flex min-w-[30%] flex-1 flex-col items-center justify-center gap-1 rounded-lg border border-emerald-500/25 bg-emerald-500/10 px-1 py-2 text-[10px] font-bold tracking-wide text-emerald-100 no-underline"
                >
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path
                            d="M21 11.5a8.38 8.38 0 01-.9 3.8 8.5 8.5 0 01-7.6 4.7 8.38 8.38 0 01-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 01-.9-3.8 8.5 8.5 0 014.7-7.6 8.38 8.38 0 013.8-.9h.5a8.48 8.48 0 018 8v.5z"
                        />
                    </svg>
                    <span>WhatsApp</span>
                </a>
                <button
                    type="button"
                    class="flex min-w-[30%] flex-1 flex-col items-center justify-center gap-1 rounded-lg border border-sky-500/30 bg-sky-500/10 px-1 py-2 text-[10px] font-bold tracking-wide text-sky-100"
                    @click="scrollToChat"
                >
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M21 15a2 2 0 01-2 2H7l-4 4V5a2 2 0 012-2h14a2 2 0 012 2z" />
                    </svg>
                    <span>Chat</span>
                </button>
                <Link
                    v-if="role === 'employee'"
                    :href="newJobUrl"
                    class="flex min-w-[30%] flex-1 flex-col items-center justify-center gap-1 rounded-lg border border-[var(--border)] bg-[var(--surface)] px-1 py-2 text-[10px] font-bold tracking-wide text-[var(--text)] no-underline"
                >
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <line x1="12" y1="5" x2="12" y2="19" />
                        <line x1="5" y1="12" x2="19" y2="12" />
                    </svg>
                    <span>New job</span>
                </Link>
                <button
                    v-if="canEdit"
                    type="submit"
                    form="timelineForm"
                    class="flex min-w-[30%] flex-1 flex-col items-center justify-center gap-1 rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-1 py-2 text-[10px] font-bold tracking-wide text-emerald-100"
                >
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <line x1="22" y1="2" x2="11" y2="13" />
                        <polygon points="22 2 15 22 11 13 2 9 22 2" />
                    </svg>
                    <span>Update</span>
                </button>
            </div>
        </div>
    </AppShell>
</template>
