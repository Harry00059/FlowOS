<script setup>
const props = defineProps({
    activeEntity: { type: String, required: true },
    systemData: { type: Object, default: () => ({}) },
});

const emit = defineEmits(['select']);

const orbit = [
    { key: 'flowcrew', label: 'FlowCrew', sub: 'Orchestrate', position: 'top', title: 'Full execution lifecycle — trace, gate, verify, and confirm before mutations.' },
    { key: 'kairon', label: 'Kairon', sub: 'Judgment', position: 'right', title: 'Decision gate — confirmations and policy.' },
    { key: 'aeron', label: 'Aeron', sub: 'Execution', position: 'bottom', title: 'Action routing — job ops and mutations.' },
    { key: 'aegis', label: 'Aegis', sub: 'Guard', position: 'left', title: 'Risk and intervention — blocks and verifiers.' },
];

function pillClass(key) {
    const active = props.activeEntity === key;
    return [
        'group relative flex min-h-[3.25rem] w-[5.5rem] flex-col items-center justify-center rounded-2xl border px-2 py-2 text-center transition-all duration-300 sm:w-24',
        active
            ? 'scale-105 border-cyan-400/60 bg-cyan-500/15 shadow-[0_0_28px_rgba(34,211,238,0.25)]'
            : 'border-violet-500/25 bg-black/40 shadow-[0_0_18px_rgba(139,92,246,0.12)] hover:scale-105 hover:border-violet-400/45 hover:shadow-[0_0_26px_rgba(139,92,246,0.22)]',
        'animate-oracle-pulse',
    ];
}

function centerClass() {
    const active = props.activeEntity === 'iona';
    return [
        'relative z-10 flex h-28 w-28 flex-col items-center justify-center rounded-full border-4 text-center transition-all duration-500 sm:h-32 sm:w-32',
        active
            ? 'border-violet-400 bg-violet-600/25 shadow-[0_0_48px_rgba(139,92,246,0.45)]'
            : 'border-violet-500/40 bg-violet-950/40 shadow-[0_0_36px_rgba(79,70,229,0.35)] hover:scale-[1.03]',
        'animate-oracle-pulse',
    ];
}
</script>

<template>
    <div class="relative mx-auto flex min-h-[280px] w-full max-w-[400px] items-center justify-center sm:min-h-[320px]">
        <div
            class="pointer-events-none absolute inset-6 rounded-full border border-violet-500/15 bg-gradient-to-br from-violet-600/10 via-transparent to-cyan-500/10 shadow-[inset_0_0_60px_rgba(99,102,241,0.12)]"
            style="animation: spinOrbit 48s linear infinite"
        />
        <div
            class="pointer-events-none absolute inset-0 scale-110 rounded-full bg-gradient-to-tr from-fuchsia-600/20 via-transparent to-cyan-600/15 blur-2xl"
        />

        <button
            type="button"
            :class="centerClass()"
            title="IONA — intent understanding and routing"
            @click="emit('select', 'iona')"
        >
            <span class="text-[11px] font-black uppercase tracking-[0.18em] text-violet-100">IONA</span>
            <span class="mt-0.5 text-[9px] text-violet-200/70">Core</span>
        </button>

        <button
            v-for="node in orbit"
            :key="node.key"
            type="button"
            :class="[
                pillClass(node.key),
                node.position === 'top' && 'absolute left-1/2 top-0 -translate-x-1/2',
                node.position === 'right' && 'absolute right-0 top-1/2 -translate-y-1/2',
                node.position === 'bottom' && 'absolute bottom-0 left-1/2 -translate-x-1/2',
                node.position === 'left' && 'absolute left-0 top-1/2 -translate-y-1/2',
            ]"
            :title="node.title"
            @click="emit('select', node.key)"
        >
            <span class="text-[10px] font-bold leading-tight text-white">{{ node.label }}</span>
            <span class="text-[8px] font-medium uppercase tracking-wider text-slate-400">{{ node.sub }}</span>
            <span
                class="pointer-events-none absolute -bottom-8 left-1/2 hidden w-36 -translate-x-1/2 rounded-lg border border-white/10 bg-black/90 px-2 py-1.5 text-[10px] leading-snug text-slate-300 shadow-xl group-hover:block sm:block sm:opacity-0 sm:transition-opacity sm:duration-200 sm:group-hover:opacity-100"
            >
                {{ node.title }}
            </span>
        </button>
    </div>
</template>

<style scoped>
@keyframes spinOrbit {
    to {
        transform: rotate(360deg);
    }
}
.animate-oracle-pulse {
    animation: oraclePulse 3.2s ease-in-out infinite;
}
@keyframes oraclePulse {
    0%,
    100% {
        filter: brightness(1);
    }
    50% {
        filter: brightness(1.12);
    }
}
</style>
