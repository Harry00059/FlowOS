<script setup>
import { computed } from 'vue';

const props = defineProps({
    signals: { type: Array, default: () => [] },
    maxBars: { type: Number, default: 24 },
});

const normalized = computed(() => {
    const list = (props.signals || []).slice(0, props.maxBars);
    if (!list.length) {
        return [];
    }
    const maxW = Math.max(...list.map((s) => Number(s.weight) || 0), 0.001);
    return list.map((s) => ({
        key: s.signal_key || '',
        weight: Number(s.weight) || 0,
        confidence: Number(s.signal_confidence) || 0,
        severity: s.severity || '',
        h: Math.min(100, (Number(s.weight) / maxW) * 100),
        opacity: 0.25 + 0.75 * Math.min(1, (Number(s.signal_confidence) || 0)),
    }));
});
</script>

<template>
    <div class="rounded-2xl border border-violet-500/15 bg-black/50 p-4 backdrop-blur-xl">
        <p class="text-[10px] font-bold uppercase tracking-[0.18em] text-slate-500">Signal memory</p>
        <p class="mt-1 text-[11px] text-slate-600">Bar height ∝ weight · opacity ∝ confidence</p>
        <div class="mt-4 flex h-24 items-end gap-1 sm:gap-1.5">
            <div
                v-for="(s, i) in normalized"
                :key="s.key + i"
                class="group relative flex-1 rounded-t-md bg-gradient-to-t from-violet-600/20 to-cyan-400/70 shadow-[0_0_12px_rgba(139,92,246,0.25)] transition-transform duration-200 hover:scale-y-105"
                :style="{ height: `${8 + s.h * 0.92}%`, opacity: s.opacity }"
                :title="s.key + ' · w=' + s.weight + ' · conf=' + s.confidence"
            />
        </div>
        <div v-if="normalized.length === 0" class="py-8 text-center text-sm text-slate-600">No signals recorded.</div>
    </div>
</template>
