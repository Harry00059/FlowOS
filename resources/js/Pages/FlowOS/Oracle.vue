<script setup>
import { Head, Link, usePage, router } from '@inertiajs/vue3';
import { useIntervalFn } from '@vueuse/core';
import { computed, ref, watch } from 'vue';
import AegisModal from '../../Components/Oracle/AegisModal.vue';
import CoreSystem from '../../Components/Oracle/CoreSystem.vue';
import EntityPanel from '../../Components/Oracle/EntityPanel.vue';
import FlowLine from '../../Components/Oracle/FlowLine.vue';
import OracleScoreChart from '../../Components/Oracle/OracleScoreChart.vue';
import OracleSignalBars from '../../Components/Oracle/OracleSignalBars.vue';
import { sendMessage } from '../../services/flowchat';

const page = usePage();

const flowchatCommandUrl = computed(() => page.props.flowchatCommandUrl || '/employee/flowchat/command');
const flowcrewOverviewUrl = computed(() => page.props.flowcrewOverviewUrl || '/flowcrew/overview');
const oraclePageUrl = computed(() => page.props.oraclePageUrl || '/flowos/oracle');
const flowchatEnabled = computed(() => Boolean(page.props.flowchatEnabled));

const role = computed(() => page.props.auth?.user?.role || 'employee');
const showDeepMetrics = computed(() => role.value === 'admin');
const financialOnly = computed(() => role.value === 'accountant');
const homeUrl = computed(() => page.props.flowos?.homeUrl || '/');

const activeEntity = ref('flowcrew');
const flowTraceId = ref('');
const confirmOpen = ref(false);
const confirmDetail = ref({});
const confirmToken = ref('');
const confirmSummary = ref('');
const pendingUserMessage = ref('');
const confirmBusy = ref(false);
const chatBusy = ref(false);
const chatMessage = ref('');
const lastChatReply = ref(null);
const loadError = ref('');
const loadOk = ref(false);

const system = ref({
    scores: {},
    insights: [],
    signals: [],
    anomalies: [],
    predictions: [],
    alerts: [],
    metrics: {},
    workforce: [],
    timeline: [],
    execution_recent: [],
    fingerprints: {},
    pattern_memory: [],
    top_risk_entities: {},
    trend_summary: null,
});

let overviewAbort = null;

function parseTraceFromUrl() {
    try {
        const q = new URL(page.url, window.location.origin).searchParams.get('flow_trace_id') || '';
        flowTraceId.value = q.trim();
    } catch {
        flowTraceId.value = '';
    }
}

async function fetchOverview() {
    parseTraceFromUrl();
    if (overviewAbort) {
        overviewAbort.abort();
    }
    overviewAbort = new AbortController();
    const params = new URLSearchParams({ hours: '24' });
    if (flowTraceId.value) {
        params.set('flow_trace_id', flowTraceId.value);
    }
    const url = `${flowcrewOverviewUrl.value.split('?')[0]}?${params.toString()}`;
    loadError.value = '';
    try {
        const r = await fetch(url, {
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '',
            },
            signal: overviewAbort.signal,
        });
        if (!r.ok) {
            throw new Error(`Overview ${r.status}`);
        }
        const data = await r.json();
        system.value = {
            scores: data.scores || {},
            insights: data.insights || [],
            signals: data.signals || [],
            anomalies: data.anomalies || [],
            predictions: data.predictions || [],
            alerts: data.alerts || [],
            metrics: data.metrics || {},
            workforce: data.workforce || [],
            timeline: data.timeline || [],
            execution_recent: data.execution_recent || [],
            fingerprints: data.fingerprints || {},
            pattern_memory: data.pattern_memory || [],
            top_risk_entities: data.top_risk_entities || {},
            trend_summary: data.trend_summary ?? null,
        };
        loadOk.value = true;
    } catch (e) {
        if (e?.name === 'AbortError') {
            return;
        }
        loadError.value = e?.message || 'Could not load overview.';
        loadOk.value = false;
    }
}

function applyTraceToUrl() {
    const id = flowTraceId.value.trim();
    const basePath = oraclePageUrl.value;
    if (id === '') {
        router.get(basePath, {}, { preserveState: true, replace: true });
    } else {
        router.get(basePath, { flow_trace_id: id }, { preserveState: true, replace: true });
    }
}

useIntervalFn(() => {
    fetchOverview();
}, 12000);

watch(
    () => page.url,
    () => fetchOverview(),
    { immediate: true },
);

function onSelectEntity(key) {
    activeEntity.value = key;
}

function handleConfirmationResponse(res) {
    if (res.type === 'confirmation') {
        confirmSummary.value = res.text || 'Confirmation required.';
        confirmDetail.value = res.data && typeof res.data === 'object' ? res.data : {};
        confirmToken.value = res.confirm_token || res.data?.confirm_token || '';
        confirmOpen.value = true;
    } else {
        confirmOpen.value = false;
        confirmToken.value = '';
    }
}

async function submitChat() {
    if (!flowchatEnabled.value || chatBusy.value) {
        return;
    }
    const msg = chatMessage.value.trim();
    if (!msg) {
        return;
    }
    chatBusy.value = true;
    pendingUserMessage.value = msg;
    const res = await sendMessage({ message: msg, confirmToken: '', url: flowchatCommandUrl.value });
    lastChatReply.value = res;
    chatBusy.value = false;
    chatMessage.value = '';
    handleConfirmationResponse(res);
}

function onConfirmResolved(res) {
    lastChatReply.value = res;
    handleConfirmationResponse(res);
}
</script>

<template>
    <Head title="FlowOS — Oracle" />

    <div
        class="relative min-h-dvh overflow-x-hidden text-slate-100"
        style="background-color: #05070d"
    >
        <div class="pointer-events-none fixed inset-0 overflow-hidden">
            <div
                class="absolute -left-1/4 top-0 h-[70vh] w-[70vw] rounded-full bg-purple-600/25 blur-[120px]"
            />
            <div
                class="absolute -right-1/4 bottom-0 h-[60vh] w-[60vw] rounded-full bg-blue-600/20 blur-[100px]"
            />
            <div
                class="absolute left-1/2 top-1/2 h-[40vmin] w-[40vmin] -translate-x-1/2 -translate-y-1/2 rounded-full bg-cyan-500/10 blur-[80px]"
            />
        </div>

        <div class="relative z-10 mx-auto flex max-w-7xl flex-col px-4 pb-10 pt-6 sm:px-6 lg:px-8">
            <header class="mb-6 flex flex-wrap items-start justify-between gap-4">
                <div>
                    <p class="text-[11px] font-semibold uppercase tracking-[0.28em] text-violet-300/90">
                        FlowOS — The Oracle
                    </p>
                    <h1 class="mt-1 text-2xl font-black tracking-tight text-white sm:text-3xl">Living AI system</h1>
                    <p class="mt-2 text-sm text-slate-400">FlowOS Oracle — pitch, confirm, then FlowCrew executes</p>
                </div>
                <Link
                    :href="homeUrl"
                    class="rounded-xl border border-white/10 bg-white/5 px-4 py-2 text-sm font-semibold text-slate-200 backdrop-blur-md transition hover:bg-white/10"
                >
                    ← Back
                </Link>
            </header>

            <div class="mb-6 flex flex-wrap items-end gap-3">
                <label class="flex flex-col gap-1 text-[11px] font-medium text-slate-500">
                    Flow trace ID
                    <input
                        v-model="flowTraceId"
                        type="text"
                        autocomplete="off"
                        placeholder="optional — deep link IONA timeline"
                        class="w-64 max-w-full rounded-xl border border-white/10 bg-black/50 px-3 py-2 text-sm text-white outline-none ring-violet-500/30 focus:ring-2"
                        @change="applyTraceToUrl"
                    />
                </label>
                <button
                    type="button"
                    class="rounded-xl border border-violet-500/40 bg-violet-600/20 px-4 py-2 text-sm font-semibold text-violet-100 hover:bg-violet-600/30"
                    @click="applyTraceToUrl"
                >
                    Apply trace
                </button>
                <span v-if="loadError" class="text-sm text-red-400">{{ loadError }}</span>
                <span v-else-if="loadOk" class="text-xs text-slate-500">Auto-refresh ~12s</span>
            </div>

            <div class="grid gap-8 lg:grid-cols-[1fr_1.15fr] lg:items-start">
                <div class="flex flex-col items-center gap-6">
                    <CoreSystem :active-entity="activeEntity" :system-data="system" @select="onSelectEntity" />
                    <FlowLine class="w-full max-w-xl" />
                    <div v-if="showDeepMetrics" class="w-full max-w-xl rounded-2xl border border-white/10 bg-black/40 p-4 backdrop-blur-xl">
                        <OracleScoreChart :scores="system.scores" />
                    </div>
                </div>

                <div class="space-y-6">
                    <EntityPanel
                        :active-entity="activeEntity"
                        :system="system"
                        :role="role"
                        :show-deep-metrics="showDeepMetrics"
                        :financial-only="financialOnly"
                    />

                    <OracleSignalBars v-if="!financialOnly || showDeepMetrics" :signals="system.signals" />

                    <div
                        v-if="flowchatEnabled"
                        class="rounded-2xl border border-cyan-500/20 bg-black/50 p-4 shadow-[0_0_32px_rgba(34,211,238,0.08)] backdrop-blur-xl"
                    >
                        <p class="text-[10px] font-bold uppercase tracking-[0.2em] text-cyan-400/80">Direct channel</p>
                        <p class="mt-1 text-[12px] text-slate-500">
                            Mutations pause for confirmation; after you confirm, FlowCrew runs IONA → Kairon → Aegis → Aeron.
                        </p>
                        <div class="mt-3 flex flex-col gap-2 sm:flex-row">
                            <input
                                v-model="chatMessage"
                                type="text"
                                class="min-w-0 flex-1 rounded-xl border border-white/10 bg-black/60 px-3 py-2.5 text-sm outline-none ring-cyan-500/30 focus:ring-2"
                                placeholder="Flowchat command…"
                                :disabled="chatBusy"
                                @keydown.enter.prevent="submitChat"
                            />
                            <button
                                type="button"
                                class="rounded-xl bg-gradient-to-r from-cyan-600 to-blue-600 px-5 py-2.5 text-sm font-bold text-white shadow-[0_0_24px_rgba(34,211,238,0.25)] disabled:opacity-50"
                                :disabled="chatBusy"
                                @click="submitChat"
                            >
                                {{ chatBusy ? '…' : 'Send' }}
                            </button>
                        </div>
                        <p v-if="lastChatReply && !confirmOpen" class="mt-3 rounded-lg border border-white/5 bg-black/40 p-2 text-xs text-slate-400">
                            {{ lastChatReply.type }}: {{ lastChatReply.text }}
                        </p>
                    </div>
                    <p v-else class="text-center text-sm text-slate-600">Flowchat is disabled (config).</p>
                </div>
            </div>
        </div>

        <AegisModal
            v-model="confirmOpen"
            :summary-text="confirmSummary"
            :detail="confirmDetail"
            :confirm-token="confirmToken"
            :flowchat-command-url="flowchatCommandUrl"
            :pending-user-message="pendingUserMessage"
            :busy="confirmBusy"
            @update:busy="(v) => (confirmBusy = v)"
            @resolved="onConfirmResolved"
        />
    </div>
</template>
