<script setup>
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import AppShell from '../../../Layouts/AppShell.vue';
import FlowchatEmbed from './Partials/FlowchatEmbed.vue';

const page = usePage();

const props = defineProps({
    job: { type: Object, required: true },
    jobId: { type: Number, required: true },
    role: { type: String, default: '' },
    canEdit: { type: Boolean, default: false },
    canCpInvoice: { type: Boolean, default: false },
    cpInvoiceCreateUrl: { type: String, default: '' },
    employeeEditUrl: { type: String, default: '' },
    crmCustomerUrl: { type: String, default: '' },
    waHref: { type: String, default: '' },
    waNumber: { type: String, default: '' },
    isNew: { type: [Boolean, Number], default: false },
    workflow: { type: Array, default: () => [] },
    phaseTags: { type: Object, default: () => ({}) },
    proofRows: { type: Array, default: () => [] },
    timelineRows: { type: Array, default: () => [] },
    allowedStatuses: { type: Array, default: () => [] },
    printQuot: { type: Object, default: null },
    totalAmount: { type: [Number, String], default: 0 },
    amountPaid: { type: [Number, String], default: 0 },
    balance: { type: [Number, String], default: 0 },
    payPct: { type: [Number, String], default: 0 },
    jobInvoices: { type: Array, default: () => [] },
    pdfUrl: { type: String, default: '' },
    shareUrl: { type: String, default: '' },
    primaryInvoice: { type: Object, default: null },
    paymentHistory: { type: Array, default: () => [] },
    customerStats: { type: Object, default: () => ({}) },
    flowchatHref: { type: String, default: '' },
    newJobUrl: { type: String, default: '' },
    cpStoreUrl: { type: String, required: true },
    fcThreadId: { type: Number, default: 0 },
    fcUnread: { type: Number, default: 0 },
    flowchatEmbedApiUrl: { type: String, default: '' },
    flowchatSseUrl: { type: String, default: '' },
    flowchatEmbedPlaceholder: { type: String, default: '' },
    jobsIndexUrl: { type: String, required: true },
});

const productLabels = { visiting: 'Visiting Card', flyer: 'Flyer', invitation: 'Invitation' };
const boardLabels = { normal: 'Normal', special: 'Special (Premium)' };
const printLabels = { single: 'Single Side', double: 'Double Side' };
const sizeLabels = { A4: 'A4', A5: 'A5' };
const stepIcons = {
    Pending: '⏳',
    'In Progress': '⚙️',
    Ready: '📦',
    Completed: '✅',
    Delivered: '🚚',
};

const tlFilter = ref('all');
const newStatus = ref('');
const showCheckout = ref(false);
const showOnHold = ref(false);
const proofName = ref('');

watch(newStatus, (v) => {
    showCheckout.value = v === 'Completed';
    showOnHold.value = v === 'On Hold';
});

const stLower = computed(() => String(props.job?.status ?? '').toLowerCase());

const statusBadgeClassesCp = computed(() => {
    const s = stLower.value;
    if (s.includes('pending')) {
        return 'bg-amber-500/15 text-amber-200 ring-amber-500/30';
    }
    if (s.includes('progress')) {
        return 'bg-violet-500/15 text-violet-200 ring-violet-500/30';
    }
    if (s.includes('ready')) {
        return 'bg-amber-400/15 text-amber-100 ring-amber-400/35';
    }
    if (s.includes('completed')) {
        return 'bg-emerald-500/15 text-emerald-200 ring-emerald-500/30';
    }
    if (s.includes('delivered')) {
        return 'bg-teal-500/15 text-teal-200 ring-teal-500/30';
    }
    if (s.includes('hold')) {
        return 'bg-red-500/15 text-red-200 ring-red-500/30';
    }
    if (s.includes('cancel')) {
        return 'bg-zinc-500/15 text-zinc-300 ring-zinc-500/30';
    }
    return 'bg-[var(--surface2)] text-[var(--muted)] ring-[var(--border)]';
});

const curIdx = computed(() => props.workflow.indexOf(String(props.job?.status ?? '')));

const shellTitle = computed(() => String(props.job?.job_number ?? 'CP Job'));
const headTitle = computed(() => `${shellTitle.value} — CP — SST Ventures OS`);

const csrfToken = computed(() => String(page.props.csrf_token || ''));
const sessionSuccess = computed(() => page.props.flash?.success || '');
const sessionError = computed(() => page.props.flash?.error || '');

function assetUrl(path) {
    if (!path) {
        return '#';
    }
    const s = String(path).replace(/^\/+/, '');
    if (/^https?:\/\//i.test(String(path)) || String(path).startsWith('//')) {
        return String(path);
    }
    return `/${s}`;
}

function postCp(form) {
    if (!form) {
        return;
    }
    router.post(props.cpStoreUrl, new FormData(form), {
        preserveScroll: true,
        forceFormData: true,
    });
}

function proofWaUrl(pfUrl, isFinal) {
    if (String(props.waNumber).length < 10) {
        return '';
    }
    const text = `Here is your ${isFinal ? 'Final Proof' : 'Design Draft'} for job ${props.job.job_number ?? ''}: ${pfUrl}`;
    return `https://wa.me/${props.waNumber}?text=${encodeURIComponent(text)}`;
}

function isFinalProof(pf) {
    return String(pf.update_text ?? '').includes('Final Proof');
}

function timelineRowType(tl) {
    const hasStatus = !!tl.status_confirmed;
    const et = String(tl.entry_type ?? 'note');
    return hasStatus ? 'status_change' : et;
}

function showTlRow(tl) {
    const t = timelineRowType(tl);
    return tlFilter.value === 'all' || tlFilter.value === t;
}

function fmtDt(iso) {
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

function fmtShort(iso) {
    if (!iso) {
        return '';
    }
    try {
        return new Date(iso).toLocaleString('en-GB', { day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit', hour12: true });
    } catch {
        return '';
    }
}

function fmtDay(iso) {
    if (!iso) {
        return '';
    }
    try {
        return new Date(iso).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' });
    } catch {
        return '';
    }
}

function stepClass(si) {
    const idx = curIdx.value;
    if (idx === -1) {
        return 'border-[var(--border)] bg-[var(--surface2)] text-[var(--muted)]';
    }
    if (si < idx) {
        return 'border-violet-400 bg-violet-500/20 text-violet-200';
    }
    if (si === idx) {
        return 'border-violet-400 bg-violet-500 text-white shadow-[0_0_0_4px_rgba(139,92,246,0.25)]';
    }
    return 'border-[var(--border)] bg-[var(--surface2)] text-[var(--muted)]';
}

function fileExt(path) {
    const p = String(path ?? '');
    const i = p.lastIndexOf('.');
    return i >= 0 ? p.slice(i + 1).toUpperCase() : '';
}
</script>

<template>
    <Head :title="headTitle" />
    <AppShell :title="shellTitle">
        <div class="mx-auto max-w-6xl space-y-6 pb-24">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div class="flex flex-wrap items-center gap-3">
                    <Link
                        :href="jobsIndexUrl"
                        class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-[var(--border)] text-[var(--muted)] hover:border-violet-500/40 hover:text-violet-300"
                        title="Back"
                    >
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="15 18 9 12 15 6" /></svg>
                    </Link>
                    <div>
                        <h1 class="text-lg font-bold text-[var(--text)]">{{ job.job_number }}</h1>
                        <p class="mt-0.5 text-[13px] text-[var(--muted)]">{{ job.customer_name ?? '—' }}</p>
                    </div>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <a
                        v-if="canCpInvoice"
                        :href="cpInvoiceCreateUrl"
                        class="inline-flex items-center gap-1.5 rounded-xl border border-violet-500/35 bg-violet-500/10 px-3 py-2 text-[12px] font-semibold text-violet-200 no-underline hover:bg-violet-500/20"
                        >🧾 Create invoice</a
                    >
                    <Link
                        v-if="role === 'employee' && canEdit"
                        :href="employeeEditUrl"
                        class="inline-flex items-center gap-1.5 rounded-xl border border-[var(--border)] px-3 py-2 text-[12px] font-semibold text-[var(--text)] no-underline hover:border-violet-500/35"
                    >
                        Edit
                    </Link>
                    <a
                        v-else-if="['admin', 'accountant'].includes(role) && crmCustomerUrl"
                        :href="crmCustomerUrl"
                        class="inline-flex items-center gap-1.5 rounded-xl border border-[var(--border)] px-3 py-2 text-[12px] font-semibold text-[var(--accent)] no-underline"
                    >
                        CRM
                    </a>
                    <a
                        v-if="waHref"
                        :href="waHref"
                        target="_blank"
                        rel="noopener"
                        class="inline-flex items-center gap-1.5 rounded-xl border border-emerald-500/30 bg-emerald-500/10 px-3 py-2 text-[12px] font-semibold text-emerald-200 no-underline"
                    >
                        WhatsApp
                    </a>
                </div>
            </div>

            <div v-if="sessionSuccess" class="rounded-xl border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-[13px] text-emerald-100" role="status">{{ sessionSuccess }}</div>
            <div v-if="sessionError" class="rounded-xl border border-red-500/30 bg-red-500/10 px-4 py-3 text-[13px] text-red-100" role="alert">{{ sessionError }}</div>

            <nav class="flex flex-wrap items-center gap-1.5 text-[12px] text-[var(--muted)]" aria-label="Breadcrumb">
                <Link :href="jobsIndexUrl" class="font-medium text-[var(--muted)] transition hover:text-violet-300">My jobs</Link>
                <span class="opacity-40" aria-hidden="true">/</span>
                <span class="font-mono font-semibold text-[var(--text)]">{{ job.job_number }}</span>
                <span class="opacity-40" aria-hidden="true">/</span>
                <span class="text-[11px] font-semibold text-violet-300">CP</span>
            </nav>

            <div v-if="isNew" class="rounded-xl border border-violet-500/30 bg-violet-500/10 px-4 py-3 text-[13px] text-violet-100">🎉 Print job created successfully!</div>

            <div class="relative overflow-hidden rounded-2xl border border-violet-500/25 bg-[var(--surface)] shadow-sm">
                <div class="h-1 bg-gradient-to-r from-violet-700 via-violet-400 to-violet-200" />
                <div class="p-5">
                    <p class="text-[10px] font-bold uppercase tracking-wider text-violet-300">Print production</p>
                    <div class="mt-4 flex min-w-0 gap-0 overflow-x-auto pb-1">
                        <template v-for="(step, si) in workflow" :key="si">
                            <div class="flex min-w-[72px] flex-1 flex-col items-center gap-1">
                                <div class="flex h-7 w-7 items-center justify-center rounded-full border-2 text-[11px]" :class="stepClass(si)">
                                    {{ stepIcons[step] ?? '•' }}
                                </div>
                                <span class="text-center text-[9px] font-semibold text-[var(--muted)]">{{ step }}</span>
                            </div>
                            <div v-if="si < workflow.length - 1" class="mx-0.5 mt-3 h-0.5 w-4 shrink-0 bg-[var(--border)]" />
                        </template>
                    </div>
                    <p v-if="job.phase_tag && phaseTags[job.phase_tag]" class="mt-3 text-center text-[12px] font-semibold text-violet-300">{{ phaseTags[job.phase_tag] }}</p>
                </div>
            </div>

            <div class="grid gap-6 lg:grid-cols-[1fr_340px]">
                <div class="space-y-6">
                    <section class="overflow-hidden rounded-2xl border border-violet-500/25 bg-[var(--surface)] shadow-sm">
                        <div class="flex items-center justify-between border-b border-[var(--border)] px-5 py-4">
                            <div>
                                <h2 class="text-[14px] font-bold text-[var(--text)]">Design &amp; proofs</h2>
                                <p class="text-[11px] text-[var(--muted)]">Drafts &amp; final files</p>
                            </div>
                            <span class="rounded-full bg-violet-500/15 px-2.5 py-0.5 text-[10px] font-bold text-violet-200">{{ proofRows.length }}</span>
                        </div>
                        <div class="p-5">
                            <div v-if="proofRows.length" class="mb-4 grid grid-cols-[repeat(auto-fill,minmax(140px,1fr))] gap-3">
                                <div
                                    v-for="(pf, pidx) in proofRows"
                                    :key="pidx"
                                    class="overflow-hidden rounded-xl border bg-[var(--surface2)]"
                                    :class="isFinalProof(pf) ? 'border-violet-500/50' : 'border-[var(--border)]'"
                                >
                                    <template v-if="(pf.file_type ?? '') === 'image'">
                                        <a :href="assetUrl(pf.file_path)" target="_blank" rel="noopener"
                                            ><img :src="assetUrl(pf.file_path)" alt="" class="h-[110px] w-full object-cover" loading="lazy"
                                        /></a>
                                    </template>
                                    <a
                                        v-else
                                        :href="assetUrl(pf.file_path)"
                                        target="_blank"
                                        rel="noopener"
                                        class="flex h-[110px] flex-col items-center justify-center gap-1 bg-violet-500/5 text-3xl"
                                    >
                                        📄<span class="text-[9px] font-bold uppercase text-violet-300">{{ fileExt(pf.file_path) }}</span>
                                    </a>
                                    <div class="p-2">
                                        <span
                                            class="inline-block rounded-full px-2 py-0.5 text-[9px] font-bold"
                                            :class="isFinalProof(pf) ? 'bg-violet-500/20 text-violet-200' : 'bg-[var(--surface)] text-[var(--muted)]'"
                                        >
                                            {{ isFinalProof(pf) ? 'Final' : 'Draft' }}
                                        </span>
                                        <p class="mt-1 truncate text-[11px] text-[var(--muted)]" :title="pf.file_name ?? ''">
                                            {{ String(pf.update_text ?? '').length > 48 ? String(pf.update_text ?? '').slice(0, 48) + '…' : pf.update_text }}
                                        </p>
                                        <p class="text-[10px] text-[var(--muted)]">{{ fmtShort(pf.created_at) }}</p>
                                        <div class="mt-2 flex gap-2">
                                            <a :href="assetUrl(pf.file_path)" target="_blank" class="text-[10px] font-bold text-violet-300">Open</a>
                                            <a v-if="proofWaUrl(assetUrl(pf.file_path), isFinalProof(pf))" :href="proofWaUrl(assetUrl(pf.file_path), isFinalProof(pf))" target="_blank" class="text-[10px] font-bold text-emerald-400">WA</a>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <p v-else class="py-8 text-center text-[13px] text-[var(--muted)]">No proofs uploaded yet.</p>

                            <form
                                v-if="canEdit"
                                enctype="multipart/form-data"
                                class="space-y-3 rounded-xl border border-[var(--border)] bg-[var(--surface2)] p-4"
                                @submit.prevent="postCp($event.target)"
                            >
                                <input type="hidden" name="_token" :value="csrfToken" />
                                <input type="hidden" name="action" value="add_proof" />
                                <label class="block text-[11px] font-semibold text-[var(--muted)]">Proof type</label>
                                <select name="proof_type" class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface)] px-3 py-2 text-[13px]">
                                    <option value="design_draft">Design draft</option>
                                    <option value="final_proof">Final proof (approved)</option>
                                </select>
                                <label class="block text-[11px] font-semibold text-[var(--muted)]">Note <span class="font-normal">(optional)</span></label>
                                <input type="text" name="proof_note" class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface)] px-3 py-2 text-[13px]" placeholder="e.g. Revision 2" />
                                <label class="flex cursor-pointer flex-col items-center gap-2 rounded-xl border-2 border-dashed border-violet-500/30 bg-violet-500/5 px-4 py-6 text-center">
                                    <input type="file" name="proof_file" accept=".jpg,.jpeg,.png,.gif,.webp,.pdf" required class="hidden" @change="proofName = $event.target.files[0]?.name || ''" />
                                    <span class="text-2xl">📁</span>
                                    <span class="text-[12px] font-semibold text-[var(--text)]">Choose file</span>
                                    <span v-show="proofName" class="text-[11px] text-[var(--muted)]">{{ proofName }}</span>
                                </label>
                                <button type="submit" class="w-full rounded-xl bg-gradient-to-r from-violet-600 to-violet-500 py-2.5 text-[12px] font-bold text-white">Upload proof</button>
                            </form>
                        </div>
                    </section>

                    <section class="overflow-hidden rounded-2xl border border-[var(--border)] bg-[var(--surface)] shadow-sm">
                        <div class="border-b border-[var(--border)] px-5 py-4">
                            <h2 class="text-[14px] font-bold text-[var(--text)]">Job timeline</h2>
                            <p class="text-[11px] text-[var(--muted)]">Latest first</p>
                        </div>
                        <div class="flex flex-wrap gap-2 border-b border-[var(--border)] px-4 py-3">
                            <button
                                type="button"
                                class="tl-chip rounded-full border border-[var(--border)] px-3 py-1 text-[11px] font-semibold transition"
                                :class="tlFilter === 'all' ? 'ring-2 ring-violet-500/50 bg-violet-500/10 text-[var(--text)]' : 'text-[var(--muted)]'"
                                @click="tlFilter = 'all'"
                            >
                                All
                            </button>
                            <button
                                type="button"
                                class="tl-chip rounded-full border border-[var(--border)] px-3 py-1 text-[11px] font-semibold transition"
                                :class="tlFilter === 'status_change' ? 'ring-2 ring-violet-500/50 bg-violet-500/10 text-[var(--text)]' : 'text-[var(--muted)]'"
                                @click="tlFilter = 'status_change'"
                            >
                                Status
                            </button>
                            <button
                                type="button"
                                class="tl-chip rounded-full border border-[var(--border)] px-3 py-1 text-[11px] font-semibold transition"
                                :class="tlFilter === 'file' ? 'ring-2 ring-violet-500/50 bg-violet-500/10 text-[var(--text)]' : 'text-[var(--muted)]'"
                                @click="tlFilter = 'file'"
                            >
                                Files
                            </button>
                            <button
                                type="button"
                                class="tl-chip rounded-full border border-[var(--border)] px-3 py-1 text-[11px] font-semibold transition"
                                :class="tlFilter === 'note' ? 'ring-2 ring-violet-500/50 bg-violet-500/10 text-[var(--text)]' : 'text-[var(--muted)]'"
                                @click="tlFilter = 'note'"
                            >
                                Notes
                            </button>
                        </div>
                        <div class="flowos-timeline-list flowos-timeline-list--scroll max-h-[480px] p-4">
                            <template v-if="timelineRows.length">
                                <div v-for="(tl, tidx) in timelineRows" :key="tidx" v-show="showTlRow(tl)" class="flowos-timeline-entry flowos-timeline-entry--row">
                                    <div class="flowos-timeline-entry__icon flex h-8 w-8 shrink-0 items-center justify-center rounded-full border border-violet-500/30 bg-violet-500/10 text-sm text-violet-200">{{
                                        tl.status_confirmed ? '↻' : (tl.entry_type ?? '') === 'file' ? '📎' : '✏️'
                                    }}</div>
                                    <div class="flowos-timeline-entry__body">
                                        <div class="flowos-timeline-entry__meta flex flex-wrap items-center gap-2 text-[11px]">
                                            <span class="font-semibold text-[var(--text)]">{{ tl.emp_name ?? '—' }}</span>
                                            <span>·</span>
                                            <span>{{ fmtDt(tl.created_at) }}</span>
                                            <span v-if="tl.via" class="rounded bg-[var(--surface2)] px-1.5 py-0.5 text-[9px] font-bold uppercase">{{ tl.via }}</span>
                                        </div>
                                        <p v-if="tl.update_text" class="flowos-timeline-entry__text mt-2 whitespace-pre-wrap leading-relaxed">{{ tl.update_text }}</p>
                                        <a
                                            v-if="tl.file_path && tl.file_type === 'image'"
                                            :href="assetUrl(tl.file_path)"
                                            target="_blank"
                                            class="mt-2 block overflow-hidden rounded-lg border border-[var(--border)]"
                                        >
                                            <img :src="assetUrl(tl.file_path)" alt="" class="max-h-40 w-full object-cover" />
                                        </a>
                                        <a
                                            v-else-if="tl.file_path"
                                            :href="assetUrl(tl.file_path)"
                                            target="_blank"
                                            class="mt-2 flex items-center gap-2 rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2 text-[12px] font-semibold text-violet-300"
                                            >📄 {{ tl.file_name ?? 'File' }}</a
                                        >
                                        <div v-if="tl.status_confirmed" class="mt-2 flex items-center gap-2 border-l-2 border-violet-500/50 bg-violet-500/5 py-2 pl-3 text-[12px]">
                                            <span class="font-bold text-violet-200">{{ tl.status_confirmed }}</span>
                                            <span v-if="tl.status_confirmed === 'On Hold' && tl.on_hold_reason" class="text-[var(--muted)]">— {{ tl.on_hold_reason }}</span>
                                        </div>
                                    </div>
                                </div>
                            </template>
                            <p v-else class="py-8 text-center text-[13px] text-[var(--muted)]">No timeline entries yet.</p>
                        </div>

                        <form
                            v-if="canEdit"
                            id="cpTimelineForm"
                            enctype="multipart/form-data"
                            class="space-y-3 border-t border-[var(--border)] p-5"
                            @submit.prevent="postCp($event.target)"
                        >
                            <input type="hidden" name="_token" :value="csrfToken" />
                            <input type="hidden" name="action" value="add_timeline" />
                            <textarea name="update_text" rows="3" class="w-full rounded-xl border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)]" placeholder="Add an update…" />
                            <label class="flex cursor-pointer items-center gap-2 rounded-lg border border-dashed border-violet-500/30 bg-[var(--surface2)] px-3 py-2 text-[12px] text-[var(--muted)]">
                                <input type="file" name="tl_file" class="text-[11px]" accept=".jpg,.jpeg,.png,.gif,.pdf,.doc,.docx" />
                                <span>Attach file (max 10 MB)</span>
                            </label>
                            <div class="flex flex-wrap gap-2">
                                <select
                                    :value="newStatus"
                                    name="new_status"
                                    class="min-w-[180px] flex-1 rounded-xl border border-[var(--border)] bg-[var(--surface2)] px-3 py-2 text-[13px]"
                                    @change="newStatus = $event.target.value"
                                >
                                    <option value="">— Keep current status —</option>
                                    <option v-for="st in allowedStatuses" :key="st" :value="st">{{ st }}</option>
                                </select>
                                <button type="submit" class="rounded-xl bg-gradient-to-r from-violet-600 to-violet-500 px-5 py-2 text-[12px] font-bold text-white">Add update</button>
                            </div>
                            <div v-show="showCheckout" class="rounded-xl border border-violet-500/25 bg-violet-500/5 p-3">
                                <label class="flex items-start gap-2 text-[13px] font-semibold text-violet-200">
                                    <input type="checkbox" name="checkout_confirmed" value="1" class="mt-1 rounded border-[var(--border)]" />
                                    <span>I confirm the print order is complete and packed for delivery</span>
                                </label>
                            </div>
                            <div v-show="showOnHold">
                                <label class="text-[11px] text-[var(--muted)]">On hold reason</label>
                                <select name="on_hold_reason" class="mt-1 w-full rounded-xl border border-[var(--border)] bg-[var(--surface2)] px-3 py-2 text-[13px]">
                                    <option value="">— Select —</option>
                                    <option value="Customer Approval">Customer approval</option>
                                    <option value="Stock/Parts">Stock / materials</option>
                                    <option value="Internal Delay">Internal delay</option>
                                    <option value="Other">Other</option>
                                </select>
                            </div>
                            <select name="phase_tag" class="w-full rounded-xl border border-[var(--border)] bg-[var(--surface2)] px-3 py-2 text-[13px]">
                                <option v-for="(label, val) in phaseTags" :key="val" :value="val" :selected="String(job.phase_tag ?? '') === String(val)">{{ label }}</option>
                            </select>
                            <p class="text-[11px] text-[var(--muted)]">Change status, phase, or attach a file.</p>
                        </form>
                    </section>

                    <FlowchatEmbed
                        :fc-thread-id="fcThreadId"
                        :fc-unread="fcUnread"
                        :flowchat-href="flowchatHref"
                        :flowchat-embed-api-url="flowchatEmbedApiUrl"
                        :flowchat-sse-url="flowchatSseUrl"
                        :flowchat-embed-placeholder="flowchatEmbedPlaceholder"
                    />
                </div>

                <div class="space-y-6">
                    <section class="overflow-hidden rounded-2xl border border-[var(--border)] bg-[var(--surface)] shadow-sm">
                        <div class="border-b border-[var(--border)] px-5 py-4">
                            <h2 class="text-[14px] font-bold text-[var(--text)]">Print order</h2>
                        </div>
                        <div class="space-y-2 p-5 text-[13px]">
                            <template v-if="printQuot">
                                <div class="flex justify-between gap-2 border-b border-[var(--border)]/60 py-2">
                                    <span class="text-[var(--muted)]">Product</span>
                                    <span class="font-semibold text-[var(--text)]">{{ productLabels[printQuot.product_type] ?? printQuot.product_type ?? '—' }}</span>
                                </div>
                                <div class="flex justify-between gap-2 border-b border-[var(--border)]/60 py-2">
                                    <span class="text-[var(--muted)]">Quantity</span><span class="font-semibold">{{ Number(printQuot.quantity ?? 0).toLocaleString('en-IN') }} pcs</span>
                                </div>
                                <div class="flex justify-between gap-2 border-b border-[var(--border)]/60 py-2">
                                    <span class="text-[var(--muted)]">Size</span><span class="font-semibold">{{ sizeLabels[printQuot.size] ?? printQuot.size ?? '—' }}</span>
                                </div>
                                <div class="flex justify-between gap-2 border-b border-[var(--border)]/60 py-2">
                                    <span class="text-[var(--muted)]">Board</span><span class="font-semibold">{{ boardLabels[printQuot.board_type] ?? printQuot.board_type ?? '—' }}</span>
                                </div>
                                <div class="flex justify-between gap-2 border-b border-[var(--border)]/60 py-2">
                                    <span class="text-[var(--muted)]">Print</span><span class="font-semibold">{{ printLabels[printQuot.print_type] ?? printQuot.print_type ?? '—' }}</span>
                                </div>
                                <div v-if="printQuot.with_cover" class="flex justify-between gap-2 py-2">
                                    <span class="text-[var(--muted)]">Cover</span><span class="font-semibold text-violet-300">✓ With cover</span>
                                </div>
                                <div class="flex justify-between gap-2 pt-2">
                                    <span class="text-[var(--muted)]">Total</span><span class="text-lg font-bold text-violet-200">₹{{ Number(printQuot.grand_total ?? 0).toLocaleString('en-IN', { minimumFractionDigits: 2 }) }}</span>
                                </div>
                                <p v-if="printQuot.notes" class="mt-2 rounded-lg bg-[var(--surface2)] p-3 text-[12px] text-[var(--muted)] whitespace-pre-wrap">{{ printQuot.notes }}</p>
                            </template>
                            <p v-else class="text-[13px] text-[var(--muted)]">No quotation linked to this job yet.</p>
                        </div>
                    </section>

                    <section class="overflow-hidden rounded-2xl border border-[var(--border)] bg-[var(--surface)] shadow-sm">
                        <div class="border-b border-[var(--border)] px-5 py-4">
                            <h2 class="text-[14px] font-bold text-[var(--text)]">Job info</h2>
                        </div>
                        <div class="space-y-3 p-5 text-[13px]">
                            <div class="flex justify-between gap-2"><span class="text-[var(--muted)]">Job no.</span><span class="font-bold text-[var(--text)]">{{ job.job_number }}</span></div>
                            <div class="flex justify-between gap-2">
                                <span class="text-[var(--muted)]">Division</span>
                                <span class="rounded-full bg-violet-500/15 px-2 py-0.5 text-[10px] font-bold text-violet-200 ring-1 ring-violet-500/30">CP</span>
                            </div>
                            <div v-if="job.service_type" class="flex justify-between gap-2"><span class="text-[var(--muted)]">Service</span><span>{{ job.service_type }}</span></div>
                            <div class="flex justify-between gap-2">
                                <span class="text-[var(--muted)]">Status</span>
                                <span class="inline-flex rounded-full px-2.5 py-0.5 text-[10px] font-bold ring-1" :class="statusBadgeClassesCp">{{ job.status }}</span>
                            </div>
                            <div v-if="job.assigned_name" class="flex justify-between gap-2"><span class="text-[var(--muted)]">Assigned</span><span>{{ job.assigned_name }}</span></div>
                            <p v-if="job.description" class="rounded-lg bg-[var(--surface2)] p-3 text-[12px] leading-relaxed text-[var(--muted)] whitespace-pre-wrap">{{ job.description }}</p>
                        </div>
                    </section>

                    <section v-if="Number(totalAmount) > 0" class="overflow-hidden rounded-2xl border border-[var(--border)] bg-[var(--surface)] shadow-sm">
                        <div class="border-b border-[var(--border)] px-5 py-4">
                            <h2 class="text-[14px] font-bold text-[var(--text)]">Payment</h2>
                        </div>
                        <div class="p-5">
                            <div v-if="!jobInvoices.length" class="mb-4 rounded-lg border border-amber-500/35 bg-amber-500/10 p-3 text-[12px] text-amber-100">
                                No billing invoice linked yet — totals may come from the job record only.
                                <a v-if="canCpInvoice" :href="cpInvoiceCreateUrl" class="mt-2 block font-semibold text-violet-300">Create CP invoice →</a>
                            </div>
                            <div class="mb-2 flex justify-between text-[11px] font-bold">
                                <span class="text-emerald-400">₹{{ Number(amountPaid).toLocaleString('en-IN', { maximumFractionDigits: 0 }) }} paid</span>
                                <span v-if="Number(balance) > 0" class="text-red-300">₹{{ Number(balance).toLocaleString('en-IN', { maximumFractionDigits: 0 }) }} due</span>
                                <span v-else class="text-emerald-400">Fully paid</span>
                            </div>
                            <div class="h-2 w-full overflow-hidden rounded-full bg-[var(--surface2)]">
                                <svg class="h-full w-full" viewBox="0 0 100 8" preserveAspectRatio="none" aria-hidden="true">
                                    <defs>
                                        <linearGradient id="cpPayBarGrad" x1="0" y1="0" x2="1" y2="0">
                                            <stop offset="0%" stop-color="#7c3aed" />
                                            <stop offset="100%" stop-color="#a78bfa" />
                                        </linearGradient>
                                    </defs>
                                    <rect x="0" y="0" :width="Math.min(100, Number(payPct) || 0)" height="8" rx="4" fill="url(#cpPayBarGrad)" />
                                </svg>
                            </div>
                            <p class="mt-1 text-[10px] text-[var(--muted)]">{{ payPct }}% collected · Total ₹{{ Number(totalAmount).toLocaleString('en-IN', { maximumFractionDigits: 0 }) }}</p>
                            <div class="mt-4 flex flex-wrap gap-2">
                                <details v-if="jobInvoices.length && Number(balance) > 0.01" class="min-w-[200px] flex-1">
                                    <summary class="cursor-pointer list-none rounded-xl bg-emerald-600 px-4 py-2 text-center text-[12px] font-bold text-white">Record payment</summary>
                                    <form class="mt-3 space-y-2 rounded-xl border border-[var(--border)] bg-[var(--surface2)] p-3" @submit.prevent="postCp($event.target)">
                                        <input type="hidden" name="_token" :value="csrfToken" />
                                        <input type="hidden" name="action" value="record_payment_job" />
                                        <label class="text-[10px] text-[var(--muted)]">Invoice</label>
                                        <select name="pay_invoice_id" required class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface)] px-2 py-2 text-[12px]">
                                            <option v-for="ji in jobInvoices" :key="ji.id" :value="Number(ji.id)">
                                                {{ ji.invoice_number ?? ji.id }} · Bal ₹{{ Number(ji.balance ?? 0).toLocaleString('en-IN', { maximumFractionDigits: 0 }) }}
                                            </option>
                                        </select>
                                        <div class="grid grid-cols-2 gap-2">
                                            <div>
                                                <label class="text-[10px] text-[var(--muted)]">Amount</label>
                                                <input type="number" name="pay_amount" min="0.01" step="0.01" required class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface)] px-2 py-1.5 text-[12px]" />
                                            </div>
                                            <div>
                                                <label class="text-[10px] text-[var(--muted)]">Mode</label>
                                                <select name="pay_mode" class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface)] px-2 py-1.5 text-[12px]">
                                                    <option value="cash">Cash</option>
                                                    <option value="gpay">GPay</option>
                                                    <option value="gpay_sir">GPay (Sir)</option>
                                                    <option value="neft">NEFT</option>
                                                    <option value="credit">Credit</option>
                                                    <option value="n_a">N/A</option>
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
                                <a v-if="pdfUrl" :href="pdfUrl" target="_blank" class="rounded-xl border border-[var(--border)] px-3 py-2 text-[11px] font-semibold text-[var(--text)] no-underline hover:border-violet-500/35">PDF</a>
                                <a
                                    v-if="shareUrl && String(waNumber).length >= 10 && primaryInvoice"
                                    :href="`https://wa.me/${waNumber}?text=${encodeURIComponent('Invoice ' + (primaryInvoice.invoice_number ?? '') + ' — ' + shareUrl)}`"
                                    target="_blank"
                                    class="rounded-xl border border-emerald-500/35 px-3 py-2 text-[11px] font-semibold text-emerald-300 no-underline"
                                    >WA invoice</a
                                >
                            </div>
                            <details v-if="paymentHistory.length" class="mt-4">
                                <summary class="cursor-pointer text-[11px] text-[var(--muted)]">Payment history ({{ paymentHistory.length }})</summary>
                                <ul class="mt-2 list-inside list-disc space-y-1 text-[11px] text-[var(--muted)]">
                                    <li v-for="(ph, hidx) in paymentHistory.slice(0, 15)" :key="hidx">
                                        {{ fmtDay(ph.created_at) }} — ₹{{ Number(ph.amount ?? 0).toLocaleString('en-IN', { minimumFractionDigits: 2 }) }} · {{ ph.payment_mode ?? '' }}
                                    </li>
                                </ul>
                            </details>
                        </div>
                    </section>

                    <section class="overflow-hidden rounded-2xl border border-[var(--border)] bg-[var(--surface)] shadow-sm">
                        <div class="border-b border-[var(--border)] px-5 py-4">
                            <h2 class="text-[14px] font-bold text-[var(--text)]">Customer</h2>
                        </div>
                        <div class="space-y-3 p-5 text-[13px]">
                            <div>
                                <p class="text-[11px] text-[var(--muted)]">Name</p>
                                <a v-if="crmCustomerUrl" :href="crmCustomerUrl" class="font-semibold text-violet-300 no-underline hover:underline">{{ job.customer_name }}</a>
                                <p v-else class="font-semibold">{{ job.customer_name }}</p>
                            </div>
                            <div v-if="job.mobile">
                                <p class="text-[11px] text-[var(--muted)]">Mobile</p>
                                <a :href="`tel:${job.mobile}`" class="font-semibold text-violet-300 no-underline">{{ job.mobile }}</a>
                            </div>
                            <p class="text-[12px] text-[var(--muted)]">
                                <span class="font-semibold text-[var(--text)]">{{ customerStats?.segment ?? '—' }}</span>
                                · {{ customerStats?.count ?? 0 }} jobs
                                <template v-if="customerStats.last_at"> · Last {{ fmtDay(customerStats.last_at) }}</template>
                            </p>
                            <p v-if="job.area" class="text-[12px] text-[var(--muted)]">{{ job.area }}</p>
                        </div>
                    </section>

                    <section class="overflow-hidden rounded-2xl border border-[var(--border)] bg-[var(--surface)] shadow-sm">
                        <div class="border-b border-[var(--border)] px-5 py-4">
                            <h2 class="text-[14px] font-bold text-[var(--text)]">Quick actions</h2>
                        </div>
                        <div class="grid grid-cols-2 gap-2 p-4">
                            <a :href="flowchatHref" class="flex items-center justify-center gap-2 rounded-xl border border-violet-500/30 bg-violet-500/10 px-3 py-2.5 text-[11px] font-semibold text-violet-200 no-underline">FlowChat</a>
                            <a :href="cpInvoiceCreateUrl" class="flex items-center justify-center gap-2 rounded-xl border border-violet-500/30 bg-violet-500/10 px-3 py-2.5 text-[11px] font-semibold text-violet-200 no-underline">CP invoice</a>
                            <Link
                                v-if="role === 'employee' && canEdit"
                                :href="employeeEditUrl"
                                class="flex items-center justify-center gap-2 rounded-xl border border-sky-500/30 bg-sky-500/10 px-3 py-2.5 text-[11px] font-semibold text-sky-200 no-underline"
                                >Edit job</Link
                            >
                            <Link :href="newJobUrl" class="flex items-center justify-center gap-2 rounded-xl border border-[var(--border)] px-3 py-2.5 text-[11px] font-semibold text-[var(--text)] no-underline">New job</Link>
                        </div>
                    </section>
                </div>
            </div>

            <div
                class="fixed bottom-0 left-0 right-0 z-[100] flex flex-wrap gap-2 border-t border-[var(--border)] bg-[var(--surface2)]/95 p-2 pb-[max(0.5rem,env(safe-area-inset-bottom))] backdrop-blur lg:hidden"
            >
                <a v-if="job.mobile" :href="`tel:${job.mobile}`" class="flex min-w-[30%] flex-1 flex-col items-center gap-1 rounded-xl bg-amber-500/15 py-2 text-[10px] font-bold text-amber-200">📞 Call</a>
                <a v-if="waHref" :href="waHref" target="_blank" class="flex min-w-[30%] flex-1 flex-col items-center gap-1 rounded-xl bg-emerald-500/15 py-2 text-[10px] font-bold text-emerald-300">WA</a>
                <a :href="flowchatHref" class="flex min-w-[30%] flex-1 flex-col items-center gap-1 rounded-xl bg-violet-500/15 py-2 text-[10px] font-bold text-violet-200">Chat</a>
                <button v-if="canEdit" type="submit" form="cpTimelineForm" class="flex min-w-[30%] flex-1 flex-col items-center gap-1 rounded-xl bg-emerald-600/30 py-2 text-[10px] font-bold text-emerald-100">Update</button>
            </div>
        </div>
    </AppShell>
</template>
