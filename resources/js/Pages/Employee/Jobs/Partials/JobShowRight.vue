<script setup>
import { Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';

const props = defineProps({
    job: { type: Object, required: true },
    viewStoreUrl: { type: String, required: true },
    canEdit: { type: Boolean, default: false },
    role: { type: String, default: '' },
    crmCustomerUrl: { type: String, default: '' },
    crmCustomerShowUrl: { type: String, default: '' },
    customerStats: { type: Object, default: () => ({}) },
    employeesForAssign: { type: Array, default: () => [] },
    workloadByEmp: { type: Object, default: () => ({}) },
    hasIntake: { type: Boolean, default: false },
    showIntakeBlock: { type: Boolean, default: false },
    showCredential: { type: Boolean, default: false },
    credentialRevealUrl: { type: String, default: '' },
    stLower: { type: String, default: '' },
    canAiFinalSummary: { type: Boolean, default: false },
    aiFinalDescription: { type: String, default: '' },
    showAiGenerate: { type: Boolean, default: false },
    showAiRegenerate: { type: Boolean, default: false },
    aiRegenUsed: { type: Boolean, default: false },
    flowchatHref: { type: String, default: '' },
    employeeEditUrl: { type: String, default: '' },
    newJobUrl: { type: String, default: '' },
    createInvoiceUrl: { type: String, default: '' },
    waNumber: { type: String, default: '' },
    shareUrl: { type: String, default: '' },
    primaryInvoice: { type: Object, default: null },
    csrfToken: { type: String, default: '' },
    aiFinalSummaryUrl: { type: String, default: '' },
});

const emit = defineEmits(['scroll-chat']);

const credLoading = ref(false);
const credShown = ref(false);
const credUser = ref('');
const credPass = ref('');
const aiLoading = ref(false);
const aiErr = ref('');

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

function copyCred(t) {
    if (!t || t === '—' || t === '(empty)') {
        return;
    }
    navigator.clipboard.writeText(t);
}

async function revealCred() {
    if (!props.credentialRevealUrl) {
        return;
    }
    credLoading.value = true;
    try {
        const r = await fetch(props.credentialRevealUrl, {
            credentials: 'same-origin',
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        });
        const d = await r.json();
        if (d.error) {
            alert(d.error);
            return;
        }
        credUser.value = d.username ?? '—';
        credPass.value = d.password ?? '(empty)';
        credShown.value = true;
    } catch {
        alert('Could not load credentials.');
    } finally {
        credLoading.value = false;
    }
}

async function postAi(regen) {
    if (!props.aiFinalSummaryUrl) {
        return;
    }
    aiLoading.value = true;
    aiErr.value = '';
    try {
        const r = await fetch(props.aiFinalSummaryUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-CSRF-TOKEN': props.csrfToken,
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: JSON.stringify({ regenerate: !!regen }),
        });
        const d = await r.json();
        if (d.description) {
            router.reload({ preserveScroll: true });
            return;
        }
        aiErr.value = d.error || 'Could not generate summary.';
    } catch {
        aiErr.value = 'Request failed.';
    } finally {
        aiLoading.value = false;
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

function customerNameHref() {
    return props.crmCustomerShowUrl || props.crmCustomerUrl || '';
}

function etaLocalInput(iso) {
    if (!iso) {
        return '';
    }
    return String(iso).replace(' ', 'T').slice(0, 16);
}
</script>

<template>
    <div class="space-y-6">
        <div v-if="canEdit" class="rounded-2xl border border-[var(--border)] bg-[var(--surface)] p-5">
            <h2 class="text-[13px] font-bold text-[var(--text)]">Device &amp; ETA</h2>
            <form class="mt-3 space-y-3" @submit.prevent="postForm($event.target)">
                <input type="hidden" name="_token" :value="csrfToken" />
                <input type="hidden" name="action" value="save_job_sheet_meta" />
                <input
                    type="text"
                    name="device_serial"
                    :value="job.device_serial ?? ''"
                    placeholder="Serial"
                    class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2 text-[13px]"
                />
                <input
                    type="text"
                    name="device_model"
                    :value="job.device_model ?? ''"
                    placeholder="Model"
                    class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2 text-[13px]"
                />
                <input
                    type="text"
                    name="device_specs"
                    :value="job.device_specs ?? ''"
                    placeholder="Specs"
                    class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2 text-[13px]"
                />
                <input
                    type="datetime-local"
                    name="eta_datetime"
                    :value="etaLocalInput(job.eta_datetime)"
                    class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2 text-[13px]"
                />
                <button type="submit" class="w-full rounded-lg bg-emerald-600 py-2 text-[12px] font-bold text-white">Save</button>
            </form>
        </div>
        <div
            v-else-if="job.device_serial || job.device_model || job.eta_datetime"
            class="rounded-2xl border border-[var(--border)] bg-[var(--surface)] p-5 text-[13px] text-[var(--muted)]"
        >
            <div v-if="job.device_model"><strong class="text-[var(--text)]">Model</strong> · {{ job.device_model }}</div>
            <div v-if="job.device_serial"><strong class="text-[var(--text)]">Serial</strong> · {{ job.device_serial }}</div>
            <div v-if="job.eta_datetime"><strong class="text-[var(--text)]">ETA</strong> · {{ fmtEta(job.eta_datetime) }}</div>
        </div>

        <div class="rounded-2xl border border-violet-500/25 bg-[var(--surface)] p-5">
            <h2 class="text-[13px] font-bold text-[var(--text)]">Intake snap</h2>
            <a v-if="hasIntake" :href="assetUrl(job.intake_snap_path)" target="_blank" class="mt-2 block overflow-hidden rounded-lg border border-[var(--border)]">
                <img :src="assetUrl(job.intake_snap_path)" alt="Intake" class="max-h-48 w-full object-cover" />
            </a>
            <template v-else-if="showIntakeBlock">
                <form class="mt-3 space-y-2" enctype="multipart/form-data" @submit.prevent="postForm($event.target)">
                    <input type="hidden" name="_token" :value="csrfToken" />
                    <input type="hidden" name="action" value="intake_upload" />
                    <input type="file" name="intake_snap" accept=".jpg,.jpeg,.png,.gif,.webp" required class="w-full text-[12px]" />
                    <button type="submit" class="w-full rounded-lg bg-violet-600 py-2 text-[12px] font-bold text-white">Upload</button>
                </form>
                <form class="mt-2" @submit.prevent="postForm($event.target)">
                    <input type="hidden" name="_token" :value="csrfToken" />
                    <input type="hidden" name="action" value="intake_skip" />
                    <input type="text" name="skip_reason" placeholder="Skip reason" class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-2 py-1.5 text-[12px]" />
                    <button type="submit" class="mt-2 text-[12px] text-[var(--muted)] underline">Skip for now</button>
                </form>
            </template>
            <p v-else class="mt-2 text-[12px] text-[var(--muted)]">—</p>
        </div>

        <div v-if="showCredential" class="rounded-2xl border border-violet-500/25 bg-[var(--surface)] p-5">
            <h2 class="text-[13px] font-bold text-[var(--text)]">Credentials</h2>
            <div v-show="credShown" class="mt-3 space-y-2 rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-3 text-[13px]">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <span class="text-[11px] font-semibold uppercase text-[var(--muted)]">Username</span>
                    <span
                        class="max-w-[220px] cursor-pointer break-all font-mono text-[var(--text)]"
                        title="Click to copy"
                        @click="copyCred(credUser)"
                        >{{ credUser }}</span
                    >
                </div>
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <span class="text-[11px] font-semibold uppercase text-[var(--muted)]">Password</span>
                    <span
                        class="max-w-[220px] cursor-pointer break-all font-mono text-[var(--text)]"
                        title="Click to copy"
                        @click="copyCred(credPass)"
                        >{{ credPass }}</span
                    >
                </div>
                <p class="text-[10px] text-[var(--muted)]">Click a value to copy. View is logged.</p>
            </div>
            <button
                v-if="credentialRevealUrl"
                v-show="!credShown"
                type="button"
                class="mt-3 inline-flex items-center gap-2 rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2 text-[12px] font-semibold text-[var(--muted)] hover:border-violet-500/40 hover:text-violet-200 disabled:opacity-50"
                :disabled="credLoading"
                @click="revealCred()"
            >
                <span v-show="credLoading" class="inline-block h-3 w-3 animate-spin rounded-full border-2 border-[var(--border)] border-t-violet-400" />
                <span>{{ credLoading ? 'Loading…' : 'Reveal' }}</span>
            </button>
            <form v-show="!credShown" class="mt-3 space-y-2" @submit.prevent="postForm($event.target)">
                <input type="hidden" name="_token" :value="csrfToken" />
                <input type="hidden" name="action" value="credential_save" />
                <input
                    type="text"
                    name="customer_username"
                    :value="job.customer_username ?? ''"
                    autocomplete="off"
                    class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2 text-[13px]"
                    placeholder="Username"
                />
                <input
                    type="password"
                    name="customer_password"
                    autocomplete="new-password"
                    class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2 text-[13px]"
                    placeholder="Password (leave blank to keep)"
                />
                <button type="submit" class="w-full rounded-lg bg-emerald-600 py-2 text-[12px] font-bold text-white">Save credentials</button>
            </form>
        </div>

        <div class="rounded-2xl border border-[var(--border)] bg-[var(--surface)] p-5">
            <h2 class="text-[13px] font-bold text-[var(--text)]">Customer</h2>
            <p class="mt-2 font-semibold text-[var(--text)]">
                <Link v-if="job.customer_id && customerNameHref()" :href="customerNameHref()" class="text-[var(--accent)] no-underline">{{ job.customer_name }}</Link>
                <template v-else>{{ job.customer_name }}</template>
            </p>
            <p v-if="job.mobile" class="mt-1">
                <a :href="`tel:${job.mobile}`" class="font-semibold text-[var(--accent)] no-underline">{{ job.mobile }}</a>
            </p>
            <p class="mt-2 text-[12px] text-[var(--muted)]">
                {{ customerStats.segment ?? '—' }} · {{ Number(customerStats.count ?? 0) }} jobs
                <template v-if="customerStats.last_at"> · Last {{ fmtDay(customerStats.last_at) }}</template>
            </p>
        </div>

        <div class="space-y-3 rounded-2xl border border-[var(--border)] bg-[var(--surface)] p-5 text-[13px]">
            <h2 class="text-[13px] font-bold text-[var(--text)]">Job details</h2>
            <div class="flex justify-between gap-2 text-[var(--muted)]">
                <span>Division</span><span class="text-[var(--text)]">{{ job.division_name ?? '—' }} ({{ job.short_code }})</span>
            </div>
            <div class="flex justify-between gap-2 text-[var(--muted)]">
                <span>Assigned</span>
                <span class="text-right text-[var(--text)]">
                    <form
                        v-if="role === 'admin' && employeesForAssign.length"
                        class="flex flex-wrap items-center justify-end gap-2"
                        @submit.prevent="postForm($event.target)"
                    >
                        <input type="hidden" name="_token" :value="csrfToken" />
                        <input type="hidden" name="action" value="assign_technician" />
                        <select name="assigned_to" class="max-w-[200px] rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-2 py-1 text-[12px]">
                            <option value="0">Unassigned</option>
                            <option v-for="em in employeesForAssign" :key="em.id" :value="em.id" :selected="Number(job.assigned_to ?? 0) === Number(em.id)">
                                {{ em.name }} ({{ Number(workloadByEmp[em.id] ?? 0) }} active)
                            </option>
                        </select>
                        <button type="submit" class="rounded-lg bg-emerald-600 px-2 py-1 text-[11px] font-bold text-white">Save</button>
                    </form>
                    <template v-else>{{ job.assigned_name ?? 'Unassigned' }}</template>
                </span>
            </div>
            <div class="flex justify-between gap-2 text-[var(--muted)]">
                <span>Created by</span><span class="text-[var(--text)]">{{ job.created_by_name ?? '—' }}</span>
            </div>
            <p v-if="job.description" class="whitespace-pre-wrap text-[12px] text-[var(--muted)]">{{ job.description }}</p>
        </div>

        <div
            v-if="['completed', 'delivered'].includes(stLower) && canAiFinalSummary"
            class="rounded-2xl border border-violet-500/30 bg-gradient-to-br from-violet-500/10 to-sky-500/10 p-5"
        >
            <div class="flex flex-wrap items-center gap-2">
                <h2 class="text-[13px] font-bold text-[var(--text)]">AI job summary</h2>
                <span class="rounded-full border border-violet-500/30 bg-violet-500/10 px-2 py-0.5 text-[9px] font-bold uppercase tracking-wide text-violet-200">From timeline</span>
            </div>
            <p v-if="aiFinalDescription" id="aiFinalDescText" class="mt-2 whitespace-pre-wrap text-[13px] text-[var(--text)]">{{ aiFinalDescription }}</p>
            <p v-else class="mt-2 text-[12px] text-[var(--muted)]">Generate a short professional narrative from the job timeline (notes, status updates, on-hold reasons).</p>
            <div v-show="aiErr" class="mt-3 rounded-lg border border-red-500/30 bg-red-500/10 px-3 py-2 text-[12px] text-red-100" role="alert">{{ aiErr }}</div>
            <button
                v-if="showAiGenerate"
                type="button"
                class="mt-3 inline-flex rounded-xl border border-violet-500/40 bg-violet-500/15 px-4 py-2 text-[12px] font-bold text-violet-100 hover:bg-violet-500/25 disabled:opacity-50"
                :disabled="aiLoading"
                @click="postAi(false)"
            >
                {{ aiLoading ? 'Generating…' : 'Generate AI summary' }}
            </button>
            <button
                v-if="showAiRegenerate"
                type="button"
                class="mt-3 inline-flex rounded-xl border border-[var(--border)] bg-[var(--surface2)] px-4 py-2 text-[12px] font-semibold text-[var(--muted)] hover:border-violet-500/35 hover:text-violet-200 disabled:opacity-50"
                :disabled="aiLoading"
                @click="postAi(true)"
            >
                {{ aiLoading ? 'Generating…' : 'Regenerate once' }}
            </button>
            <p v-if="showAiRegenerate" class="mt-2 text-[11px] text-[var(--muted)]">You can regenerate one time while the job is Completed. After delivery, the summary stays locked.</p>
            <p v-if="!showAiGenerate && !showAiRegenerate && aiFinalDescription && (stLower === 'delivered' || aiRegenUsed)" class="mt-2 text-[11px] text-[var(--muted)]">
                <template v-if="stLower === 'delivered'">Summary is saved for this delivered job.</template>
                <template v-else>Regeneration has already been used for this job.</template>
            </p>
        </div>

        <div class="rounded-2xl border border-[var(--border)] bg-[var(--surface)] p-5">
            <h2 class="text-[13px] font-bold text-[var(--text)]">Quick actions</h2>
            <div class="mt-3 flex flex-wrap gap-2">
                <button type="button" class="rounded-lg border border-[var(--border)] px-3 py-2 text-[12px] font-semibold text-[var(--text)]" @click="emit('scroll-chat')">FlowChat</button>
                <a :href="flowchatHref" class="rounded-lg border border-[var(--border)] px-3 py-2 text-[12px] font-semibold text-[var(--muted)] no-underline">Open in tab</a>
                <template v-if="role === 'employee'">
                    <Link :href="employeeEditUrl" class="rounded-lg border border-[var(--border)] px-3 py-2 text-[12px] font-semibold text-[var(--text)] no-underline">Edit</Link>
                    <Link :href="newJobUrl" class="rounded-lg border border-[var(--border)] px-3 py-2 text-[12px] font-semibold text-[var(--text)] no-underline">New job</Link>
                </template>
                <Link :href="createInvoiceUrl" class="rounded-lg border border-emerald-500/35 bg-emerald-500/10 px-3 py-2 text-[12px] font-semibold text-emerald-100 no-underline">Create invoice / quote</Link>
            </div>
        </div>
    </div>
</template>
