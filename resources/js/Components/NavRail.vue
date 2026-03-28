<script setup>
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({
    items: { type: Array, default: () => [] },
});

const iconMap = {
    dashboard: '◉',
    jobs: '⚙',
    invoices: '🧾',
    expenses: '◇',
    customers: '👤',
    employees: '👥',
    reports: '📊',
    settings: '⚙',
    approve: '✓',
    checklist: '☰',
    key: '🔑',
    home: '⌂',
    grid: '▦',
    bills: '🧾',
    spend: '₹',
    people: '◎',
    logout: '⎋',
};

function iconFor(key) {
    return iconMap[key] || '·';
}

function isActive(href) {
    try {
        const u = new URL(href, window.location.origin);

        return u.pathname === window.location.pathname;
    } catch {
        return false;
    }
}

const rows = computed(() => props.items.filter((i) => i.href));
</script>

<template>
    <nav class="flex flex-col gap-0.5 px-3 py-2" aria-label="Main">
        <Link
            v-for="(item, idx) in rows"
            :key="idx"
            :href="item.href"
            class="flowos-press flex items-center gap-3 rounded-[10px] border-l-[3px] border-transparent py-2.5 pl-[10px] pr-3 text-[13px] font-medium leading-snug text-[var(--sidebar-text)] transition-colors duration-200 ease-out hover:bg-[var(--sidebar-hover)]"
            :class="
                isActive(item.href) || item.active
                    ? 'nav-glow-active glass-edge border-l-[var(--accent)] bg-white/[0.08]'
                    : 'opacity-95'
            "
        >
            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-[8px] bg-white/[0.06] text-base">
                {{ iconFor(item.icon) }}
            </span>
            <span class="truncate">{{ item.label }}</span>
        </Link>
    </nav>
</template>
