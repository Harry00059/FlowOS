<script setup>
import { computed } from 'vue';

const props = defineProps({
    activeEntity: { type: String, required: true },
    system: { type: Object, required: true },
    role: { type: String, default: 'employee' },
    showDeepMetrics: { type: Boolean, default: false },
    financialOnly: { type: Boolean, default: false },
});

const FIN_RE = /invoice|payment|bill|financial|revenue|amount|cp\b|quick|money|gst|tax/i;

function filterFinancialLines(lines) {
    if (!Array.isArray(lines)) {
        return [];
    }
    return lines.filter((line /* : string */) => FIN_RE.test(String(line)));
}

const insightsList = computed(() => {
    const raw = props.system.insights || [];
    return props.financialOnly ? filterFinancialLines(raw) : raw;
});

const predictionsList = computed(() => {
    const raw = props.system.predictions || [];
    return props.financialOnly ? filterFinancialLines(raw) : raw;
});

const alertsList = computed(() => {
    const raw = props.system.alerts || [];
    return props.financialOnly ? filterFinancialLines(raw) : raw;
});

const executionRecent = computed(() => props.system.execution_recent || []);
const kaironRows = computed(() =>
    executionRecent.value.filter((r) => (r.kairon_status || '').length > 0 || (r.execution_status || '') === 'blocked'),
);
const aeronRows = computed(() => executionRecent.value.filter((r) => r.aeron_invoked || (r.intent || '').length > 0));
const ionaRows = computed(() =>
    executionRecent.value.filter((r) => (r.user_message_snippet || '').length > 0 || (r.intent || '').length > 0),
);
const blockedRows = computed(() =>
    executionRecent.value.filter((r) => (r.execution_status || '') === 'blocked' || (r.execution_status || '') === 'failed'),
);

function sectionTitle() {
    return 'text-[10px] font-bold uppercase tracking-[0.18em] text-violet-300/90';
}
</script>

<template>
    <div
        class="min-h-[280px] rounded-2xl border border-violet-500/20 bg-black/60 p-4 shadow-[0_0_40px_rgba(99,102,241,0.08)] backdrop-blur-xl transition-all duration-500 sm:min-h-[320px] sm:p-5"
    >
        <Transition mode="out-in" name="oracle-panel">
            <div v-if="activeEntity === 'flowcrew'" key="flowcrew" class="space-y-4">
                <h3 class="text-lg font-bold tracking-tight text-white">FlowCrew</h3>
                <p class="text-xs leading-relaxed text-slate-500">
                    Overview metrics below are the same intelligence feed used for crew orchestration (insights, forecasts, anomalies).
                </p>
                <div>
                    <p :class="sectionTitle()">Insights</p>
                    <ul class="mt-2 max-h-40 space-y-1.5 overflow-y-auto text-sm text-slate-300">
                        <li v-for="(line, i) in insightsList" :key="'i' + i" class="border-l-2 border-violet-500/40 pl-2">
                            {{ line }}
                        </li>
                        <li v-if="insightsList.length === 0" class="text-slate-500">No insights in this window.</li>
                    </ul>
                </div>
                <div>
                    <p :class="sectionTitle()">Predictions</p>
                    <ul class="mt-2 max-h-32 space-y-1.5 overflow-y-auto text-sm text-cyan-200/85">
                        <li v-for="(line, i) in predictionsList" :key="'p' + i" class="border-l-2 border-cyan-500/35 pl-2">
                            {{ line }}
                        </li>
                        <li v-if="predictionsList.length === 0" class="text-slate-500">No predictions.</li>
                    </ul>
                </div>
                <div>
                    <p :class="sectionTitle()">Anomalies</p>
                    <ul class="mt-2 space-y-2 text-sm">
                        <li
                            v-for="(a, i) in system.anomalies || []"
                            :key="'a' + i"
                            class="rounded-lg border border-amber-500/20 bg-amber-500/5 px-2 py-1.5 text-amber-100/90"
                        >
                            <span class="text-[10px] font-semibold text-amber-400/90">{{ a.severity || '—' }}</span>
                            {{ a.message || '' }}
                        </li>
                        <li v-if="!(system.anomalies || []).length" class="text-slate-500">No anomalies flagged.</li>
                    </ul>
                </div>
            </div>

            <div v-else-if="activeEntity === 'kairon'" key="kairon" class="space-y-4">
                <h3 class="text-lg font-bold tracking-tight text-white">Kairon</h3>
                <div>
                    <p :class="sectionTitle()">Decisions</p>
                    <ul class="mt-2 max-h-48 space-y-2 overflow-y-auto text-xs text-slate-300">
                        <li
                            v-for="(row, i) in kaironRows.slice(0, 40)"
                            :key="'k' + i"
                            class="rounded-lg border border-slate-700/60 bg-slate-900/40 px-2 py-2"
                        >
                            <span class="font-mono text-[10px] text-slate-500">{{ row.time?.slice(11, 19) }}</span>
                            <span class="ml-2 text-violet-200">{{ row.intent || '—' }}</span>
                            <span class="mt-1 block text-slate-400">{{ row.description }}</span>
                            <span v-if="row.kairon_status" class="mt-1 inline-block rounded bg-violet-500/20 px-1.5 py-0.5 text-[10px] text-violet-200">
                                {{ row.kairon_status }}
                            </span>
                        </li>
                        <li v-if="kaironRows.length === 0" class="text-slate-500">No decision rows in window.</li>
                    </ul>
                </div>
                <div v-if="showDeepMetrics">
                    <p :class="sectionTitle()">Recent actions (all executions)</p>
                    <ul class="mt-2 max-h-32 overflow-y-auto text-[11px] text-slate-500">
                        <li v-for="(row, i) in executionRecent.slice(0, 15)" :key="'e' + i">
                            {{ row.intent }} — {{ row.execution_status }}
                        </li>
                    </ul>
                </div>
            </div>

            <div v-else-if="activeEntity === 'aegis'" key="aegis" class="space-y-4">
                <h3 class="text-lg font-bold tracking-tight text-white">Aegis</h3>
                <div>
                    <p :class="sectionTitle()">Risks & alerts</p>
                    <ul class="mt-2 max-h-36 space-y-1.5 overflow-y-auto text-sm text-red-200/80">
                        <li v-for="(line, i) in alertsList" :key="'al' + i" class="border-l-2 border-red-500/50 pl-2">{{ line }}</li>
                        <li v-if="alertsList.length === 0" class="text-slate-500">No alert lines.</li>
                    </ul>
                </div>
                <div>
                    <p :class="sectionTitle()">Blocked / failed</p>
                    <ul class="mt-2 max-h-40 space-y-2 overflow-y-auto text-xs">
                        <li
                            v-for="(row, i) in blockedRows.slice(0, 30)"
                            :key="'b' + i"
                            class="rounded-lg border border-red-500/25 bg-red-950/20 px-2 py-2 text-slate-200"
                        >
                            {{ row.description }}
                            <span class="block text-[10px] text-red-300/80">{{ row.execution_status }}</span>
                        </li>
                        <li v-if="blockedRows.length === 0" class="text-slate-500">No blocked or failed executions.</li>
                    </ul>
                </div>
                <div v-if="showDeepMetrics && !financialOnly">
                    <p :class="sectionTitle()">Top risk entities</p>
                    <pre class="mt-2 max-h-28 overflow-auto rounded-lg bg-black/50 p-2 text-[10px] text-slate-400">{{
                        JSON.stringify(system.top_risk_entities || {}, null, 0)
                    }}</pre>
                </div>
            </div>

            <div v-else-if="activeEntity === 'aeron'" key="aeron" class="space-y-4">
                <h3 class="text-lg font-bold tracking-tight text-white">Aeron</h3>
                <div>
                    <p :class="sectionTitle()">Job executions &amp; actions</p>
                    <ul class="mt-2 max-h-56 space-y-2 overflow-y-auto text-xs text-slate-300">
                        <li
                            v-for="(row, i) in aeronRows.slice(0, 45)"
                            :key="'ae' + i"
                            class="rounded-lg border border-cyan-500/20 bg-cyan-950/15 px-2 py-2"
                        >
                            <span class="font-mono text-[10px] text-slate-500">{{ row.time }}</span>
                            <p class="text-cyan-100/90">{{ row.description }}</p>
                            <p v-if="row.entity" class="text-[10px] text-slate-500">{{ row.entity }} #{{ row.entity_id }}</p>
                        </li>
                        <li v-if="aeronRows.length === 0" class="text-slate-500">No execution rows yet.</li>
                    </ul>
                </div>
                <div v-if="!financialOnly">
                    <p :class="sectionTitle()">Workforce signals</p>
                    <ul class="mt-2 max-h-28 space-y-1 overflow-y-auto text-[11px] text-slate-400">
                        <li v-for="(w, i) in (system.workforce || []).slice(0, 12)" :key="'w' + i">
                            {{ w.description }}
                        </li>
                    </ul>
                </div>
            </div>

            <div v-else key="iona" class="space-y-4">
                <h3 class="text-lg font-bold tracking-tight text-white">IONA</h3>
                <div>
                    <p :class="sectionTitle()">Parsed intent &amp; message mapping</p>
                    <ul class="mt-2 max-h-56 space-y-2 overflow-y-auto text-xs">
                        <li
                            v-for="(row, i) in ionaRows.slice(0, 40)"
                            :key="'io' + i"
                            class="rounded-lg border border-violet-500/25 bg-violet-950/20 px-2 py-2 text-slate-200"
                        >
                            <p class="font-semibold text-violet-200">{{ row.intent || 'intent' }}</p>
                            <p v-if="row.user_message_snippet" class="mt-1 text-[11px] text-slate-400">
                                “{{ row.user_message_snippet }}”
                            </p>
                            <p class="mt-1 text-[10px] text-slate-500">trace: {{ row.flow_trace_id || '—' }}</p>
                        </li>
                        <li v-if="ionaRows.length === 0" class="text-slate-500">No parsed rows in window. Try linking a flow trace.</li>
                    </ul>
                </div>
                <div v-if="(system.timeline || []).length">
                    <p :class="sectionTitle()">Trace timeline</p>
                    <ul class="mt-2 max-h-40 space-y-1.5 overflow-y-auto text-[11px] text-slate-400">
                        <li v-for="(t, i) in system.timeline" :key="'t' + i">
                            <span class="text-slate-600">{{ t.time }}</span> — {{ t.description }}
                        </li>
                    </ul>
                </div>
                <div v-if="showDeepMetrics && !financialOnly">
                    <p :class="sectionTitle()">Pattern memory</p>
                    <ul class="mt-2 max-h-24 overflow-y-auto text-[10px] text-slate-500">
                        <li v-for="(pm, i) in system.pattern_memory || []" :key="'pm' + i">{{ pm.pattern_key }} (×{{ pm.occurrence_count }})</li>
                    </ul>
                </div>
            </div>
        </Transition>
    </div>
</template>

<style scoped>
.oracle-panel-enter-active,
.oracle-panel-leave-active {
    transition: opacity 0.25s ease, transform 0.25s ease;
}
.oracle-panel-enter-from,
.oracle-panel-leave-to {
    opacity: 0;
    transform: translateX(12px);
}
</style>
