<script setup>
import { Link, router } from '@inertiajs/vue3';
import { computed, onMounted, ref } from 'vue';
import JobExportMenu from '../../../../Components/jobs/JobExportMenu.vue';
import { divisionBadgeClasses, statusBadgeClasses } from '../../../../lib/employeeJobBadges';
import FlowchatEmbed from './FlowchatEmbed.vue';

const props = defineProps({
    job: { type: Object, required: true },
    viewStoreUrl: { type: String, required: true },
    wfPct: { type: Number, default: 0 },
    pri: { type: String, default: 'normal' },
    phaseTags: { type: Object, default: () => ({}) },
    etaOverdue: { type: Boolean, default: false },
    totalAmount: { type: Number, default: 0 },
    amountPaid: { type: Number, default: 0 },
    balance: { type: Number, default: 0 },
    payPct: { type: Number, default: 0 },
    taxBreakdown: { type: Object, default: null },
    canRecordPay: { type: Boolean, default: false },
    jobInvoices: { type: Array, default: () => [] },
    pdfUrl: { type: String, default: '' },
    printUrl: { type: String, default: '' },
    shareUrl: { type: String, default: '' },
    primaryInvoice: { type: Object, default: null },
    invoiceListUrl: { type: String, required: true },
    paymentHistory: { type: Array, default: () => [] },
    qcTotal: { type: Number, default: 0 },
    qcPct: { type: Number, default: 0 },
    checklistRows: { type: Array, default: () => [] },
    timelineRows: { type: Array, default: () => [] },
    allowedStatuses: { type: Array, default: () => [] },
    canEdit: { type: Boolean, default: false },
    waNumber: { type: String, default: '' },
    csrfToken: { type: String, default: '' },
    tlFilter: { type: String, required: true },
    newStatus: { type: String, required: true },
    showCheckout: { type: Boolean, required: true },
    showOnHold: { type: Boolean, required: true },
    tlFileLabel: { type: String, required: true },
    fcThreadId: { type: Number, default: 0 },
    fcUnread: { type: Number, default: 0 },
    flowchatHref: { type: String, default: '' },
    flowchatEmbedApiUrl: { type: String, default: '' },
    flowchatSseUrl: { type: String, default: '' },
    flowchatEmbedPlaceholder: { type: String, default: '' },
});

const emit = defineEmits(['update:tlFilter', 'update:newStatus', 'tl-file-change']);

const tlFileInput = ref(null);
const qcDetailsRef = ref(null);
const tlDetailsRef = ref(null);

const wfPctNum = computed(() => Math.min(100, Math.max(0, Number(props.wfPct) || 0)));
const payPctNum = computed(() => Math.min(100, Math.max(0, Number(props.payPct) || 0)));

const priLabel = computed(() => {
    const p = String(props.pri || 'normal');
    return p.charAt(0).toUpperCase() + p.slice(1);
});

const payModes = ['cash', 'gpay', 'gpay_sir', 'neft', 'credit', 'n_a'];

function assetUrl(path) {
    if (!path) {
        return '#';
    }
    const s = String(path);
    if (/^https?:\/\//i.test(s) || s.startsWith('//')) {
        return s;
    }
    return `/${s.replace(/^\/+/, '')}`;
}

function postForm(form) {
    if (!form) {
        return;
    }
    router.post(props.viewStoreUrl, new FormData(form), {
        preserveScroll: true,
        forceFormData: true,
    });
}

function onTlFileChange() {
    const f = tlFileInput.value?.files?.[0];
    let label = '';
    if (f) {
        label = `📎 ${f.name} (${(f.size / 1024 / 1024).toFixed(2)} MB)`;
    }
    emit('tl-file-change', label);
}

function fmtTimeline(iso) {
    if (!iso) {
        return '';
    }
    try {
        return new Date(iso).toLocaleString('en-GB', {
            day: 'numeric',
            month: 'short',
            year: 'numeric',
            hour: 'numeric',
            minute: '2-digit',
            hour12: true,
        });
    } catch {
        return '';
    }
}

function fmtEta(iso) {
    if (!iso) {
        return '';
    }
    try {
        return new Date(iso).toLocaleString('en-GB', {
            day: 'numeric',
            month: 'short',
            year: 'numeric',
            hour: 'numeric',
            minute: '2-digit',
            hour12: true,
        });
    } catch {
        return '';
    }
}

function showTlRow(tl) {
    const t = String(tl.flowos_tl_filter ?? '');
    return props.tlFilter === 'all' || props.tlFilter === t;
}

const tlFilteredCount = computed(() => props.timelineRows.filter((tl) => showTlRow(tl)).length);

function storageKeyQc() {
    return `flowos-job-${props.job.id}-qc-open`;
}

function storageKeyTl() {
    return `flowos-job-${props.job.id}-tl-list-open`;
}

function persistQc(e) {
    try {
        localStorage.setItem(storageKeyQc(), e.target.open ? '1' : '0');
    } catch {
        //
    }
}

function persistTl(e) {
    try {
        localStorage.setItem(storageKeyTl(), e.target.open ? '1' : '0');
    } catch {
        //
    }
}

function applyStoredSectionFolds() {
    try {
        if (localStorage.getItem(storageKeyQc()) === '0' && qcDetailsRef.value) {
            qcDetailsRef.value.open = false;
        }
    } catch {
        //
    }
    try {
        if (localStorage.getItem(storageKeyTl()) === '0' && tlDetailsRef.value) {
            tlDetailsRef.value.open = false;
        }
    } catch {
        //
    }
}

onMounted(() => {
    if (typeof requestIdleCallback === 'function') {
        requestIdleCallback(applyStoredSectionFolds, { timeout: 400 });
    } else {
        setTimeout(applyStoredSectionFolds, 0);
    }
});
</script>

<template>
    <div class="space-y-6">
        <div id="job-sec-overview" class="scroll-mt-24 rounded-2xl border border-[var(--border)] bg-[var(--surface)] p-5">
            <div class="flex flex-wrap items-center gap-2">
                <span
                    class="inline-flex rounded-md px-2.5 py-0.5 text-[11px] font-bold ring-1"
                    :class="divisionBadgeClasses(job.short_code)"
                    >{{ job.short_code ?? '—' }}</span
                >
                <span
                    class="inline-flex rounded-md px-2.5 py-0.5 text-[11px] font-bold ring-1"
                    :class="statusBadgeClasses(job.status)"
                    >{{ job.status }}</span
                >
                <span class="text-[12px] text-[var(--muted)]">Priority: {{ priLabel }}</span>
            </div>
            <div
                class="mt-4 h-2 overflow-hidden rounded-full bg-[var(--surface2)]"
                role="progressbar"
                :aria-valuenow="wfPctNum"
                aria-valuemin="0"
                aria-valuemax="100"
                :aria-label="`Workflow progress ${wfPctNum} percent`"
            >
                <svg class="h-full w-full rounded-full" viewBox="0 0 100 8" preserveAspectRatio="none" aria-hidden="true">
                    <defs>
                        <linearGradient id="wfBarGrad" x1="0" y1="0" x2="1" y2="0">
                            <stop offset="0%" stop-color="#0ea5e9" />
                            <stop offset="50%" stop-color="#fbbf24" />
                            <stop offset="100%" stop-color="#10b981" />
                        </linearGradient>
                    </defs>
                    <rect x="0" y="0" :width="wfPctNum" height="8" rx="4" fill="url(#wfBarGrad)" />
                </svg>
            </div>
            <p class="mt-2 text-[11px] text-[var(--muted)]">Workflow · {{ wfPctNum }}%</p>

            <div
                v-if="job.eta_datetime"
                class="mt-4 rounded-xl border px-3 py-2 text-[12px] font-semibold"
                :class="
                    etaOverdue
                        ? 'border-red-500/35 bg-red-500/10 text-red-100'
                        : 'border-sky-500/30 bg-sky-500/10 text-sky-100'
                "
            >
                <template v-if="etaOverdue">Overdue — ETA was </template>
                <template v-else>ETA: </template>
                {{ fmtEta(job.eta_datetime) }}
            </div>

            <div v-if="Number(totalAmount) > 0" id="job-sec-money" class="scroll-mt-24 mt-5 border-t border-[var(--border)] pt-4">
                <div class="flex justify-between text-[12px] font-bold">
                    <span class="text-emerald-200">₹{{ Number(amountPaid).toLocaleString('en-IN', { maximumFractionDigits: 0 }) }} paid</span>
                    <span v-if="Number(balance) > 0" class="text-red-300"
                        >₹{{ Number(balance).toLocaleString('en-IN', { maximumFractionDigits: 0 }) }} due</span
                    >
                    <span v-else class="text-emerald-200">Fully paid</span>
                </div>
                <div
                    class="mt-2 h-2 overflow-hidden rounded-full bg-[var(--surface2)]"
                    role="progressbar"
                    :aria-valuenow="payPctNum"
                    aria-valuemin="0"
                    aria-valuemax="100"
                    :aria-label="`Payment progress ${payPctNum} percent`"
                >
                    <svg class="h-full w-full" viewBox="0 0 100 8" preserveAspectRatio="none" aria-hidden="true">
                        <defs>
                            <linearGradient id="payBarGrad" x1="0" y1="0" x2="1" y2="0">
                                <stop offset="0%" stop-color="#10b981" />
                                <stop offset="100%" stop-color="#fcd34d" />
                            </linearGradient>
                        </defs>
                        <rect x="0" y="0" :width="payPctNum" height="8" rx="4" fill="url(#payBarGrad)" />
                    </svg>
                </div>
                <p class="mt-1 text-[11px] text-[var(--muted)]">{{ payPctNum }}% · Total ₹{{ Number(totalAmount).toLocaleString('en-IN', { maximumFractionDigits: 0 }) }}</p>
                <p v-if="taxBreakdown" class="mt-2 text-[11px] text-[var(--muted)]">
                    Tax: {{ taxBreakdown.label ?? '' }} · Base ₹{{ Number(taxBreakdown.base).toLocaleString('en-IN', { minimumFractionDigits: 2 }) }} · GST ₹{{
                        Number(taxBreakdown.gst).toLocaleString('en-IN', { minimumFractionDigits: 2 })
                    }}
                </p>
                <div class="mt-3 flex flex-wrap gap-2">
                    <details v-if="canRecordPay && jobInvoices.length" class="min-w-[200px] flex-1">
                        <summary
                            class="cursor-pointer list-none rounded-lg border border-emerald-500/40 bg-emerald-500/15 px-3 py-2 text-center text-[12px] font-bold text-emerald-100"
                            >Record payment</summary
                        >
                        <form class="mt-2 space-y-2 rounded-xl border border-[var(--border)] bg-[var(--surface2)] p-3" @submit.prevent="postForm($event.target)">
                            <input type="hidden" name="_token" :value="csrfToken" />
                            <input type="hidden" name="action" value="record_payment_job" />
                            <label class="block text-[10px] uppercase text-[var(--muted)]">Invoice</label>
                            <select
                                name="pay_invoice_id"
                                class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface)] px-2 py-1.5 text-[12px] text-[var(--text)]"
                                required
                            >
                                <option v-for="ji in jobInvoices" :key="ji.id" :value="Number(ji.id)">
                                    {{ ji.invoice_number ?? '#' }} · Bal ₹{{ Number(ji.balance ?? 0).toLocaleString('en-IN', { maximumFractionDigits: 0 }) }}
                                </option>
                            </select>
                            <div class="grid grid-cols-2 gap-2">
                                <div>
                                    <label class="text-[10px] text-[var(--muted)]">Amount</label>
                                    <input
                                        type="number"
                                        name="pay_amount"
                                        step="0.01"
                                        min="0.01"
                                        required
                                        class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface)] px-2 py-1.5 text-[12px]"
                                    />
                                </div>
                                <div>
                                    <label class="text-[10px] text-[var(--muted)]">Mode</label>
                                    <select name="pay_mode" class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface)] px-2 py-1.5 text-[12px]">
                                        <option v-for="m in payModes" :key="m" :value="m">{{ m }}</option>
                                    </select>
                                </div>
                            </div>
                            <div class="grid grid-cols-2 gap-2">
                                <div>
                                    <label class="text-[10px] text-[var(--muted)]">Type</label>
                                    <select name="pay_type" class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface)] px-2 py-1.5 text-[12px]">
                                        <option value="partial">Partial</option>
                                        <option value="full">Full</option>
                                        <option value="advance">Advance</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="text-[10px] text-[var(--muted)]">Notes</label>
                                    <input type="text" name="pay_notes" class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface)] px-2 py-1.5 text-[12px]" />
                                </div>
                            </div>
                            <button type="submit" class="w-full rounded-lg bg-emerald-600 py-2 text-[12px] font-bold text-white">Save payment</button>
                        </form>
                    </details>
                    <JobExportMenu
                        :pdf-url="pdfUrl"
                        :print-url="printUrl"
                        :share-url="shareUrl"
                        :wa-number="waNumber"
                        :primary-invoice="primaryInvoice"
                        :invoice-list-url="invoiceListUrl"
                    />
                </div>
                <details v-if="paymentHistory.length" class="mt-3">
                    <summary class="cursor-pointer text-[11px] font-semibold text-[var(--muted)]">Payment history ({{ paymentHistory.length }})</summary>
                    <ul class="mt-2 list-disc space-y-1 pl-5 text-[11px] text-[var(--muted)]">
                        <li v-for="(ph, idx) in paymentHistory.slice(0, 15)" :key="idx">
                            {{ fmtTimeline(ph.created_at) }} — ₹{{ Number(ph.amount ?? 0).toLocaleString('en-IN', { minimumFractionDigits: 2 }) }} · {{ ph.payment_mode ?? '' }}
                        </li>
                    </ul>
                </details>
            </div>
        </div>

        <div v-if="Number(qcTotal) > 0" id="job-sec-qc" class="scroll-mt-24 rounded-2xl border border-[var(--border)] bg-[var(--surface)] p-5">
            <details ref="qcDetailsRef" class="group" @toggle="persistQc">
                <summary
                    class="flex cursor-pointer list-none items-center justify-between gap-2 [&::-webkit-details-marker]:hidden"
                >
                    <h2 class="text-[13px] font-bold text-[var(--text)]">Quality control</h2>
                    <span class="text-[11px] font-bold text-emerald-300">{{ Number(qcPct) || 0 }}%</span>
                </summary>
                <ul class="mt-3 divide-y divide-[var(--border)]">
                    <li v-for="qrow in checklistRows" :key="qrow.id" class="flex items-start gap-2 py-2">
                        <form v-if="canEdit" class="flex w-full items-center gap-2" @submit.prevent="postForm($event.target)">
                            <input type="hidden" name="_token" :value="csrfToken" />
                            <input type="hidden" name="action" value="checklist_toggle" />
                            <input type="hidden" name="checklist_id" :value="Number(qrow.id)" />
                            <input
                                type="checkbox"
                                name="checklist_done"
                                value="1"
                                class="mt-0.5 h-4 w-4 accent-emerald-500"
                                :checked="!!qrow.is_done"
                                @change="postForm($event.target.form)"
                            />
                            <span class="text-[13px] text-[var(--text)]">{{ qrow.task_label ?? qrow.title ?? qrow.label ?? 'Item' }}</span>
                        </form>
                        <template v-else>
                            <span>{{ qrow.is_done ? '☑' : '☐' }}</span>
                            <span class="text-[13px]">{{ qrow.task_label ?? qrow.title ?? qrow.label ?? 'Item' }}</span>
                        </template>
                    </li>
                </ul>
            </details>
        </div>
        <div v-else-if="canEdit" class="rounded-2xl border border-[var(--border)] bg-[var(--surface)] p-5">
            <p class="text-[13px] text-[var(--muted)]">No QC checklist yet.</p>
            <form class="mt-3" @submit.prevent="postForm($event.target)">
                <input type="hidden" name="_token" :value="csrfToken" />
                <input type="hidden" name="action" value="init_qc_checklist" />
                <button type="submit" class="rounded-lg bg-emerald-600 px-4 py-2 text-[12px] font-bold text-white">Add QC checklist</button>
            </form>
        </div>

        <div id="job-sec-timeline" class="scroll-mt-24 overflow-hidden rounded-2xl border border-[var(--border)] bg-[var(--surface)]">
            <div class="border-b border-[var(--border)] px-5 py-4">
                <h2 class="text-[13px] font-bold text-[var(--text)]">Job timeline</h2>
                <p class="text-[11px] text-[var(--muted)]">Latest first · {{ tlFilteredCount }} of {{ timelineRows.length }} shown</p>
            </div>
            <div class="flex flex-wrap gap-2 border-b border-[var(--border)] px-5 py-3">
                <button
                    type="button"
                    class="rounded-full border border-[var(--border)] px-3 py-1 text-[11px] font-semibold transition"
                    :class="tlFilter === 'all' ? 'ring-2 ring-amber-500/50 bg-amber-500/10 text-[var(--text)]' : 'text-[var(--muted)]'"
                    @click="emit('update:tlFilter', 'all')"
                >
                    All
                </button>
                <button
                    type="button"
                    class="rounded-full border border-[var(--border)] px-3 py-1 text-[11px] font-semibold transition"
                    :class="tlFilter === 'status_change' ? 'ring-2 ring-amber-500/50 bg-amber-500/10 text-[var(--text)]' : 'text-[var(--muted)]'"
                    @click="emit('update:tlFilter', 'status_change')"
                >
                    Status
                </button>
                <button
                    type="button"
                    class="rounded-full border border-[var(--border)] px-3 py-1 text-[11px] font-semibold transition"
                    :class="tlFilter === 'file' ? 'ring-2 ring-amber-500/50 bg-amber-500/10 text-[var(--text)]' : 'text-[var(--muted)]'"
                    @click="emit('update:tlFilter', 'file')"
                >
                    Files
                </button>
                <button
                    type="button"
                    class="rounded-full border border-[var(--border)] px-3 py-1 text-[11px] font-semibold transition"
                    :class="tlFilter === 'note' ? 'ring-2 ring-amber-500/50 bg-amber-500/10 text-[var(--text)]' : 'text-[var(--muted)]'"
                    @click="emit('update:tlFilter', 'note')"
                >
                    Notes
                </button>
            </div>
            <details ref="tlDetailsRef" class="group border-b border-[var(--border)]" @toggle="persistTl">
                <summary
                    class="cursor-pointer list-none px-5 py-2 text-[11px] font-semibold text-[var(--muted)] transition hover:text-[var(--text)] [&::-webkit-details-marker]:hidden"
                >
                    Timeline entries <span class="tabular-nums text-[var(--text)]">({{ tlFilteredCount }}/{{ timelineRows.length }})</span>
                    <span class="ml-1 text-[10px] opacity-70">— tap to show or hide</span>
                </summary>
                <div id="timelineList" class="flowos-timeline-list flowos-timeline-list--loose p-5">
                <template v-if="timelineRows.length">
                    <div
                        v-for="(tl, idx) in timelineRows"
                        :key="idx"
                        v-show="showTlRow(tl)"
                        class="flowos-timeline-entry flowos-timeline-entry--stacked"
                    >
                        <div class="flowos-timeline-entry__meta flex flex-wrap items-center gap-2 text-[11px]">
                            <span class="font-semibold text-[var(--text)]">{{ tl.emp_name ?? 'System' }}</span>
                            <span>{{ fmtTimeline(tl.created_at) }}</span>
                            <span v-if="tl.status_confirmed" class="rounded bg-[var(--surface2)] px-2 py-0.5 text-[10px] font-bold uppercase">{{ tl.status_confirmed }}</span>
                        </div>
                        <p v-if="tl.update_text" class="flowos-timeline-entry__text mt-2 whitespace-pre-wrap text-[13px]">{{ tl.update_text }}</p>
                        <template v-if="tl.file_path">
                            <a
                                v-if="tl.file_type === 'image'"
                                :href="assetUrl(tl.file_path)"
                                target="_blank"
                                class="mt-2 block overflow-hidden rounded-lg border border-[var(--border)]"
                            >
                                <img :src="assetUrl(tl.file_path)" alt="" class="max-h-48 w-full object-cover" />
                            </a>
                            <a
                                v-else
                                :href="assetUrl(tl.file_path)"
                                target="_blank"
                                class="mt-2 inline-flex items-center gap-2 rounded-lg border border-[var(--border)] px-3 py-2 text-[12px] text-[var(--accent)] no-underline"
                            >
                                {{ tl.file_name ?? 'Document' }} ↗
                            </a>
                        </template>
                    </div>
                </template>
                <div v-else class="text-center text-[13px] text-[var(--muted)]">
                    <p>No updates yet.</p>
                    <form v-if="canEdit" class="mx-auto mt-4 max-w-md text-left" @submit.prevent="postForm($event.target)">
                        <input type="hidden" name="_token" :value="csrfToken" />
                        <input type="hidden" name="action" value="quick_note" />
                        <textarea
                            name="quick_note_text"
                            rows="2"
                            class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2 text-[13px] text-[var(--text)]"
                            placeholder="Quick note…"
                        />
                        <button type="submit" class="mt-2 rounded-lg bg-amber-500/90 px-4 py-2 text-[12px] font-bold text-zinc-900">Add note</button>
                    </form>
                </div>
                </div>
            </details>

            <div v-if="canEdit" class="border-t border-[var(--border)] p-5">
                <form id="timelineForm" enctype="multipart/form-data" class="space-y-3" @submit.prevent="postForm($event.target)">
                    <input type="hidden" name="_token" :value="csrfToken" />
                    <input type="hidden" name="action" value="add_timeline" />
                    <textarea
                        name="update_text"
                        rows="3"
                        class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2 text-[13px] text-[var(--text)]"
                        placeholder="Add an update…"
                    />
                    <label class="flex cursor-pointer items-center gap-2 rounded-lg border border-dashed border-[var(--border)] px-3 py-2 text-[12px] text-[var(--muted)]">
                        <input
                            ref="tlFileInput"
                            type="file"
                            name="tl_file"
                            class="text-[11px]"
                            accept=".jpg,.jpeg,.png,.gif,.pdf,.doc,.docx,.xls,.xlsx"
                            @change="onTlFileChange"
                        />
                        Attach file (max 10MB)
                    </label>
                    <p v-show="tlFileLabel" class="rounded-md bg-emerald-500/10 px-2 py-1 text-[11px] text-emerald-300">{{ tlFileLabel }}</p>
                    <div class="flex flex-wrap gap-2">
                        <select
                            :value="newStatus"
                            name="new_status"
                            class="min-w-[180px] flex-1 rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2 text-[13px] text-[var(--text)]"
                            @change="emit('update:newStatus', $event.target.value)"
                        >
                            <option value="">— Keep status —</option>
                            <option v-for="st in allowedStatuses" :key="st" :value="st">{{ st }}</option>
                        </select>
                        <button type="submit" class="rounded-lg bg-gradient-to-r from-amber-500 to-amber-600 px-5 py-2 text-[12px] font-bold text-zinc-900">Add update</button>
                    </div>
                    <div v-show="showCheckout" class="rounded-lg border border-amber-500/35 bg-amber-500/10 px-3 py-2">
                        <label class="flex items-center gap-2 text-[13px] font-semibold text-amber-100">
                            <input type="checkbox" name="checkout_confirmed" value="1" />
                            I have handed back the Bag and Adapter
                        </label>
                    </div>
                    <div v-show="showOnHold">
                        <label class="text-[11px] text-[var(--muted)]">On hold reason</label>
                        <select name="on_hold_reason" class="mt-1 w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2 text-[13px]">
                            <option value="">—</option>
                            <option v-for="r in ['Customer Approval', 'Stock/Parts', 'Internal Delay', 'Other']" :key="r" :value="r">{{ r }}</option>
                        </select>
                    </div>
                    <select name="phase_tag" class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2 text-[13px] text-[var(--text)]">
                        <option v-for="(lbl, val) in phaseTags" :key="val" :value="val" :selected="(job.phase_tag ?? '') === val">{{ lbl }}</option>
                    </select>
                </form>
            </div>
        </div>

        <FlowchatEmbed
            :fc-thread-id="fcThreadId"
            :fc-unread="fcUnread"
            :flowchat-href="flowchatHref"
            :flowchat-embed-api-url="flowchatEmbedApiUrl"
            :flowchat-sse-url="flowchatSseUrl"
            :flowchat-embed-placeholder="flowchatEmbedPlaceholder"
        />
    </div>
</template>
