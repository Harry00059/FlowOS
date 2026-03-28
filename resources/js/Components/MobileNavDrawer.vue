<script setup>
import { Link } from '@inertiajs/vue3';
import { onMounted, ref } from 'vue';

defineProps({
    open: { type: Boolean, default: false },
    items: { type: Array, default: () => [] },
    logoutUrl: { type: String, default: '' },
});

const csrfToken = ref('');
onMounted(() => {
    csrfToken.value = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
});

const emit = defineEmits(['close']);

const iconMap = {
    dashboard: '◉',
    jobs: '⚙',
    invoices: '🧾',
    home: '⌂',
    bills: '🧾',
    reports: '📊',
    spend: '₹',
    people: '◎',
    team: '👥',
    settings: '⚙',
    approve: '✓',
    grid: '▦',
    customers: '👤',
    password: '🔑',
    logout: '⎋',
};

function iconFor(key) {
    return iconMap[key] || '·';
}
</script>

<template>
    <teleport to="body">
        <div
            v-show="open"
            id="app-shell-mobile-menu"
            class="fixed inset-0 z-[150] md:hidden"
            role="dialog"
            aria-modal="true"
            aria-label="Navigation menu"
            :aria-hidden="!open"
        >
            <div class="absolute inset-0 bg-black/50 backdrop-blur-sm" @click="emit('close')" />
            <div
                class="glass-panel glass-edge absolute bottom-0 left-0 right-0 max-h-[70vh] overflow-auto rounded-t-2xl border border-[var(--border)] p-4"
            >
                <div class="mb-3 text-center text-[11px] font-bold uppercase tracking-wider text-[var(--muted)]">
                    Menu
                </div>
                <div class="flex flex-col gap-1">
                    <Link
                        v-for="(item, idx) in items"
                        v-show="item.href"
                        :key="idx"
                        :href="item.href"
                        class="flex items-center gap-3 rounded-xl px-3 py-3 text-[var(--text)] hover:bg-white/[0.06]"
                        @click="emit('close')"
                    >
                        <span>{{ iconFor(item.icon) }}</span>
                        {{ item.label }}
                    </Link>
                </div>
                <form v-if="logoutUrl" :action="logoutUrl" method="post" class="mt-4 border-t border-[var(--border)] pt-4">
                    <input type="hidden" name="_token" :value="csrfToken" />
                    <button
                        type="submit"
                        class="w-full rounded-xl border border-red-500/30 bg-red-500/10 py-2 text-sm text-red-200"
                    >
                        Sign out
                    </button>
                </form>
            </div>
        </div>
    </teleport>
</template>
