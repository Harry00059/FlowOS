<script setup>
import { smartNoteTypeEmoji } from '../../../../lib/smartNoteEmoji';

const props = defineProps({
    jn: { type: Object, required: true },
    resolvingId: { type: Number, default: 0 },
});

const emit = defineEmits(['resolve']);

function formatAt(iso) {
    if (!iso) {
        return '';
    }
    try {
        return new Date(iso).toLocaleString('en-GB', {
            day: 'numeric',
            month: 'short',
            hour: 'numeric',
            minute: '2-digit',
            hour12: true,
        });
    } catch {
        return '';
    }
}

function onResolve() {
    emit('resolve', Number(props.jn.id));
}
</script>

<template>
    <div
        class="bg-[var(--surface2)] px-4 py-3"
        :class="Number(jn.is_resolved ?? 0) ? 'opacity-70' : ''"
        :data-note-id="jn.id"
        :data-resolved="Number(jn.is_resolved ?? 0)"
    >
        <div class="flex items-start gap-2">
            <span>{{ smartNoteTypeEmoji(jn.note_type) }}</span>
            <span class="text-[10px] font-bold uppercase text-[var(--muted)]">{{ jn.note_type ?? 'customer' }}</span>
            <span v-if="Number(jn.is_resolved ?? 0)" class="jn-resolved-badge ml-auto text-[10px] font-bold text-emerald-400"
                >✓ Resolved</span
            >
            <button
                v-else
                type="button"
                class="jn-resolve-btn ml-auto rounded-md border border-emerald-500/40 px-2 py-0.5 text-[10px] font-bold text-emerald-500 disabled:opacity-45"
                :disabled="resolvingId !== 0 && resolvingId === Number(jn.id)"
                @click="onResolve"
            >
                {{ resolvingId === Number(jn.id) ? '…' : 'Resolve' }}
            </button>
        </div>
        <p class="mt-2 whitespace-pre-wrap text-[13px] text-[var(--text)]">{{ jn.note }}</p>
        <p class="mt-2 text-[11px] text-[var(--muted)]">{{ jn.emp_name ?? '—' }} · {{ formatAt(jn.created_at) }}</p>
    </div>
</template>
