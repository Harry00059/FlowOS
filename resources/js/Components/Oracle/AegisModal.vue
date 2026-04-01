<script setup>
import { sendMessage } from '../../services/flowchat';

const props = defineProps({
    modelValue: { type: Boolean, default: false },
    summaryText: { type: String, default: '' },
    detail: { type: Object, default: () => ({}) },
    confirmToken: { type: String, default: '' },
    flowchatCommandUrl: { type: String, required: true },
    pendingUserMessage: { type: String, default: '' },
    busy: { type: Boolean, default: false },
});

const emit = defineEmits(['update:modelValue', 'resolved', 'update:busy']);

function close() {
    emit('update:modelValue', false);
}

function severityFromData() {
    const k = props.detail?.kairon;
    if (k && typeof k === 'object' && k.meta && typeof k.meta.severity === 'string') {
        return k.meta.severity;
    }
    return props.detail?.severity || '';
}

async function proceed() {
    if (!props.confirmToken || props.busy) {
        return;
    }
    emit('update:busy', true);
    const res = await sendMessage({
        message: props.pendingUserMessage || 'confirm',
        confirmToken: props.confirmToken,
        url: props.flowchatCommandUrl,
    });
    emit('update:busy', false);
    emit('update:modelValue', false);
    emit('resolved', res);
}

function abort() {
    emit('update:modelValue', false);
}

const signals = () => {
    const s = props.detail?.aegis_signals ?? props.detail?.signals;
    return Array.isArray(s) ? s : [];
};
</script>

<template>
    <Teleport to="body">
        <Transition name="oracle-fade">
            <div
                v-if="modelValue"
                class="fixed inset-0 z-[300] flex items-center justify-center bg-black/70 px-4 backdrop-blur-md"
                role="dialog"
                aria-modal="true"
                aria-labelledby="aegis-modal-title"
            >
                <div
                    class="w-full max-w-lg rounded-2xl border border-amber-500/30 bg-[#0a0c14] p-6 shadow-[0_0_48px_rgba(245,158,11,0.15)]"
                >
                    <h2 id="aegis-modal-title" class="flex items-center gap-2 text-lg font-bold text-amber-100">
                        <span class="text-xl" aria-hidden="true">⚠️</span>
                        THE GUARDIAN INTERVENES
                    </h2>
                    <p class="mt-3 text-sm leading-relaxed text-slate-300">{{ summaryText }}</p>

                    <div v-if="detail.reason || detail.confirmation_required" class="mt-4 rounded-xl border border-amber-500/20 bg-amber-500/5 p-3 text-sm text-amber-50/90">
                        <p v-if="detail.reason" class="font-medium">{{ detail.reason }}</p>
                    </div>

                    <div v-if="detail.kairon" class="mt-4 max-h-40 overflow-y-auto rounded-xl border border-slate-700 bg-black/40 p-3 text-[11px] text-slate-400">
                        <pre class="whitespace-pre-wrap">{{ JSON.stringify(detail.kairon, null, 2) }}</pre>
                    </div>

                    <div v-if="signals().length" class="mt-4">
                        <p class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Signals</p>
                        <ul class="mt-2 space-y-1 text-xs text-slate-300">
                            <li v-for="(sig, i) in signals()" :key="i" class="rounded border border-slate-700/80 bg-slate-900/50 px-2 py-1">
                                {{ typeof sig === 'string' ? sig : JSON.stringify(sig) }}
                            </li>
                        </ul>
                    </div>

                    <p v-if="severityFromData()" class="mt-3 text-[11px] font-semibold text-red-300/90">
                        Severity: {{ severityFromData() }}
                    </p>

                    <div class="mt-6 flex flex-wrap justify-end gap-3">
                        <button
                            type="button"
                            class="rounded-xl border border-slate-600 px-4 py-2.5 text-sm font-semibold text-slate-200 transition hover:bg-slate-800"
                            :disabled="busy"
                            @click="abort"
                        >
                            Abort
                        </button>
                        <button
                            type="button"
                            class="rounded-xl bg-gradient-to-r from-amber-600 to-orange-500 px-4 py-2.5 text-sm font-bold text-black shadow-[0_0_20px_rgba(245,158,11,0.35)] transition hover:brightness-110 disabled:opacity-50"
                            :disabled="busy || !confirmToken"
                            @click="proceed"
                        >
                            {{ busy ? '…' : 'Proceed' }}
                        </button>
                    </div>
                </div>
            </div>
        </Transition>
    </Teleport>
</template>

<style scoped>
.oracle-fade-enter-active,
.oracle-fade-leave-active {
    transition: opacity 0.2s ease;
}
.oracle-fade-enter-from,
.oracle-fade-leave-to {
    opacity: 0;
}
</style>
