<script setup>
import { ref } from 'vue';

const emit = defineEmits(['submit']);
defineProps({
    disabled: { type: Boolean, default: false },
    loading: { type: Boolean, default: false },
});
const text = ref('');

function onSubmit() {
    const value = text.value.trim();
    if (!value) {
        return;
    }
    emit('submit', value);
    text.value = '';
}
</script>

<template>
    <form class="border-t border-[var(--border)] p-3" @submit.prevent="onSubmit">
        <div class="flex items-center gap-2">
            <input
                v-model="text"
                type="text"
                :disabled="disabled"
                class="h-10 flex-1 rounded-xl border border-[var(--border)] bg-[var(--surface)] px-3 text-sm text-[var(--text)] outline-none focus:border-sky-500/40"
                placeholder="Type a command…"
            />
            <button
                type="submit"
                :disabled="disabled"
                class="h-10 rounded-xl border border-sky-500/30 bg-sky-500/10 px-3 text-sm font-semibold text-sky-200 disabled:cursor-not-allowed disabled:opacity-60"
            >
                {{ loading ? '...' : 'Send' }}
            </button>
        </div>
    </form>
</template>
