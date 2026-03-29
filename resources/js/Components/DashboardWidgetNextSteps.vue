<script setup>
import { Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { buildAdminProactiveItems, buildEmployeeProactiveItems, snoozeProactiveItem } from '../lib/dashboardProactive';

const props = defineProps({
    role: { type: String, default: 'admin' },
    /** @type {import('vue').PropType<Record<string, unknown>>} */
    pageProps: { type: Object, default: () => ({}) },
});

const snoozeTick = ref(0);

const items = computed(() => {
    const p = props.pageProps || {};
    const t = snoozeTick.value;
    if (props.role === 'employee') {
        return buildEmployeeProactiveItems(p, t);
    }

    return buildAdminProactiveItems(p, t);
});

function snooze(id) {
    if (id === 'all-clear' || id === 'employee-clear') {
        return;
    }
    snoozeProactiveItem(id);
    snoozeTick.value += 1;
}

function rowClass(variant) {
    if (variant === 'warn') {
        return 'border-l-2 border-l-amber-400/70 bg-amber-500/[0.06]';
    }
    if (variant === 'accent') {
        return 'border-l-2 border-l-[var(--accent)]/80 bg-[var(--accent)]/[0.06]';
    }

    return 'border-l-2 border-l-[var(--border)] bg-white/[0.02]';
}
</script>

<template>
    <ul class="flex flex-col gap-2" aria-label="Suggested next steps">
        <li
            v-for="item in items"
            :key="item.id"
            class="flowos-next-step-row flex min-w-0 flex-col gap-1 rounded-lg py-2 pl-2.5 pr-2"
            :class="rowClass(item.variant)"
        >
            <div class="flex items-start justify-between gap-2">
                <span class="text-[9px] font-bold uppercase tracking-wider text-[var(--muted)]">{{ item.title }}</span>
                <button
                    v-if="item.id !== 'all-clear' && item.id !== 'employee-clear'"
                    type="button"
                    class="shrink-0 rounded border border-[var(--border)]/80 px-1.5 py-0.5 text-[9px] font-semibold text-[var(--muted)] hover:border-[var(--accent-border)] hover:text-[var(--text)]"
                    @click="snooze(item.id)"
                >
                    Snooze
                </button>
            </div>
            <p class="text-[11px] leading-relaxed text-[var(--text)]">{{ item.body }}</p>
            <div class="flex min-h-[1rem] items-center">
                <a
                    v-if="item.href && item.href.startsWith('#')"
                    :href="item.href"
                    class="text-[10px] font-semibold text-[var(--accent)] underline-offset-2 hover:underline"
                >
                    Jump
                </a>
                <Link
                    v-else-if="item.href"
                    :href="item.href"
                    class="text-[10px] font-semibold text-[var(--accent)] underline-offset-2 hover:underline"
                >
                    Open
                </Link>
            </div>
        </li>
    </ul>
</template>
