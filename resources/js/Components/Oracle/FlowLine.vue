<script setup>
const nodes = [
    { id: 'user', label: 'User', x: 6 },
    { id: 'iona', label: 'IONA', x: 22 },
    { id: 'kairon', label: 'Kairon', x: 38 },
    { id: 'aegis', label: 'Aegis', x: 54 },
    { id: 'aeron', label: 'Aeron', x: 70 },
    { id: 'flowcrew', label: 'FlowCrew', x: 86 },
];
</script>

<template>
    <div
        class="relative w-full overflow-hidden rounded-2xl border border-violet-500/20 bg-black/50 px-3 py-4 shadow-[0_0_32px_rgba(139,92,246,0.12)] backdrop-blur-xl sm:px-5"
        aria-hidden="true"
    >
        <p class="mb-2 text-center text-[10px] font-semibold uppercase tracking-[0.2em] text-slate-500">Execution braid</p>
        <svg
            class="mx-auto h-16 w-full max-w-3xl"
            viewBox="0 0 400 64"
            fill="none"
            xmlns="http://www.w3.org/2000/svg"
        >
            <defs>
                <linearGradient id="flowlineStroke" x1="0%" y1="0%" x2="100%" y2="0%">
                    <stop offset="0%" stop-color="rgba(139, 92, 246, 0.15)" />
                    <stop offset="45%" stop-color="rgba(96, 165, 250, 0.85)" />
                    <stop offset="100%" stop-color="rgba(34, 211, 238, 0.5)" />
                </linearGradient>
                <filter id="flowGlow" x="-50%" y="-50%" width="200%" height="200%">
                    <feGaussianBlur stdDeviation="2" result="b" />
                    <feMerge>
                        <feMergeNode in="b" />
                        <feMergeNode in="SourceGraphic" />
                    </feMerge>
                </filter>
            </defs>
            <path
                d="M 14 32 C 50 8, 90 56, 126 32 S 198 8, 234 32 S 306 56, 342 32 L 386 32"
                stroke="url(#flowlineStroke)"
                stroke-width="2.5"
                stroke-linecap="round"
                stroke-dasharray="8 10"
                class="flowline-dash"
                filter="url(#flowGlow)"
            />
            <path
                d="M 14 32 C 50 8, 90 56, 126 32 S 198 8, 234 32 S 306 56, 342 32 L 386 32"
                stroke="rgba(255,255,255,0.45)"
                stroke-width="1.25"
                stroke-linecap="round"
                stroke-dasharray="4 26"
                class="flowline-pulse-line"
            />
            <g v-for="n in nodes" :key="n.id">
                <circle
                    :cx="4 * n.x"
                    cy="32"
                    r="5"
                    :fill="
                        n.id === 'user'
                            ? 'rgba(148, 163, 184, 0.35)'
                            : n.id === 'iona'
                              ? 'rgba(167, 139, 250, 0.85)'
                              : 'rgba(96, 165, 250, 0.4)'
                    "
                    stroke="rgba(255,255,255,0.25)"
                    stroke-width="1"
                />
            </g>
        </svg>
        <div class="mt-1 flex max-w-3xl flex-wrap justify-between gap-1 px-2 text-[9px] font-medium text-slate-500 sm:px-4">
            <span v-for="n in nodes" :key="n.id" class="min-w-[3rem] text-center">{{ n.label }}</span>
        </div>
    </div>
</template>

<style scoped>
.flowline-dash {
    animation: flowdash 22s linear infinite;
}
@keyframes flowdash {
    to {
        stroke-dashoffset: -420;
    }
}
.flowline-pulse-line {
    animation: flowdash 8s linear infinite;
    opacity: 0.85;
}
</style>
