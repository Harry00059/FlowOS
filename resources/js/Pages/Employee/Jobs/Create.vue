<script setup>
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { useDebounceFn } from '@vueuse/core';
import { computed, nextTick, onMounted, ref, watch } from 'vue';
import AppShell from '../../../Layouts/AppShell.vue';

const page = usePage();

const props = defineProps({
    hasJobsTable: { type: Boolean, default: true },
    showFlowModal: { type: Boolean, default: false },
    flowModalJobId: { type: Number, default: 0 },
    flowType: { type: String, default: '' },
    /** Pre-built modal links from controller: [{ href, label, emoji }] */
    flowModalActions: { type: Array, default: () => [] },
    flowModalSkipUrl: { type: String, default: '' },
    jobsStoreUrl: { type: String, required: true },
    employeeDashboardUrl: { type: String, default: '' },
    employeeJobsIndexUrl: { type: String, required: true },
    employeeJobsCreateUrl: { type: String, required: true },
    newCustomerUrl: { type: String, default: '' },
    formOnStepTwo: { type: Boolean, default: false },
    assignVal: { type: Number, default: 0 },
    lockedCustomer: { type: Boolean, default: false },
    preCustomer: { type: Object, default: null },
    initialCustomerId: { type: Number, default: 0 },
    initialCustomerName: { type: String, default: '' },
    initialCustomerSub: { type: String, default: '' },
    customerPicked: { type: Boolean, default: false },
    initialPriority: { type: String, default: 'normal' },
    canUseVoice: { type: Boolean, default: false },
    customerSearchUrl: { type: String, default: '' },
    voiceTranscribeUrl: { type: String, default: '' },
    aiJobDescriptionUrl: { type: String, default: '' },
    scrollAi: { type: Boolean, default: false },
    divisions: { type: Array, default: () => [] },
    serviceTypes: { type: Array, default: () => [] },
    pfService: { type: String, default: '' },
    pfDesc: { type: String, default: '' },
    pfPurchase: { type: String, default: '' },
    pfTotal: { type: String, default: '' },
    pfPayment: { type: String, default: 'pending' },
    pfAdvanceStr: { type: String, default: '' },
    selDiv: { type: [Number, String], default: 0 },
    errors: { type: Array, default: () => [] },
});

const step = ref(props.formOnStepTwo ? 2 : 1);
const accordionOpen = ref(false);
const voiceRecording = ref(false);
const aiBusy = ref(false);
const customerQuery = ref('');
const customerResults = ref([]);
const customerOpen = ref(false);
const customerLoading = ref(false);
const customerId = ref(props.initialCustomerId);
const customerName = ref(props.initialCustomerName);
const customerSub = ref(props.initialCustomerSub);
const customerPicked = ref(props.customerPicked);
const priority = ref(props.initialPriority);
const description = ref(props.pfDesc);

const purchaseCostRef = ref(null);
const totalAmountRef = ref(null);
const advancePaidRef = ref(null);
const previewCost = ref('₹0');
const previewTotal = ref('₹0');
const previewAdvance = ref('₹0');
const previewMargin = ref('₹0');
const marginWarn = ref(false);
const marginNegative = ref(false);
const jobFormRef = ref(null);
const aiStatusText = ref('');
const aiStatusClass = ref('mt-2 hidden rounded-lg px-3 py-2 text-[11px]');
const voiceStatusText = ref('');
const voiceStatusClass = ref('mt-2 hidden rounded-lg px-3 py-2 text-[11px]');

let mediaRecorder = null;
let audioChunks = [];

const csrfToken = computed(() => String(page.props.csrf_token || ''));

const stepperWidth = computed(() => (step.value === 2 ? 100 : 50));

const debouncedSearch = useDebounceFn(runCustomerSearch, 280);

watch(customerQuery, () => {
    debouncedSearch();
});

function fmtInr(n) {
    const x = Number(n) || 0;
    return `₹${x.toLocaleString('en-IN')}`;
}

function calcMargin() {
    const cost = parseFloat(purchaseCostRef.value?.value) || 0;
    const total = parseFloat(totalAmountRef.value?.value) || 0;
    const adv = parseFloat(advancePaidRef.value?.value) || 0;
    const margin = total - cost;
    previewCost.value = fmtInr(cost);
    previewTotal.value = fmtInr(total);
    previewAdvance.value = fmtInr(adv);
    previewMargin.value = fmtInr(margin);
    marginNegative.value = margin < 0;
    marginWarn.value = margin < 0 && total > 0;
}

async function runCustomerSearch() {
    const q = customerQuery.value.trim();
    if (q.length < 2) {
        customerResults.value = [];
        customerOpen.value = false;
        return;
    }
    if (!props.customerSearchUrl) {
        return;
    }
    customerLoading.value = true;
    try {
        const u = new URL(props.customerSearchUrl, window.location.origin);
        u.searchParams.set('q', q);
        const r = await fetch(u.toString(), {
            credentials: 'same-origin',
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        });
        const data = await r.json().catch(() => ({}));
        let rows = [];
        if (data && data.success === true && Array.isArray(data.data)) {
            rows = data.data;
        } else if (Array.isArray(data)) {
            rows = data;
        }
        customerResults.value = rows;
        customerOpen.value = rows.length > 0;
    } catch {
        customerResults.value = [];
        customerOpen.value = false;
    } finally {
        customerLoading.value = false;
    }
}

function pickCustomer(row) {
    customerId.value = row.id;
    customerName.value = row.name || '';
    const mob = row.mobile || '';
    const ar = row.area || '';
    customerSub.value = [mob, ar].filter(Boolean).join(' · ');
    customerPicked.value = true;
    customerOpen.value = false;
    customerQuery.value = '';
}

function clearCustomer() {
    customerId.value = 0;
    customerPicked.value = false;
    customerName.value = '';
    customerSub.value = '';
}

function validateStep1() {
    const cust = customerPicked.value ? customerId.value : 0;
    const divId = parseInt(document.getElementById('divisionSelect')?.value || '0', 10) || 0;
    const svc = (document.getElementById('serviceType')?.value || '').trim();
    const errs = [];
    if (cust <= 0) {
        errs.push('Please select a customer.');
    }
    if (divId <= 0) {
        errs.push('Please select a division.');
    }
    if (!svc) {
        errs.push('Please enter a service type.');
    }
    return errs;
}

function goNext() {
    const errs = validateStep1();
    if (errs.length) {
        alert(errs.join('\n'));
        return;
    }
    step.value = 2;
    nextTick(() => {
        document.getElementById('jobStepper')?.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        calcMargin();
    });
}

function goBack() {
    step.value = 1;
    nextTick(() => document.getElementById('jobStepper')?.scrollIntoView({ behavior: 'smooth', block: 'nearest' }));
}

function toggleAccordion() {
    accordionOpen.value = !accordionOpen.value;
}

function submitJob() {
    if (step.value !== 2) {
        return;
    }
    const form = jobFormRef.value;
    if (!form) {
        return;
    }
    router.post(props.jobsStoreUrl, new FormData(form), {
        forceFormData: true,
    });
}

function onFormSubmit(e) {
    e.preventDefault();
    if (step.value === 2) {
        submitJob();
    }
}

async function runAiFill() {
    const serviceType = (document.getElementById('serviceType')?.value || '').trim();
    const textarea = document.getElementById('jobDescription');
    if (!serviceType) {
        aiStatusText.value = 'Please enter a Service Type first.';
        aiStatusClass.value = 'mt-2 rounded-lg border border-red-500/30 bg-red-500/10 px-3 py-2 text-[11px] text-red-200';
        return;
    }
    aiBusy.value = true;
    aiStatusText.value = '';
    const divSelect = document.getElementById('divisionSelect');
    const divText = divSelect ? divSelect.options[divSelect.selectedIndex]?.text || '' : '';
    let divCode = 'GC';
    if (divText.includes('CP')) {
        divCode = 'CP';
    } else if (divText.includes('DC')) {
        divCode = 'DC';
    } else if (divText.includes('AU')) {
        divCode = 'AU';
    }
    try {
        const r = await fetch(props.aiJobDescriptionUrl, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-CSRF-TOKEN': csrfToken.value,
                'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
            body: JSON.stringify({ service_type: serviceType, division: divCode, area: '' }),
        });
        const raw = await r.text();
        let data;
        try {
            data = JSON.parse(raw);
        } catch {
            throw new Error('Invalid server response.');
        }
        if (!r.ok) {
            throw new Error(data.message || data.error || 'AI request failed');
        }
        const inner = data.success ? data.data || {} : data;
        if (inner.description && textarea) {
            textarea.value = '';
            const text = inner.description;
            let i = 0;
            const interval = setInterval(() => {
                textarea.value += text[i];
                i += 1;
                if (i >= text.length) {
                    clearInterval(interval);
                }
            }, 12);
        }
        aiStatusText.value = 'AI description generated. Edit if needed.';
        aiStatusClass.value = 'mt-2 rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-3 py-2 text-[11px] text-emerald-200';
    } catch (err) {
        aiStatusText.value = `AI failed: ${err.message || 'Unknown error'}`;
        aiStatusClass.value = 'mt-2 rounded-lg border border-red-500/30 bg-red-500/10 px-3 py-2 text-[11px] text-red-200';
    } finally {
        aiBusy.value = false;
    }
}

async function toggleVoice() {
    if (!props.canUseVoice || !props.voiceTranscribeUrl) {
        return;
    }
    const textarea = document.getElementById('jobDescription');
    if (mediaRecorder && mediaRecorder.state === 'recording') {
        mediaRecorder.stop();
        return;
    }
    try {
        const stream = await navigator.mediaDevices.getUserMedia({ audio: true });
        mediaRecorder = new MediaRecorder(stream);
        audioChunks = [];
        mediaRecorder.ondataavailable = (e) => {
            if (e.data.size > 0) {
                audioChunks.push(e.data);
            }
        };
        mediaRecorder.onstop = async () => {
            stream.getTracks().forEach((t) => t.stop());
            voiceRecording.value = false;
            if (audioChunks.length === 0) {
                voiceStatusText.value = 'No audio recorded.';
                voiceStatusClass.value = 'mt-2 rounded-lg border border-red-500/30 bg-red-500/10 px-3 py-2 text-[11px] text-red-200';
                return;
            }
            const blob = new Blob(audioChunks, { type: 'audio/webm' });
            const fd = new FormData();
            fd.append('audio', blob, 'recording.webm');
            fd.append('_token', csrfToken.value);
            try {
                const res = await fetch(props.voiceTranscribeUrl, {
                    method: 'POST',
                    credentials: 'same-origin',
                    body: fd,
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                });
                const data = await res.json().catch(() => ({}));
                if (data.text && textarea) {
                    const existing = textarea.value.trim();
                    textarea.value = existing ? `${existing} ${data.text}` : data.text;
                }
                voiceStatusText.value = data.text ? 'Transcribed. Verify and edit.' : data.error || 'Transcription failed';
                voiceStatusClass.value = data.text
                    ? 'mt-2 rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-3 py-2 text-[11px] text-emerald-200'
                    : 'mt-2 rounded-lg border border-red-500/30 bg-red-500/10 px-3 py-2 text-[11px] text-red-200';
            } catch (e) {
                voiceStatusText.value = e.message || 'Network error';
                voiceStatusClass.value = 'mt-2 rounded-lg border border-red-500/30 bg-red-500/10 px-3 py-2 text-[11px] text-red-200';
            }
        };
        mediaRecorder.start();
        voiceRecording.value = true;
    } catch {
        voiceStatusText.value = 'Microphone access denied or not supported.';
        voiceStatusClass.value = 'mt-2 rounded-lg border border-red-500/30 bg-red-500/10 px-3 py-2 text-[11px] text-red-200';
    }
}

onMounted(() => {
    calcMargin();
    if (props.scrollAi) {
        nextTick(() => {
            document.getElementById('aiFillSection')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
        });
    }
});

const breadcrumbs = computed(() => [
    { label: 'Home', href: props.employeeDashboardUrl || undefined },
    { label: 'My jobs', href: props.employeeJobsIndexUrl },
    { label: 'New job' },
]);

const paymentModeOptions = [
    { val: 'pending', label: 'Pending' },
    { val: 'cash', label: 'Cash' },
    { val: 'gpay', label: 'GPay' },
    { val: 'gpay_sir', label: 'GPay (Sir)' },
    { val: 'neft', label: 'NEFT' },
    { val: 'n_a', label: 'N/A' },
    { val: 'credit', label: 'Credit' },
];
</script>

<template>
    <Head title="New job — SST Ventures OS" />
    <AppShell title="Create new job" :breadcrumbs="breadcrumbs">
        <div
            v-if="showFlowModal && flowModalJobId > 0"
            class="fixed inset-0 z-[100] flex items-center justify-center bg-black/60 p-5 backdrop-blur-sm"
            role="dialog"
            aria-modal="true"
            aria-labelledby="flow-modal-title"
        >
            <div class="w-full max-w-md rounded-2xl border border-[var(--border)] bg-[var(--surface)] p-7 shadow-2xl">
                <h3 id="flow-modal-title" class="text-[16px] font-bold tracking-tight text-[var(--text)]">Job created — what next?</h3>
                <p v-if="flowType === 'gc_cctv'" class="mt-2 text-[13px] leading-relaxed text-[var(--muted)]">Create a CCTV quotation or go straight to invoice.</p>
                <p v-else-if="flowType === 'cp'" class="mt-2 text-[13px] leading-relaxed text-[var(--muted)]">Create a wedding card order or another invoice.</p>
                <div class="mt-5 flex flex-col gap-2.5">
                    <template v-if="flowModalActions.length">
                        <a
                            v-for="(act, i) in flowModalActions"
                            :key="i"
                            :href="act.href"
                            class="flex items-center gap-3 rounded-xl border border-[var(--border)] bg-[var(--surface2)] px-4 py-3.5 text-[14px] font-semibold text-[var(--text)] no-underline transition hover:border-[var(--accent-border)] hover:bg-[var(--accent)]/10 hover:text-[var(--accent)]"
                        >
                            <span class="text-xl" aria-hidden="true">{{ act.emoji || '🔗' }}</span> {{ act.label }}
                        </a>
                    </template>
                </div>
                <p class="mt-5 text-center">
                    <Link v-if="flowModalSkipUrl" :href="flowModalSkipUrl" class="text-[12px] font-semibold text-[var(--muted)] no-underline hover:text-[var(--text)]">Skip — view job</Link>
                </p>
            </div>
        </div>

        <div class="space-y-6 pb-32">
            <div class="mb-2">
                <p class="text-[13px] text-[var(--muted)]">Customer, service, description — then optional finances before submit.</p>
            </div>

            <div v-if="!hasJobsTable" class="rounded-2xl border border-amber-500/30 bg-amber-500/10 px-5 py-4 text-[13px] text-amber-100" role="status">
                The <code class="rounded bg-black/20 px-1.5 py-0.5 text-[12px]">jobs</code> table is not available yet. You cannot create jobs until the database is ready.
            </div>

            <template v-else>
                <div id="jobStepper" class="rounded-2xl border border-[var(--border)] bg-[var(--surface)] p-4 shadow-sm sm:p-5" aria-label="Form progress">
                    <div class="text-[10px] font-bold uppercase tracking-wider text-[var(--muted)]">Progress</div>
                    <div class="mt-3 h-1.5 overflow-hidden rounded-full bg-[var(--surface2)]">
                        <svg class="h-1.5 w-full block rounded-full" viewBox="0 0 100 6" preserveAspectRatio="none" aria-hidden="true">
                            <defs>
                                <linearGradient id="jobStepGrad" x1="0" y1="0" x2="1" y2="0">
                                    <stop offset="0%" stop-color="#8b5cf6" />
                                    <stop offset="100%" stop-color="#f59e0b" />
                                </linearGradient>
                            </defs>
                            <rect x="0" y="0" height="6" rx="3" fill="url(#jobStepGrad)" :width="String(stepperWidth)" />
                        </svg>
                    </div>
                    <ol class="mt-4 flex list-none flex-col gap-3 sm:flex-row sm:gap-6">
                        <li class="flex min-w-0 flex-1 items-start gap-3" :class="step === 1 ? 'text-[var(--text)]' : 'text-[var(--muted)]'">
                            <span
                                class="flex h-8 w-8 shrink-0 items-center justify-center rounded-[10px] border-2 text-[13px] font-extrabold transition"
                                :class="step === 2 ? 'border-emerald-500/50 bg-gradient-to-br from-emerald-500 to-[var(--accent)] text-white' : 'border-[var(--border)] bg-[var(--surface2)] text-[var(--accent)]'"
                            >
                                1
                            </span>
                            <span class="min-w-0">
                                <span class="block text-[12px] font-bold">Job details</span>
                                <span class="mt-0.5 block text-[10px] font-medium text-[var(--muted)]">Customer, service &amp; description</span>
                            </span>
                        </li>
                        <li class="flex min-w-0 flex-1 items-start gap-3" :class="step === 2 ? 'text-[var(--text)]' : 'text-[var(--muted)]'">
                            <span
                                class="flex h-8 w-8 shrink-0 items-center justify-center rounded-[10px] border-2 text-[13px] font-extrabold transition"
                                :class="step === 2 ? 'border-[var(--accent)] bg-[var(--accent)]/15 text-[var(--accent)]' : 'border-[var(--border)] bg-[var(--surface2)]'"
                            >
                                2
                            </span>
                            <span class="min-w-0">
                                <span class="block text-[12px] font-bold">Review &amp; create</span>
                                <span class="mt-0.5 block text-[10px] font-medium text-[var(--muted)]">Optional finances, then submit</span>
                            </span>
                        </li>
                    </ol>
                </div>

                <div v-if="errors.length" class="rounded-xl border border-red-500/30 bg-red-500/10 px-4 py-3 text-[13px] text-red-200" role="alert">
                    <div v-for="(err, ei) in errors" :key="ei">{{ err }}</div>
                </div>

                <form id="jobForm" ref="jobFormRef" class="space-y-6" @submit="onFormSubmit">
                    <input type="hidden" name="_token" :value="csrfToken" />
                    <input type="hidden" name="assigned_to" :value="assignVal" />

                    <div v-show="step === 1" class="space-y-6">
                        <section class="overflow-hidden rounded-2xl border border-[var(--border)] bg-[var(--surface)] shadow-sm">
                            <div class="flex items-start gap-3 border-b border-[var(--border)] bg-gradient-to-b from-[var(--surface2)] to-[var(--surface)] px-5 py-4">
                                <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-sky-500/15 text-lg" aria-hidden="true">👤</span>
                                <div>
                                    <h2 class="text-[14px] font-extrabold tracking-tight text-[var(--text)]">Customer</h2>
                                    <p class="mt-0.5 text-[11px] text-[var(--muted)]">Who is this job for?</p>
                                </div>
                            </div>
                            <div class="px-5 py-5">
                                <template v-if="lockedCustomer && preCustomer">
                                    <input type="hidden" name="customer_id" :value="Number(preCustomer.id)" />
                                    <div class="flex items-center gap-3 rounded-xl border border-[var(--accent-border)] bg-[var(--surface2)] px-4 py-3">
                                        <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-gradient-to-br from-violet-500 to-[var(--accent)] text-[12px] font-bold text-white">
                                            {{ String(preCustomer.name || '').slice(0, 2).toUpperCase() }}
                                        </div>
                                        <div class="min-w-0 flex-1">
                                            <div class="truncate text-[13px] font-semibold text-[var(--text)]">{{ preCustomer.name }}</div>
                                            <div class="truncate text-[11px] text-[var(--muted)]">
                                                {{ preCustomer.mobile || '' }}<template v-if="preCustomer.area"> · {{ preCustomer.area }}</template>
                                            </div>
                                        </div>
                                        <Link :href="employeeJobsCreateUrl" class="shrink-0 text-[11px] font-semibold text-[var(--accent)] no-underline hover:underline">Change</Link>
                                    </div>
                                </template>
                                <template v-else>
                                    <input type="hidden" name="customer_id" :value="customerId" />
                                    <div class="relative">
                                        <label class="mb-1.5 block text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Search customer <span class="text-red-400">*</span></label>
                                        <div v-if="!customerPicked">
                                            <input
                                                v-model="customerQuery"
                                                type="search"
                                                autocomplete="off"
                                                placeholder="Type name or mobile…"
                                                class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)] outline-none placeholder:text-[var(--muted)] focus:border-[var(--accent)] focus:ring-2 focus:ring-[var(--accent-bg)]"
                                            />
                                            <div
                                                v-show="customerOpen && customerResults.length"
                                                class="absolute left-0 right-0 z-30 mt-1 max-h-56 overflow-auto rounded-xl border border-[var(--border)] bg-[var(--surface)] py-1 shadow-xl"
                                            >
                                                <button
                                                    v-for="row in customerResults"
                                                    :key="row.id"
                                                    type="button"
                                                    class="w-full border-b border-[var(--border)] px-4 py-2.5 text-left last:border-b-0 hover:bg-[var(--accent)]/10"
                                                    @click="pickCustomer(row)"
                                                >
                                                    <div class="text-[13px] font-semibold text-[var(--text)]">{{ row.name }}</div>
                                                    <div class="text-[11px] text-[var(--muted)]">{{ (row.mobile || '') + (row.area ? ' · ' + row.area : '') }}</div>
                                                </button>
                                            </div>
                                        </div>
                                        <div v-else class="flex items-center gap-3 rounded-xl border border-[var(--accent-border)] bg-[var(--surface2)] px-4 py-3">
                                            <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-gradient-to-br from-violet-500 to-[var(--accent)] text-[12px] font-bold text-white">
                                                {{ (customerName || '').slice(0, 2).toUpperCase() }}
                                            </div>
                                            <div class="min-w-0 flex-1">
                                                <div class="truncate text-[13px] font-semibold text-[var(--text)]">{{ customerName }}</div>
                                                <div class="truncate text-[11px] text-[var(--muted)]">{{ customerSub }}</div>
                                            </div>
                                            <button type="button" class="shrink-0 text-[11px] font-semibold text-[var(--accent)]" @click="clearCustomer">Change</button>
                                        </div>
                                    </div>
                                    <p class="mt-2 text-[11px] text-[var(--muted)]">
                                        No match?
                                        <Link :href="newCustomerUrl" class="font-semibold text-[var(--accent)] no-underline hover:underline">Add customer first</Link>
                                    </p>
                                </template>
                            </div>
                        </section>

                        <section class="overflow-hidden rounded-2xl border border-[var(--border)] bg-[var(--surface)] shadow-sm">
                            <div class="flex items-start gap-3 border-b border-[var(--border)] bg-gradient-to-b from-[var(--surface2)] to-[var(--surface)] px-5 py-4">
                                <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-emerald-500/15 text-lg" aria-hidden="true">🔧</span>
                                <div>
                                    <h2 class="text-[14px] font-extrabold tracking-tight text-[var(--text)]">Job basics</h2>
                                    <p class="mt-0.5 text-[11px] text-[var(--muted)]">Service type, division &amp; priority</p>
                                </div>
                            </div>
                            <div class="space-y-4 px-5 py-5">
                                <div>
                                    <label class="mb-1.5 block text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Service type <span class="text-red-400">*</span></label>
                                    <input
                                        id="serviceType"
                                        type="text"
                                        name="service_type"
                                        required
                                        :value="pfService"
                                        list="serviceList"
                                        placeholder="e.g. CCTV Installation"
                                        class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)] outline-none focus:border-[var(--accent)] focus:ring-2 focus:ring-[var(--accent-bg)]"
                                    />
                                    <datalist id="serviceList">
                                        <template v-for="(types, ti) in serviceTypes" :key="ti">
                                            <option v-for="(t, tj) in types" :key="`${ti}-${tj}`" :value="t" />
                                        </template>
                                    </datalist>
                                </div>
                                <div>
                                    <label class="mb-1.5 block text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Division <span class="text-red-400">*</span></label>
                                    <select
                                        id="divisionSelect"
                                        name="division_id"
                                        required
                                        class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)] outline-none focus:border-[var(--accent)] focus:ring-2 focus:ring-[var(--accent-bg)]"
                                    >
                                        <option value="">— Select division —</option>
                                        <option v-for="div in divisions" :key="div.id" :value="Number(div.id)" :selected="Number(selDiv) === Number(div.id)">
                                            {{ div.short_code }} — {{ div.name }}
                                        </option>
                                    </select>
                                </div>
                                <div>
                                    <label class="mb-1.5 block text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Priority</label>
                                    <input type="hidden" name="priority" id="priorityInput" :value="priority" />
                                    <div class="flex flex-wrap gap-2">
                                        <button
                                            type="button"
                                            class="min-h-[44px] flex-1 rounded-xl border-2 px-3 text-[13px] font-bold transition sm:min-w-[100px]"
                                            :class="priority === 'normal' ? 'border-[var(--accent)] bg-[var(--accent)]/15 text-[var(--accent)]' : 'border-[var(--border)] bg-[var(--surface2)] text-[var(--muted)]'"
                                            @click="priority = 'normal'"
                                        >
                                            Normal
                                        </button>
                                        <button
                                            type="button"
                                            class="min-h-[44px] flex-1 rounded-xl border-2 px-3 text-[13px] font-bold transition sm:min-w-[100px]"
                                            :class="priority === 'high' ? 'border-red-500/60 bg-red-500/15 text-red-400' : 'border-[var(--border)] bg-[var(--surface2)] text-[var(--muted)]'"
                                            @click="priority = 'high'"
                                        >
                                            High
                                        </button>
                                        <button
                                            type="button"
                                            class="min-h-[44px] flex-1 rounded-xl border-2 px-3 text-[13px] font-bold transition sm:min-w-[100px]"
                                            :class="priority === 'urgent' ? 'border-amber-500/60 bg-amber-500/15 text-amber-300' : 'border-[var(--border)] bg-[var(--surface2)] text-[var(--muted)]'"
                                            @click="priority = 'urgent'"
                                        >
                                            Urgent
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </section>

                        <section id="aiFillSection" class="overflow-hidden rounded-2xl border border-[var(--border)] bg-[var(--surface)] shadow-sm">
                            <div class="flex items-start gap-3 border-b border-[var(--border)] bg-gradient-to-b from-[var(--surface2)] to-[var(--surface)] px-5 py-4">
                                <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-violet-500/15 text-lg" aria-hidden="true">✍️</span>
                                <div>
                                    <h2 class="text-[14px] font-extrabold tracking-tight text-[var(--text)]">Description</h2>
                                    <p class="mt-0.5 text-[11px] text-[var(--muted)]">Voice (English / Tamil) or AI fill — becomes the first timeline entry.</p>
                                </div>
                            </div>
                            <div class="px-5 py-5">
                                <div class="relative">
                                    <label class="mb-1.5 block text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Description</label>
                                    <textarea
                                        id="jobDescription"
                                        v-model="description"
                                        name="description"
                                        rows="5"
                                        class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 pr-4 pb-24 text-[13px] leading-relaxed text-[var(--text)] outline-none placeholder:text-[var(--muted)] focus:border-[var(--accent)] focus:ring-2 focus:ring-[var(--accent-bg)] sm:pr-44 sm:pb-3"
                                        placeholder="Describe the job in your own words…"
                                    />
                                    <div class="absolute right-2 top-2 flex flex-col gap-2 sm:flex-row sm:items-center">
                                        <button
                                            v-if="canUseVoice"
                                            type="button"
                                            class="inline-flex min-h-[40px] items-center justify-center gap-1.5 rounded-full px-3 text-[10px] font-bold transition"
                                            :class="voiceRecording ? 'bg-red-500/30 text-white' : 'bg-emerald-500/20 text-emerald-400 hover:bg-emerald-500/30'"
                                            @click="toggleVoice()"
                                        >
                                            <span>{{ voiceRecording ? '⏹' : '🎤' }}</span>
                                            <span>{{ voiceRecording ? 'Stop' : 'Voice' }}</span>
                                        </button>
                                        <span v-else class="rounded-full bg-emerald-500/10 px-3 py-2 text-[10px] font-bold text-emerald-500/50" title="Unlocks after activity milestones">Voice (locked)</span>
                                        <button
                                            type="button"
                                            class="inline-flex min-h-[40px] items-center justify-center gap-1 rounded-full bg-gradient-to-r from-violet-500 to-[var(--accent)] px-3 text-[10px] font-bold text-white opacity-100 disabled:opacity-50"
                                            :disabled="aiBusy"
                                            @click="runAiFill()"
                                        >
                                            <span>✨</span> AI fill
                                        </button>
                                    </div>
                                </div>
                                <div v-if="aiStatusText" id="aiStatus" :class="aiStatusClass">{{ aiStatusText }}</div>
                                <div v-if="voiceStatusText" id="voiceStatus" :class="voiceStatusClass">{{ voiceStatusText }}</div>
                            </div>
                        </section>

                        <div
                            v-show="voiceRecording"
                            id="voiceRecordingBar"
                            class="fixed bottom-0 left-0 right-0 z-[90] flex items-center gap-3 bg-red-600/95 px-5 py-3.5 pb-[calc(0.875rem+env(safe-area-inset-bottom))] text-[14px] font-semibold text-white sm:left-64"
                        >
                            <span class="h-2.5 w-2.5 animate-pulse rounded-full bg-white" />
                            <span>Recording… tap Stop when done</span>
                        </div>
                    </div>

                    <div v-show="step === 2" class="space-y-6">
                        <div class="rounded-2xl border border-[var(--border)] border-l-4 border-l-[var(--accent)] bg-gradient-to-br from-[var(--surface)] to-[var(--surface2)] px-6 py-5 shadow-sm">
                            <h3 class="text-[16px] font-extrabold tracking-tight text-[var(--text)]">Step 2: Review &amp; create</h3>
                            <p class="mt-1.5 text-[12px] leading-relaxed text-[var(--muted)]">Add optional financial details, or submit to create the job.</p>
                        </div>

                        <section class="overflow-hidden rounded-2xl border border-[var(--border)] bg-[var(--surface)] shadow-sm">
                            <button
                                type="button"
                                class="flex w-full items-center justify-between border-b border-[var(--border)] px-5 py-4 text-left transition hover:bg-[var(--accent)]/5"
                                @click="toggleAccordion()"
                            >
                                <span class="text-[13px] font-bold text-[var(--text)]">Financial details (optional)</span>
                                <span class="text-[var(--muted)] transition" :class="accordionOpen ? '' : '-rotate-90'">▼</span>
                            </button>
                            <div v-show="accordionOpen" class="border-b border-[var(--border)]">
                                <div class="space-y-4 px-5 py-5">
                                    <div class="grid gap-4 sm:grid-cols-3">
                                        <div>
                                            <label class="mb-1.5 block text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Purchase cost (₹)</label>
                                            <input
                                                id="purchaseCost"
                                                ref="purchaseCostRef"
                                                type="number"
                                                name="purchase_cost"
                                                step="0.01"
                                                min="0"
                                                :value="pfPurchase"
                                                class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)]"
                                                @input="calcMargin"
                                            />
                                        </div>
                                        <div>
                                            <label class="mb-1.5 block text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Total amount (₹)</label>
                                            <input
                                                id="totalAmount"
                                                ref="totalAmountRef"
                                                type="number"
                                                name="total_amount"
                                                step="0.01"
                                                min="0"
                                                :value="pfTotal"
                                                class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)]"
                                                @input="calcMargin"
                                            />
                                        </div>
                                        <div>
                                            <label class="mb-1.5 block text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Advance paid (₹)</label>
                                            <input
                                                id="advancePaid"
                                                ref="advancePaidRef"
                                                type="number"
                                                name="advance_paid"
                                                step="0.01"
                                                min="0"
                                                :value="pfAdvanceStr"
                                                class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)]"
                                                @input="calcMargin"
                                            />
                                        </div>
                                    </div>
                                    <div class="max-w-md">
                                        <label class="mb-1.5 block text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Payment mode</label>
                                        <select name="payment_mode" class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)]">
                                            <option v-for="pm in paymentModeOptions" :key="pm.val" :value="pm.val" :selected="pfPayment === pm.val">{{ pm.label }}</option>
                                        </select>
                                    </div>
                                    <div id="marginPreview" class="grid grid-cols-2 gap-3 rounded-xl border border-[var(--border)] bg-[var(--surface2)] p-4 sm:grid-cols-4">
                                        <div class="text-center">
                                            <div class="text-[10px] uppercase tracking-wide text-[var(--muted)]">Purchase</div>
                                            <div id="previewCost" class="text-[15px] font-bold text-[var(--text)]">{{ previewCost }}</div>
                                        </div>
                                        <div class="text-center">
                                            <div class="text-[10px] uppercase tracking-wide text-[var(--muted)]">Total</div>
                                            <div id="previewTotal" class="text-[15px] font-bold text-[var(--text)]">{{ previewTotal }}</div>
                                        </div>
                                        <div class="text-center">
                                            <div class="text-[10px] uppercase tracking-wide text-[var(--muted)]">Advance</div>
                                            <div id="previewAdvance" class="text-[15px] font-bold text-[var(--text)]">{{ previewAdvance }}</div>
                                        </div>
                                        <div class="text-center">
                                            <div class="text-[10px] uppercase tracking-wide text-[var(--muted)]">Margin</div>
                                            <div id="previewMargin" class="text-[15px] font-bold" :class="marginNegative ? 'text-red-600' : 'text-emerald-600'">{{ previewMargin }}</div>
                                        </div>
                                    </div>
                                    <div v-show="marginWarn" id="marginWarn" class="rounded-lg border border-red-500/30 bg-red-500/10 px-4 py-3 text-[12px] text-red-200">
                                        Selling price is below purchase cost — you will take a loss on this job.
                                    </div>
                                </div>
                            </div>
                        </section>
                    </div>
                </form>

                <footer class="pointer-events-none fixed bottom-0 left-0 right-0 z-40 sm:left-64">
                    <div
                        class="pointer-events-auto flex flex-wrap items-center justify-between gap-3 border-t border-[var(--border)] bg-[var(--surface)]/95 px-4 py-3 pb-[calc(0.75rem+env(safe-area-inset-bottom))] shadow-[0_-8px_32px_rgba(0,0,0,0.12)] backdrop-blur-md"
                    >
                        <Link
                            :href="employeeDashboardUrl"
                            class="inline-flex min-h-[44px] items-center rounded-xl border border-[var(--border)] px-4 text-[13px] font-semibold text-[var(--muted)] no-underline hover:border-[var(--accent-border)] hover:text-[var(--text)]"
                        >
                            Cancel
                        </Link>
                        <div class="ml-auto flex flex-wrap items-center justify-end gap-2">
                            <button
                                v-show="step === 2"
                                type="button"
                                class="inline-flex min-h-[44px] items-center rounded-xl border border-[var(--border)] px-4 text-[13px] font-semibold text-[var(--muted)] hover:bg-[var(--surface2)]"
                                @click="goBack()"
                            >
                                ← Back
                            </button>
                            <button
                                v-show="step === 1"
                                type="button"
                                class="inline-flex min-h-[44px] items-center rounded-xl bg-gradient-to-r from-violet-500 to-[var(--accent)] px-6 text-[14px] font-bold text-white shadow-lg shadow-[var(--accent)]/20"
                                @click="goNext()"
                            >
                                Next step →
                            </button>
                            <button
                                v-show="step === 2"
                                type="button"
                                class="inline-flex min-h-[44px] items-center rounded-xl bg-gradient-to-r from-emerald-600 to-emerald-500 px-6 text-[14px] font-bold text-white shadow-lg shadow-emerald-500/25"
                                @click="submitJob"
                            >
                                Create job
                            </button>
                        </div>
                    </div>
                </footer>
            </template>

            <p class="text-[12px] text-[var(--muted)]">
                Old bookmarks to <span class="font-mono text-[11px] text-[var(--text)]">/employee/jobs/add</span> still work; query strings are preserved.
            </p>
        </div>
    </AppShell>
</template>
