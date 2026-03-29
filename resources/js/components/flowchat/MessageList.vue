<script setup>
defineProps({
    messages: { type: Array, default: () => [] },
});
</script>

<template>
    <div class="flex h-full flex-col gap-2 overflow-y-auto px-3 py-3">
        <div
            v-for="(m, idx) in messages"
            :key="idx"
            class="rounded-xl border px-3 py-2 text-sm"
            :class="
                m.type === 'error'
                    ? 'border-red-500/40 bg-red-500/10'
                    : m.type === 'fallback'
                      ? 'border-amber-500/40 bg-amber-500/10'
                      : 'border-[var(--border)] bg-[var(--surface2)]'
            "
        >
            <p class="text-[var(--text)]">{{ m.text }}</p>
            <div v-if="Array.isArray(m.actions) && m.actions.length" class="mt-2 flex flex-wrap gap-2">
                <button
                    v-for="(a, aIdx) in m.actions"
                    :key="`${idx}-${aIdx}`"
                    type="button"
                    class="rounded-lg border border-sky-500/30 bg-sky-500/10 px-2.5 py-1 text-xs font-semibold text-sky-200"
                    @click="$emit('action', a)"
                >
                    {{ a.label || 'Action' }}
                </button>
            </div>
            <div v-if="Array.isArray(m.options) && m.options.length" class="mt-2 flex flex-col gap-1.5">
                <button
                    v-for="(o, oIdx) in m.options"
                    :key="`${idx}-opt-${oIdx}`"
                    type="button"
                    class="rounded-lg border border-[var(--border)] bg-[var(--surface)] px-2.5 py-1 text-left text-xs text-[var(--text)]"
                    @click="$emit('select', o)"
                >
                    {{ o.label }}
                </button>
            </div>
        </div>
    </div>
</template>
