<script setup>
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({
    /** Primary shell links (Dashboard, Settings, …). */
    items: { type: Array, default: () => [] },
    /** Future FlowOS AI links — empty until wired. */
    aiItems: { type: Array, default: () => [] },
});

/** PrimeIcons class pairs (same pattern as PrimeVue showcase: `<i class="pi pi-…">`). */
const iconMap = {
    dashboard: 'pi pi-th-large',
    jobs: 'pi pi-briefcase',
    invoices: 'pi pi-receipt',
    expenses: 'pi pi-wallet',
    customers: 'pi pi-users',
    employees: 'pi pi-id-card',
    reports: 'pi pi-chart-bar',
    settings: 'pi pi-cog',
    approve: 'pi pi-check-circle',
    checklist: 'pi pi-list-check',
    key: 'pi pi-key',
    home: 'pi pi-home',
    grid: 'pi pi-th-large',
    bills: 'pi pi-file',
    spend: 'pi pi-credit-card',
    people: 'pi pi-users',
    logout: 'pi pi-sign-out',
};

function iconClass(key) {
    const k = typeof key === 'string' ? key : '';

    return iconMap[k] || 'pi pi-circle';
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

const aiRows = computed(() => props.aiItems.filter((i) => i.href));
</script>

<template>
    <!-- PrimeVue showcase pattern: layout-menu + menu-icon + pi pi-* -->
    <nav class="flowos-layout-menu-nav h-full min-h-0" aria-label="Main">
        <span class="menu-child-category flowos-menu-child-category">Navigate</span>
        <ol class="layout-menu">
            <li v-for="(item, idx) in rows" :key="idx">
                <Link
                    :href="item.href"
                    :title="item.label"
                    :aria-current="isActive(item.href) || item.active ? 'page' : undefined"
                    class="nav-rail-link layout-menu-link"
                    :class="{ 'nav-rail-link--active router-link-active': isActive(item.href) || item.active }"
                    :style="{ '--nav-stagger': idx }"
                >
                    <span class="menu-icon nav-rail-icon" aria-hidden="true">
                        <i :class="iconClass(item.icon)" />
                    </span>
                    <span class="shell-sidebar-label nav-rail-label">{{ item.label }}</span>
                </Link>
            </li>
        </ol>

        <div
            class="flowos-nav-ai-block"
            :class="{ 'flowos-nav-ai-block--empty': aiRows.length === 0 }"
        >
            <div class="flowos-nav-section-rule" role="presentation" aria-hidden="true" />

            <span class="menu-child-category flowos-menu-child-category flowos-sidebar-ai-head">
                <span class="flowos-sidebar-ai-head__brand">FlowOS</span><span class="flowos-sidebar-ai-head__accent"> AI</span>
            </span>
            <ol class="layout-menu layout-menu--flowos-ai" aria-label="FlowOS AI">
                <li v-for="(item, idx) in aiRows" :key="'ai-' + idx">
                    <Link
                        :href="item.href"
                        :title="item.label"
                        :aria-current="isActive(item.href) || item.active ? 'page' : undefined"
                        class="nav-rail-link layout-menu-link"
                        :class="{ 'nav-rail-link--active router-link-active': isActive(item.href) || item.active }"
                        :style="{ '--nav-stagger': idx }"
                    >
                        <span class="menu-icon nav-rail-icon" aria-hidden="true">
                            <i :class="iconClass(item.icon)" />
                        </span>
                        <span class="shell-sidebar-label nav-rail-label">{{ item.label }}</span>
                    </Link>
                </li>
            </ol>
        </div>
    </nav>
</template>
