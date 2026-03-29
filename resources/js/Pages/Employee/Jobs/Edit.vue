<script setup>
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import { useUnsavedGuard } from '../../../composables/useUnsavedGuard';
import { divisionBadgeClasses, statusBadgeClasses } from '../../../lib/employeeJobBadges';
import AppShell from '../../../Layouts/AppShell.vue';
import FlowosJobIcon from './Partials/FlowosJobIcon.vue';
import SmartNoteItem from './Partials/SmartNoteItem.vue';

const page = usePage();

const props = defineProps({
    job: { type: Object, required: true },
    allowedStatuses: { type: Array, default: () => [] },
    smartNoteStoreUrl: { type: String, default: '' },
    resolveSmartNoteUrlTpl: { type: String, default: '' },
    smartNoteAiUrl: { type: String, default: '' },
    jobNotes: { type: Array, default: () => [] },
    photos: { type: Array, default: () => [] },
    timeline: { type: Array, default: () => [] },
    jobUpdateUrl: { type: String, required: true },
    jobShowUrl: { type: String, required: true },
    employeeDashboardUrl: { type: String, default: '' },
    employeeJobsIndexUrl: { type: String, required: true },
    /** Laravel old() values after validation errors */
    formOld: { type: Object, default: () => ({}) },
});

const j = computed(() => props.job);

const statusUi = {
    Pending: { icon: 'clock', ring: 'ring-amber-400/60', bg: 'bg-amber-500/10' },
    Diagnosing: { icon: 'search', ring: 'ring-sky-400/60', bg: 'bg-sky-500/10' },
    'In Progress': { icon: 'refresh', ring: 'ring-yellow-300/60', bg: 'bg-yellow-300/10' },
    Ready: { icon: 'sparkles', ring: 'ring-amber-300/60', bg: 'bg-amber-400/10' },
    'On Hold': { icon: 'pause', ring: 'ring-red-400/60', bg: 'bg-red-500/10' },
    Completed: { icon: 'check', ring: 'ring-emerald-400/60', bg: 'bg-emerald-500/10' },
    Delivered: { icon: 'package', ring: 'ring-teal-400/60', bg: 'bg-teal-500/10' },
    Cancelled: { icon: 'ban', ring: 'ring-zinc-400/60', bg: 'bg-zinc-500/10' },
};

const priOpts = {
    urgent: 'Urgent',
    high: 'High',
    normal: 'Normal',
    low: 'Low',
};

const tlUi = {
    status_change: { icon: 'refresh', ring: 'ring-amber-400/40' },
    note: { icon: 'pen-line', ring: 'ring-zinc-400/40' },
    file: { icon: 'image', ring: 'ring-violet-400/40' },
    system: { icon: 'settings', ring: 'ring-amber-400/40' },
};

const completeModalOpen = ref(false);
const selectedStatus = ref(String(props.job.status ?? 'Pending'));
const statusCheckout = ref(false);
const smartNoteType = ref('customer');
const smartNoteText = ref('');
const smartNoteBusy = ref(false);
const aiBusy = ref(false);
const smartNoteErr = ref('');
const aiSuggestErr = ref('');
const resolvingNoteId = ref(0);
const formDirty = ref(false);
const statusFormEl = ref(null);
const uploadZoneDrag = ref(false);
const photoInputRef = ref(null);
const uploadFilename = ref('');
const intakeFileName = ref('');

const jobMeta = computed(() => ({
    job_number: String(j.value.job_number ?? ''),
    customer_name: String(j.value.customer_name ?? ''),
    service_type: String(j.value.service_type ?? ''),
    status: String(j.value.status ?? ''),
}));

const csrfToken = computed(() => String(page.props.csrf_token || ''));

const sessionSuccess = computed(() => page.props.flash?.success || '');
const sessionError = computed(() => page.props.flash?.error || '');

const notesLocal = ref([...props.jobNotes]);

watch(
    () => props.jobNotes,
    (v) => {
        notesLocal.value = [...(v || [])];
    },
    { deep: true },
);

watch(sessionSuccess, (v) => {
    if (v) {
        formDirty.value = false;
    }
});

useUnsavedGuard(() => formDirty.value);

watch(selectedStatus, (v) => {
    if (v !== 'Completed') {
        statusCheckout.value = false;
    }
});

function oldVal(key, fallback) {
    const o = props.formOld;
    if (o && Object.prototype.hasOwnProperty.call(o, key) && o[key] !== null && o[key] !== undefined) {
        return o[key];
    }
    return fallback;
}

function assetUrl(path) {
    if (path == null || path === '') {
        return '#';
    }
    const s = String(path);
    if (s.startsWith('http://') || s.startsWith('https://') || s.startsWith('//')) {
        return s;
    }
    return `/${s.replace(/^\/+/, '')}`;
}

function postJobForm(form) {
    if (!form) {
        return;
    }
    router.post(props.jobUpdateUrl, new FormData(form), {
        preserveScroll: true,
        forceFormData: true,
    });
}

function statusIdleCls() {
    return 'border-[var(--border)] bg-[var(--surface2)] text-[var(--muted)] hover:border-[var(--accent-border)]';
}

function statusActiveCls(s) {
    const ui = statusUi[s] || { ring: 'ring-zinc-400/40', bg: 'bg-[var(--surface2)]' };
    return `${ui.ring} ${ui.bg} ring-2`;
}

function onStatusSave() {
    if (selectedStatus.value === 'Completed' && !statusCheckout.value) {
        alert('Please confirm: I have handed back the Bag and Adapter');
        return;
    }
    postJobForm(statusFormEl.value);
}

const noteTypeButtons = [
    { t: 'customer', label: 'Customer' },
    { t: 'parts', label: 'Parts' },
    { t: 'followup', label: 'Follow up' },
    { t: 'payment', label: 'Payment' },
    { t: 'access', label: 'Access' },
];

const descriptionModel = ref(String(oldVal('description', props.job.description ?? '')));

watch(
    () => [props.job.id, props.formOld],
    () => {
        descriptionModel.value = String(oldVal('description', props.job.description ?? ''));
    },
    { deep: true },
);

function tlEntryUi(tl) {
    const et = String(tl.entry_type ?? 'note');
    return tlUi[et] || tlUi.note;
}

function fmtTimeline(iso) {
    if (!iso) {
        return '';
    }
    try {
        return new Date(iso).toLocaleString('en-GB', {
            day: 'numeric',
            month: 'short',
            hour: 'numeric',
            minute: '2-digit',
            hour12: true,
        });
    } catch {
        return '';
    }
}

function fmtHeaderDate(iso) {
    if (!iso) {
        return '';
    }
    try {
        return new Date(iso).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' });
    } catch {
        return '';
    }
}

function etaLocalInput(iso) {
    if (!iso) {
        return '';
    }
    return String(iso).replace(' ', 'T').slice(0, 16);
}

const hasIntake = computed(() => !!j.value.intake_snap_path);
const showIntakeUpload = computed(() => !hasIntake.value && j.value.status !== 'Completed');

async function saveSmartNote() {
    const note = (smartNoteText.value || '').trim();
    if (!note || !props.smartNoteStoreUrl) {
        return;
    }
    smartNoteErr.value = '';
    smartNoteBusy.value = true;
    try {
        const r = await fetch(props.smartNoteStoreUrl, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-CSRF-TOKEN': csrfToken.value,
                'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
            body: JSON.stringify({ note, note_type: smartNoteType.value }),
        });
        const data = await r.json().catch(() => ({}));
        if (data.success) {
            smartNoteText.value = '';
            router.reload({ preserveScroll: true });
        } else {
            smartNoteErr.value = data.message || 'Failed to save note';
        }
    } catch {
        smartNoteErr.value = 'Request failed';
    } finally {
        smartNoteBusy.value = false;
    }
}

async function resolveNote(id) {
    const tpl = props.resolveSmartNoteUrlTpl || '';
    const url = tpl.split('__ID__').join(String(id));
    if (!url) {
        return;
    }
    smartNoteErr.value = '';
    resolvingNoteId.value = Number(id);
    try {
        const r = await fetch(url, {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'X-CSRF-TOKEN': csrfToken.value,
                'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
        });
        const data = await r.json().catch(() => ({}));
        if (data.success) {
            notesLocal.value = notesLocal.value.map((n) =>
                Number(n.id) === Number(id) ? { ...n, is_resolved: 1 } : n,
            );
        } else {
            smartNoteErr.value = data.message || 'Could not resolve note';
        }
    } catch {
        smartNoteErr.value = 'Request failed';
    } finally {
        resolvingNoteId.value = 0;
    }
}

async function aiSuggest() {
    if (!props.smartNoteAiUrl) {
        return;
    }
    aiSuggestErr.value = '';
    aiBusy.value = true;
    try {
        const r = await fetch(props.smartNoteAiUrl, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-CSRF-TOKEN': csrfToken.value,
                'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
            body: JSON.stringify({
                job_number: jobMeta.value.job_number,
                customer_name: jobMeta.value.customer_name,
                service_type: jobMeta.value.service_type,
                status: jobMeta.value.status,
                note_type: smartNoteType.value,
            }),
        });
        const data = await r.json().catch(() => ({}));
        const inner = data.success ? data.data || {} : data;
        if (inner.note) {
            smartNoteText.value = inner.note;
        } else {
            aiSuggestErr.value = data.message || inner.error || 'AI failed';
        }
    } catch {
        aiSuggestErr.value = 'Request failed';
    } finally {
        aiBusy.value = false;
    }
}

function onPhotoDrop(e) {
    e.preventDefault();
    const input = photoInputRef.value;
    if (!input || !e.dataTransfer.files.length) {
        return;
    }
    input.files = e.dataTransfer.files;
    uploadFilename.value = `✓ ${e.dataTransfer.files[0].name}`;
    uploadZoneDrag.value = false;
}

function onPhotoInputChange(e) {
    const f = e.target.files?.[0];
    uploadFilename.value = f ? `✓ ${f.name}` : '';
}

function onIntakeChange(e) {
    const f = e.target.files?.[0];
    intakeFileName.value = f ? f.name : '';
}

const shellTitle = computed(() => `${j.value.job_number ?? 'Job'} — Edit`);
const headTitle = computed(() => `${j.value.job_number ?? 'Job'} — Edit — SST Ventures OS`);

</script>

<template>
    <Head :title="headTitle" />
    <AppShell :title="shellTitle">
        <div class="space-y-6 pb-24" @input.capture="formDirty = true" @change.capture="formDirty = true">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <h1 class="text-lg font-bold text-[var(--text)]">{{ j.job_number }} — Edit job</h1>
                    <p class="mt-1 text-[13px] text-[var(--muted)]">{{ j.customer_name ?? '—' }} · {{ j.division_name ?? '—' }}</p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <Link
                        :href="jobShowUrl"
                        class="inline-flex items-center rounded-xl border border-[var(--border)] px-4 py-2 text-[13px] font-semibold text-[var(--muted)] no-underline hover:border-[var(--accent-border)] hover:text-[var(--text)]"
                    >
                        View
                    </Link>
                    <button
                        v-if="j.status !== 'Completed'"
                        type="button"
                        class="inline-flex items-center rounded-xl bg-emerald-600 px-4 py-2 text-[13px] font-bold text-white shadow-sm hover:bg-emerald-500"
                        @click="completeModalOpen = true"
                    >
                        Mark complete
                    </button>
                </div>
            </div>

            <div v-show="completeModalOpen" class="fixed inset-0 z-[120] flex items-center justify-center bg-black/60 p-4" @click.self="completeModalOpen = false">
                <div class="w-full max-w-md rounded-2xl border border-[var(--border)] bg-[var(--surface)] p-6 shadow-2xl">
                    <div class="text-[15px] font-bold text-[var(--text)]">Checkout confirmation</div>
                    <p class="mt-2 text-[13px] leading-relaxed text-[var(--muted)]">Confirm you have returned all items to the customer.</p>
                    <form class="mt-4 space-y-4" @submit.prevent="postJobForm($event.target); completeModalOpen = false">
                        <input type="hidden" name="_token" :value="csrfToken" />
                        <input type="hidden" name="action" value="update_status" />
                        <input type="hidden" name="status" value="Completed" />
                        <label class="flex cursor-pointer items-start gap-3 text-[13px] font-semibold text-[var(--text)]">
                            <input type="checkbox" name="checkout_confirmed" value="1" required class="mt-1 rounded border-[var(--border)]" />
                            <span>I have handed back the Bag and Adapter</span>
                        </label>
                        <div class="flex gap-2">
                            <button type="submit" class="min-h-[44px] flex-1 rounded-xl bg-emerald-600 py-2.5 text-[13px] font-bold text-white">Confirm &amp; complete</button>
                            <button type="button" class="rounded-xl border border-[var(--border)] px-4 py-2.5 text-[13px] font-semibold text-[var(--muted)]" @click="completeModalOpen = false">
                                Cancel
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <div v-if="sessionSuccess" class="rounded-xl border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-[13px] text-emerald-100" role="status">{{ sessionSuccess }}</div>
            <div v-if="sessionError" class="rounded-xl border border-red-500/30 bg-red-500/10 px-4 py-3 text-[13px] text-red-100" role="alert">{{ sessionError }}</div>

            <div class="flex flex-col gap-4 rounded-2xl border border-[var(--border)] bg-[var(--surface)] p-5 sm:flex-row sm:items-start sm:justify-between">
                <div class="min-w-0 flex-1">
                    <div class="font-mono text-[15px] font-extrabold text-[var(--accent)]">{{ j.job_number }}</div>
                    <div class="mt-1 text-[16px] font-bold text-[var(--text)]">{{ j.service_type }}</div>
                    <div class="mt-2 flex flex-wrap gap-3 text-[12px] text-[var(--muted)]">
                        <span class="inline-flex items-center gap-1.5"><FlowosJobIcon name="user" icon-class="h-4 w-4 text-[var(--muted)]" /> {{ j.customer_name ?? '—' }}</span>
                        <span v-if="j.area">📍 {{ j.area }}</span>
                        <span v-if="j.mobile">📞 {{ j.mobile }}</span>
                        <span> 📅 {{ fmtHeaderDate(j.start_time ?? j.created_at) }} </span>
                    </div>
                </div>
                <div class="flex flex-col items-start gap-2 sm:items-end">
                    <span class="inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-[12px] font-bold ring-1" :class="statusBadgeClasses(j.status ?? '')">{{ j.status }}</span>
                    <span class="inline-flex rounded-full px-3 py-1 text-[12px] font-bold ring-1" :class="divisionBadgeClasses(j.short_code ?? '')">{{ j.short_code }}</span>
                    <span class="text-[12px] font-semibold text-[var(--muted)]">Priority: {{ priOpts[j.priority ?? 'normal'] ?? j.priority }}</span>
                </div>
            </div>

            <div class="grid gap-6 lg:grid-cols-[1fr_360px]">
                <div class="space-y-6">
                    <section class="overflow-hidden rounded-2xl border border-[var(--border)] bg-[var(--surface)] shadow-sm">
                        <div class="flex items-center gap-3 border-b border-[var(--border)] px-5 py-4">
                            <span class="flex h-9 w-9 items-center justify-center text-[var(--muted)]" aria-hidden="true"><FlowosJobIcon name="refresh" /></span>
                            <div>
                                <h2 class="text-[14px] font-bold text-[var(--text)]">Update status</h2>
                                <p class="text-[11px] text-[var(--muted)]">Choose status, then save</p>
                            </div>
                        </div>
                        <div class="p-5">
                            <form id="statusForm" ref="statusFormEl" @submit.prevent="onStatusSave">
                                <input type="hidden" name="_token" :value="csrfToken" />
                                <input type="hidden" name="action" value="update_status" />
                                <input type="hidden" name="status" :value="selectedStatus" />
                                <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
                                    <button
                                        v-for="s in allowedStatuses"
                                        :key="s"
                                        type="button"
                                        class="rounded-xl border px-2 py-2.5 text-center text-[11px] font-bold transition"
                                        :class="selectedStatus === s ? statusActiveCls(s) : statusIdleCls()"
                                        @click="selectedStatus = s"
                                    >
                                        <span class="mb-1 flex justify-center text-[var(--muted)]">
                                            <FlowosJobIcon :name="(statusUi[s] || { icon: 'circle-dot' }).icon" />
                                        </span>
                                        {{ s }}
                                    </button>
                                </div>
                                <div v-show="selectedStatus === 'Completed'" class="mt-3 rounded-xl border border-amber-500/15 bg-amber-500/10 px-4 py-3">
                                    <label class="flex cursor-pointer items-center gap-2 text-[12px] font-semibold text-[var(--text)]">
                                        <input v-model="statusCheckout" type="checkbox" name="checkout_confirmed" value="1" />
                                        I have handed back the Bag and Adapter
                                    </label>
                                </div>
                                <button type="submit" class="mt-4 w-full min-h-[44px] rounded-xl bg-gradient-to-r from-violet-600 to-[var(--accent)] py-3 text-[14px] font-bold text-white shadow-lg">
                                    Save status
                                </button>
                            </form>
                        </div>
                    </section>

                    <section class="overflow-hidden rounded-2xl border border-[var(--border)] bg-[var(--surface)] shadow-sm">
                        <div class="flex items-center gap-3 border-b border-[var(--border)] px-5 py-4">
                            <span class="flex h-9 w-9 items-center justify-center text-[var(--muted)]" aria-hidden="true"><FlowosJobIcon name="pen-line" /></span>
                            <div>
                                <h2 class="text-[14px] font-bold text-[var(--text)]">Edit job details</h2>
                                <p class="text-[11px] text-[var(--muted)]">Service, amounts, device, ETA</p>
                            </div>
                        </div>
                        <div class="p-5">
                            <form class="space-y-4" @submit.prevent="postJobForm($event.target)">
                                <input type="hidden" name="_token" :value="csrfToken" />
                                <input type="hidden" name="action" value="edit_job" />
                                <div>
                                    <label class="mb-1 block text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Service type</label>
                                    <input
                                        type="text"
                                        name="service_type"
                                        required
                                        :value="oldVal('service_type', j.service_type)"
                                        class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)] outline-none focus:border-[var(--accent)] focus:ring-2 focus:ring-[var(--accent-bg)]"
                                    />
                                </div>
                                <div>
                                    <label class="mb-1 block text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Description</label>
                                    <textarea
                                        v-model="descriptionModel"
                                        name="description"
                                        rows="4"
                                        class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)] outline-none focus:border-[var(--accent)] focus:ring-2 focus:ring-[var(--accent-bg)]"
                                    />
                                </div>
                                <div class="grid gap-4 sm:grid-cols-2">
                                    <div>
                                        <label class="mb-1 block text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Device serial</label>
                                        <input
                                            type="text"
                                            name="device_serial"
                                            :value="oldVal('device_serial', j.device_serial ?? '')"
                                            class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px]"
                                        />
                                    </div>
                                    <div>
                                        <label class="mb-1 block text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Device model</label>
                                        <input
                                            type="text"
                                            name="device_model"
                                            :value="oldVal('device_model', j.device_model ?? '')"
                                            class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px]"
                                        />
                                    </div>
                                </div>
                                <div>
                                    <label class="mb-1 block text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Processor / RAM / specs</label>
                                    <input
                                        type="text"
                                        name="device_specs"
                                        :value="oldVal('device_specs', j.device_specs ?? '')"
                                        class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px]"
                                    />
                                </div>
                                <div>
                                    <label class="mb-1 block text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">ETA (completion)</label>
                                    <input
                                        type="datetime-local"
                                        name="eta_datetime"
                                        :value="oldVal('eta_datetime', etaLocalInput(j.eta_datetime))"
                                        class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px]"
                                    />
                                </div>
                                <div class="grid gap-4 sm:grid-cols-3">
                                    <div>
                                        <label class="mb-1 block text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Total ₹</label>
                                        <input
                                            type="number"
                                            name="total_amount"
                                            step="0.01"
                                            min="0"
                                            :value="oldVal('total_amount', j.total_amount)"
                                            class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px]"
                                        />
                                    </div>
                                    <div>
                                        <label class="mb-1 block text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Purchase ₹</label>
                                        <input
                                            type="number"
                                            name="purchase_cost"
                                            step="0.01"
                                            min="0"
                                            :value="oldVal('purchase_cost', j.purchase_cost)"
                                            class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px]"
                                        />
                                    </div>
                                    <div>
                                        <label class="mb-1 block text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Advance ₹</label>
                                        <input
                                            type="number"
                                            name="advance_paid"
                                            step="0.01"
                                            min="0"
                                            :value="oldVal('advance_paid', j.advance_paid ?? 0)"
                                            class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px]"
                                        />
                                    </div>
                                </div>
                                <div>
                                    <label class="mb-1 block text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Priority</label>
                                    <select name="priority" class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px]">
                                        <option v-for="(lbl, k) in priOpts" :key="k" :value="k" :selected="String(oldVal('priority', j.priority ?? 'normal')) === k">{{ lbl }}</option>
                                    </select>
                                </div>
                                <div v-if="j.status !== 'Completed' && !j.checkout_confirmed" class="rounded-xl border border-violet-500/20 bg-violet-500/5 p-4">
                                    <div class="text-[11px] font-bold uppercase tracking-wide text-[var(--muted)]">Credentials</div>
                                    <div class="mt-3 grid gap-3 sm:grid-cols-2">
                                        <div>
                                            <label class="mb-1 block text-[10px] font-semibold text-[var(--muted)]">Username</label>
                                            <input
                                                type="text"
                                                name="customer_username"
                                                autocomplete="off"
                                                :value="oldVal('customer_username', j.customer_username ?? '')"
                                                class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2 text-[13px]"
                                            />
                                        </div>
                                        <div>
                                            <label class="mb-1 block text-[10px] font-semibold text-[var(--muted)]">Password</label>
                                            <input
                                                type="password"
                                                name="customer_password"
                                                autocomplete="new-password"
                                                placeholder="Enter to update"
                                                class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2 text-[13px]"
                                            />
                                        </div>
                                    </div>
                                    <p class="mt-2 text-[10px] text-[var(--muted)]">Stored encrypted. Leave password blank to keep existing.</p>
                                </div>
                                <button type="submit" class="w-full min-h-[44px] rounded-xl bg-gradient-to-r from-violet-600 to-[var(--accent)] py-3 text-[14px] font-bold text-white">Save changes</button>
                            </form>
                        </div>
                    </section>

                    <section v-if="showIntakeUpload || hasIntake" class="overflow-hidden rounded-2xl border border-[var(--border)] bg-[var(--surface)] shadow-sm">
                        <div class="flex items-center gap-3 border-b border-[var(--border)] px-5 py-4">
                            <span class="flex h-9 w-9 items-center justify-center text-[var(--muted)]" aria-hidden="true"><FlowosJobIcon name="package" /></span>
                            <div class="flex-1">
                                <h2 class="text-[14px] font-bold text-[var(--text)]">Intake snap</h2>
                                <p class="text-[11px] text-[var(--muted)]">Package photo (laptop + bag + charger)</p>
                            </div>
                            <span v-if="hasIntake" class="text-[11px] font-bold text-emerald-400">✓</span>
                        </div>
                        <div class="p-5">
                            <a v-if="hasIntake" :href="assetUrl(j.intake_snap_path)" target="_blank" class="block overflow-hidden rounded-xl border border-[var(--border)]">
                                <img :src="assetUrl(j.intake_snap_path)" alt="Intake" class="h-auto w-full max-h-64 object-contain" />
                            </a>
                            <form v-else enctype="multipart/form-data" class="space-y-3" @submit.prevent="postJobForm($event.target)">
                                <input type="hidden" name="_token" :value="csrfToken" />
                                <input type="hidden" name="action" value="intake_upload" />
                                <label class="flex cursor-pointer flex-col items-center rounded-xl border-2 border-dashed border-[var(--border)] bg-[var(--surface2)] px-4 py-8 text-center transition hover:border-[var(--accent)]">
                                    <span class="text-2xl">📷</span>
                                    <span class="mt-2 text-[13px] font-semibold text-[var(--muted)]">Choose intake photo</span>
                                    <input type="file" name="intake_snap" accept=".jpg,.jpeg,.png,.gif,.webp" class="sr-only" @change="onIntakeChange" />
                                </label>
                                <p class="text-center text-[12px] text-emerald-400">{{ intakeFileName }}</p>
                                <button type="submit" class="w-full rounded-xl bg-violet-600 py-2.5 text-[13px] font-bold text-white">Upload</button>
                            </form>
                        </div>
                    </section>

                    <section class="overflow-hidden rounded-2xl border border-[var(--border)] bg-[var(--surface)] shadow-sm">
                        <div class="flex items-center gap-3 border-b border-[var(--border)] px-5 py-4">
                            <span class="text-lg" aria-hidden="true">📷</span>
                            <div>
                                <h2 class="text-[14px] font-bold text-[var(--text)]">Upload photo / PDF</h2>
                                <p class="text-[11px] text-[var(--muted)]">Max 5MB</p>
                            </div>
                        </div>
                        <div class="p-5">
                            <form enctype="multipart/form-data" class="space-y-4" @submit.prevent="postJobForm($event.target)">
                                <input type="hidden" name="_token" :value="csrfToken" />
                                <input type="hidden" name="action" value="upload_photo" />
                                <div
                                    id="uploadZone"
                                    role="button"
                                    tabindex="0"
                                    class="cursor-pointer rounded-xl border-2 border-dashed border-[var(--border)] bg-[var(--surface2)] px-4 py-8 text-center transition hover:border-[var(--accent)]"
                                    :class="uploadZoneDrag ? 'border-violet-400/50' : ''"
                                    @click="photoInputRef?.click()"
                                    @keydown.enter.prevent="photoInputRef?.click()"
                                    @keydown.space.prevent="photoInputRef?.click()"
                                    @dragover.prevent="uploadZoneDrag = true"
                                    @dragleave.prevent="uploadZoneDrag = false"
                                    @drop.prevent="onPhotoDrop($event)"
                                >
                                    <span class="text-2xl">📁</span>
                                    <p class="mt-2 text-[13px] font-semibold text-[var(--muted)]">Click or drag file</p>
                                    <p id="uploadFilename" class="mt-2 text-[12px] font-semibold text-emerald-400">{{ uploadFilename }}</p>
                                </div>
                                <input
                                    id="photoInput"
                                    ref="photoInputRef"
                                    type="file"
                                    name="photo"
                                    accept=".jpg,.jpeg,.png,.gif,.webp,.pdf"
                                    class="hidden"
                                    @change="onPhotoInputChange"
                                />
                                <div>
                                    <label class="mb-1 block text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Caption (optional)</label>
                                    <input type="text" name="caption" class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px]" />
                                </div>
                                <button type="submit" class="w-full rounded-xl bg-violet-600 py-2.5 text-[13px] font-bold text-white">Upload</button>
                            </form>

                            <div v-if="photos.length" class="mt-6 border-t border-[var(--border)] pt-4">
                                <div class="mb-3 text-[11px] font-bold uppercase tracking-wide text-[var(--muted)]">Uploaded ({{ photos.length }})</div>
                                <div class="grid grid-cols-2 gap-2">
                                    <div v-for="(p, pi) in photos" :key="pi" class="overflow-hidden rounded-lg border border-[var(--border)]">
                                        <template v-if="['jpg', 'jpeg', 'png', 'gif', 'webp'].includes(String(p.file_path || '').split('.').pop()?.toLowerCase() || '')">
                                            <a :href="assetUrl(p.file_path)" target="_blank">
                                                <img :src="assetUrl(p.file_path)" alt="" class="h-20 w-full object-cover" />
                                            </a>
                                        </template>
                                        <a v-else :href="assetUrl(p.file_path)" target="_blank" class="flex h-20 items-center justify-center bg-red-500/10 text-2xl">📄</a>
                                        <div v-if="p.caption" class="px-2 py-1 text-[10px] text-[var(--muted)]">{{ p.caption }}</div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </section>

                    <section id="notes" class="overflow-hidden rounded-2xl border border-[var(--border)] bg-[var(--surface)] shadow-sm">
                        <div class="flex items-center gap-3 border-b border-[var(--border)] px-5 py-4">
                            <span class="text-lg" aria-hidden="true">📌</span>
                            <div>
                                <h2 class="text-[14px] font-bold text-[var(--text)]">Smart notes</h2>
                                <p class="text-[11px] text-[var(--muted)]">By category</p>
                            </div>
                        </div>
                        <div class="p-5">
                            <div class="flex flex-wrap gap-2">
                                <button
                                    v-for="row in noteTypeButtons"
                                    :key="row.t"
                                    type="button"
                                    class="rounded-lg border px-3 py-1.5 text-[11px] font-semibold transition"
                                    :class="smartNoteType === row.t ? 'border-[var(--accent)] bg-[var(--accent)]/15 text-[var(--accent)]' : 'border-[var(--border)] bg-[var(--surface2)] text-[var(--muted)]'"
                                    @click="smartNoteType = row.t"
                                >
                                    {{ row.label }}
                                </button>
                            </div>
                            <textarea
                                v-model="smartNoteText"
                                rows="3"
                                class="mt-3 w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)] outline-none focus:border-[var(--accent)] focus:ring-2 focus:ring-[var(--accent-bg)]"
                                placeholder="Add a note…"
                            />
                            <div class="mt-3 flex flex-wrap gap-2">
                                <button
                                    type="button"
                                    class="min-h-[40px] rounded-xl bg-gradient-to-r from-violet-600 to-[var(--accent)] px-4 py-2 text-[12px] font-bold text-white disabled:opacity-50"
                                    :disabled="smartNoteBusy"
                                    @click="saveSmartNote()"
                                >
                                    Save note
                                </button>
                                <button
                                    type="button"
                                    class="inline-flex min-h-[40px] items-center justify-center gap-2 rounded-xl border border-[var(--border)] px-4 py-2 text-[12px] font-semibold text-[var(--text)] disabled:opacity-50"
                                    :disabled="aiBusy"
                                    @click="aiSuggest()"
                                >
                                    <FlowosJobIcon name="sparkles" icon-class="h-4 w-4 text-[var(--muted)]" /> AI suggest
                                </button>
                            </div>
                            <div v-show="smartNoteErr" class="mt-2 rounded-lg border border-red-500/30 bg-red-500/10 px-3 py-2 text-[12px] text-red-100" role="alert">
                                {{ smartNoteErr }}
                            </div>
                            <div v-show="aiSuggestErr" class="mt-2 rounded-lg border border-amber-500/25 bg-amber-500/10 px-3 py-2 text-[12px] text-amber-100" role="status">
                                {{ aiSuggestErr }}
                            </div>
                            <div class="flowos-timeline-list flowos-timeline-list--scroll flowos-timeline-list--inset mt-4 max-h-72">
                                <SmartNoteItem
                                    v-for="jn in notesLocal"
                                    :key="jn.id"
                                    :jn="jn"
                                    :resolving-id="resolvingNoteId"
                                    @resolve="resolveNote"
                                />
                                <div v-if="!notesLocal.length" class="px-4 py-8 text-center text-[13px] text-[var(--muted)]" data-empty-notes>No smart notes yet.</div>
                            </div>
                        </div>
                    </section>
                </div>

                <div class="space-y-6">
                    <section class="overflow-hidden rounded-2xl border border-[var(--border)] bg-[var(--surface)] shadow-sm">
                        <div class="flex items-center gap-3 border-b border-[var(--border)] px-5 py-4">
                            <span class="flex h-9 w-9 items-center justify-center text-[var(--muted)]" aria-hidden="true"><FlowosJobIcon name="pen-line" /></span>
                            <div>
                                <h2 class="text-[14px] font-bold text-[var(--text)]">Timeline note</h2>
                                <p class="text-[11px] text-[var(--muted)]">Visible to admin</p>
                            </div>
                        </div>
                        <div class="p-5">
                            <form class="space-y-3" @submit.prevent="postJobForm($event.target)">
                                <input type="hidden" name="_token" :value="csrfToken" />
                                <input type="hidden" name="action" value="add_note" />
                                <textarea name="note" required rows="3" class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px]" placeholder="What happened?" />
                                <button type="submit" class="w-full rounded-xl bg-zinc-700 py-2.5 text-[13px] font-bold text-white">Add to timeline</button>
                            </form>
                        </div>
                    </section>

                    <section class="overflow-hidden rounded-2xl border border-[var(--border)] bg-[var(--surface)] shadow-sm">
                        <div class="flex items-center gap-3 border-b border-[var(--border)] px-5 py-4">
                            <span class="flex h-9 w-9 items-center justify-center text-[var(--muted)]" aria-hidden="true"><FlowosJobIcon name="clipboard" /></span>
                            <div>
                                <h2 class="text-[14px] font-bold text-[var(--text)]">Timeline</h2>
                                <p class="text-[11px] text-[var(--muted)]">{{ timeline.length }} entries</p>
                            </div>
                        </div>
                        <div class="p-4">
                            <p v-if="!timeline.length" class="text-center text-[13px] text-[var(--muted)]">No timeline entries yet.</p>
                            <div v-else class="flowos-timeline-list">
                                <div v-for="(tl, ti) in timeline" :key="ti" class="flowos-timeline-entry flowos-timeline-entry--row">
                                    <div
                                        class="flowos-timeline-entry__icon flex h-8 w-8 shrink-0 items-center justify-center rounded-full border bg-[var(--surface2)] text-[var(--muted)]"
                                        :class="tlEntryUi(tl).ring"
                                    >
                                        <FlowosJobIcon :name="tlEntryUi(tl).icon" icon-class="h-4 w-4" />
                                    </div>
                                    <div class="flowos-timeline-entry__body">
                                        <div class="flowos-timeline-entry__text flowos-timeline-entry__text--primary whitespace-pre-wrap leading-relaxed">{{ tl.update_text }}</div>
                                        <template v-if="tl.file_path">
                                            <a
                                                v-if="['jpg', 'jpeg', 'png', 'gif', 'webp'].includes(String(tl.file_path).split('.').pop()?.toLowerCase() || '')"
                                                :href="assetUrl(tl.file_path)"
                                                target="_blank"
                                                class="mt-2 block overflow-hidden rounded-lg border border-[var(--border)]"
                                            >
                                                <img :src="assetUrl(tl.file_path)" alt="" class="max-h-40 w-full object-cover" />
                                            </a>
                                            <a v-else :href="assetUrl(tl.file_path)" target="_blank" class="mt-2 inline-block text-[12px] font-semibold text-[var(--accent)]">View file</a>
                                        </template>
                                        <div class="flowos-timeline-entry__meta mt-2 flex flex-wrap gap-2 text-[11px]">
                                            <span>{{ tl.emp_name ?? '—' }}</span>
                                            <span>·</span>
                                            <span>{{ fmtTimeline(tl.created_at) }}</span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </section>
                </div>
            </div>
        </div>
    </AppShell>
</template>
