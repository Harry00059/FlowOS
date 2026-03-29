<script setup>
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { shellSidebarMode } from '../composables/useAdminShellSidebar';
import {
    MAX_PINS,
    PINS_STORAGE_KEY,
    SECTIONS_OPEN_STORAGE_KEY,
    SHELL_NAV_SECTION_ORDER,
    isNavLinkActive,
    longestActiveNavPath,
    normalizeHrefKey,
    sectionForNavItem,
    shellNavIconClass,
} from '../lib/shellNavShared';

const props = defineProps({
    /** Primary shell links (Dashboard, Settings, …). */
    items: { type: Array, default: () => [] },
    /** Future FlowOS AI links — empty until wired. */
    aiItems: { type: Array, default: () => [] },
});

const page = usePage();

const navRootEl = ref(null);
const pins = ref(/** @type {string[]} */ ([]));
const sectionOpen = ref(/** @type {Record<string, boolean>} */ ({}));
const pendingPath = ref('');

let offStart = () => {};
let offFinish = () => {};

const rows = computed(() => (props.items || []).filter((i) => i.href));

const aiRows = computed(() => (props.aiItems || []).filter((i) => i.href));

const navPathname = computed(() => {
    const u = page.url || '';
    if (u.startsWith('/')) {
        return u.split('?')[0] || '';
    }
    try {
        return new URL(u, window.location.origin).pathname;
    } catch {
        return typeof window !== 'undefined' ? window.location.pathname : '';
    }
});

const longestPath = computed(() => longestActiveNavPath(rows.value, navPathname.value));

const isRail = computed(() => shellSidebarMode.value === 'rail');

function loadPins() {
    try {
        const raw = localStorage.getItem(PINS_STORAGE_KEY);
        const arr = raw ? JSON.parse(raw) : [];
        pins.value = Array.isArray(arr) ? arr.slice(0, MAX_PINS).map(String) : [];
    } catch {
        pins.value = [];
    }
}

function savePins() {
    try {
        localStorage.setItem(PINS_STORAGE_KEY, JSON.stringify(pins.value));
    } catch {
        //
    }
}

function loadSectionOpen() {
    try {
        const raw = localStorage.getItem(SECTIONS_OPEN_STORAGE_KEY);
        sectionOpen.value = raw && typeof raw === 'string' ? JSON.parse(raw) : {};
    } catch {
        sectionOpen.value = {};
    }
}

function saveSectionOpen() {
    try {
        localStorage.setItem(SECTIONS_OPEN_STORAGE_KEY, JSON.stringify(sectionOpen.value));
    } catch {
        //
    }
}

function isPinned(href) {
    return pins.value.includes(normalizeHrefKey(href));
}

function togglePin(href, e) {
    e?.preventDefault();
    e?.stopPropagation();
    const key = normalizeHrefKey(href);
    const idx = pins.value.indexOf(key);
    if (idx >= 0) {
        pins.value = pins.value.filter((_, i) => i !== idx);
    } else if (pins.value.length < MAX_PINS) {
        pins.value = [...pins.value, key];
    } else {
        pins.value = [...pins.value.slice(1), key];
    }
    savePins();
}

function sectionIsOpen(name) {
    if (sectionOpen.value[name] === undefined) {
        return true;
    }

    return Boolean(sectionOpen.value[name]);
}

function toggleSection(name) {
    const next = !sectionIsOpen(name);
    sectionOpen.value = { ...sectionOpen.value, [name]: next };
    saveSectionOpen();
}

const pinnedItems = computed(() => {
    const set = new Set(pins.value);

    return rows.value.filter((item) => set.has(normalizeHrefKey(item.href)));
});

const unpinnedItems = computed(() => {
    const set = new Set(pins.value);

    return rows.value.filter((item) => !set.has(normalizeHrefKey(item.href)));
});

const sectionsGrouped = computed(() => {
    const map = new Map();
    for (const item of unpinnedItems.value) {
        const s = sectionForNavItem(item);
        if (!map.has(s)) {
            map.set(s, []);
        }
        map.get(s).push(item);
    }
    const out = [];
    for (const name of SHELL_NAV_SECTION_ORDER) {
        const items = map.get(name);
        if (items?.length) {
            out.push({ name, items });
        }
    }
    for (const [name, items] of map) {
        if (!SHELL_NAV_SECTION_ORDER.includes(name) && items.length) {
            out.push({ name, items });
        }
    }

    return out;
});

const railOrderedItems = computed(() => {
    const seen = new Set();
    const out = [];
    for (const item of pinnedItems.value) {
        const k = normalizeHrefKey(item.href);
        if (!seen.has(k)) {
            seen.add(k);
            out.push(item);
        }
    }
    for (const sec of sectionsGrouped.value) {
        for (const item of sec.items) {
            const k = normalizeHrefKey(item.href);
            if (!seen.has(k)) {
                seen.add(k);
                out.push(item);
            }
        }
    }

    return out;
});

function linkActive(item) {
    return isNavLinkActive(item, longestPath.value);
}

function linkPending(href) {
    if (!pendingPath.value || !href) {
        return false;
    }
    try {
        return new URL(href, window.location.origin).pathname === pendingPath.value;
    } catch {
        return false;
    }
}

function focusableNavLinks() {
    const root = navRootEl.value;
    if (!root) {
        return [];
    }

    return [...root.querySelectorAll('a.nav-rail-link[href]')];
}

function onNavKeydown(e) {
    if (e.key !== 'ArrowDown' && e.key !== 'ArrowUp') {
        return;
    }
    const links = focusableNavLinks();
    if (!links.length) {
        return;
    }
    const docActive = document.activeElement;
    const i = links.indexOf(docActive);
    if (i < 0) {
        return;
    }
    e.preventDefault();
    const delta = e.key === 'ArrowDown' ? 1 : -1;
    const next = links[i + delta];
    if (next) {
        next.focus();
    }
}

onMounted(() => {
    loadPins();
    loadSectionOpen();
    const r1 = router.on('start', (event) => {
        const url = event.detail?.visit?.url || '';
        try {
            pendingPath.value = new URL(url, window.location.origin).pathname;
        } catch {
            pendingPath.value = String(url).split('?')[0] || '';
        }
    });
    const r2 = router.on('finish', () => {
        pendingPath.value = '';
    });
    offStart = typeof r1 === 'function' ? r1 : () => {};
    offFinish = typeof r2 === 'function' ? r2 : () => {};
});

onUnmounted(() => {
    if (typeof offStart === 'function') {
        offStart();
    }
    if (typeof offFinish === 'function') {
        offFinish();
    }
});

const longestAiPath = computed(() => longestActiveNavPath(aiRows.value, navPathname.value));
</script>

<template>
    <nav
        ref="navRootEl"
        class="flowos-layout-menu-nav flowos-nav-rail-root h-full min-h-0"
        aria-label="Main"
        @keydown="onNavKeydown"
    >
        <!-- Rail: single stack, icon tooltips via data-nav-tip -->
        <template v-if="isRail">
            <ol class="layout-menu layout-menu--rail-flat">
                <li v-for="(item, idx) in railOrderedItems" :key="'r-' + normalizeHrefKey(item.href)">
                    <Link
                        :href="item.href"
                        :title="item.label"
                        :aria-current="linkActive(item) || item.active ? 'page' : undefined"
                        :data-nav-tip="item.label"
                        class="nav-rail-link layout-menu-link"
                        :class="{
                            'nav-rail-link--active router-link-active': linkActive(item) || item.active,
                            'nav-rail-link--pending': linkPending(item.href),
                        }"
                        :style="{ '--nav-stagger': idx }"
                    >
                        <span class="menu-icon nav-rail-icon" aria-hidden="true">
                            <i :class="shellNavIconClass(item.icon)" />
                        </span>
                        <span class="shell-sidebar-label nav-rail-label">{{ item.label }}</span>
                    </Link>
                </li>
            </ol>
        </template>

        <!-- Expanded: pinned + grouped sections -->
        <template v-else>
            <div
                v-if="pinnedItems.length"
                class="flowos-nav-section flowos-nav-section--pinned"
            >
                <div class="flowos-nav-section__masthead" role="presentation">
                    <span class="flowos-nav-section__title">Pinned</span>
                </div>
                <ol class="layout-menu">
                    <li v-for="(item, idx) in pinnedItems" :key="'p-' + normalizeHrefKey(item.href)">
                        <div class="nav-rail-row">
                            <Link
                                :href="item.href"
                                :title="item.label"
                                :aria-current="linkActive(item) || item.active ? 'page' : undefined"
                                class="nav-rail-link layout-menu-link nav-rail-link--main"
                                :class="{
                                    'nav-rail-link--active router-link-active': linkActive(item) || item.active,
                                    'nav-rail-link--pending': linkPending(item.href),
                                }"
                                :style="{ '--nav-stagger': idx }"
                            >
                                <span class="menu-icon nav-rail-icon" aria-hidden="true">
                                    <i :class="shellNavIconClass(item.icon)" />
                                </span>
                                <span class="shell-sidebar-label nav-rail-label">{{ item.label }}</span>
                            </Link>
                            <button
                                type="button"
                                class="nav-rail-pin-btn"
                                title="Remove from pinned"
                                :aria-label="'Unpin ' + item.label"
                                :aria-pressed="true"
                                @click="togglePin(item.href, $event)"
                            >
                                <i class="pi pi-star-fill" aria-hidden="true" />
                            </button>
                        </div>
                    </li>
                </ol>
            </div>

            <details
                v-for="(section, sIdx) in sectionsGrouped"
                :key="section.name"
                class="flowos-nav-section"
                :open="sectionIsOpen(section.name)"
            >
                <summary
                    class="flowos-nav-section__summary"
                    @click.prevent="toggleSection(section.name)"
                >
                    <span class="flowos-nav-section__title">{{ section.name }}</span>
                    <i class="flowos-nav-section__chev pi pi-angle-down" aria-hidden="true" />
                </summary>
                <ol class="layout-menu">
                    <li v-for="(item, idx) in section.items" :key="section.name + '-' + normalizeHrefKey(item.href)">
                        <div class="nav-rail-row">
                            <Link
                                :href="item.href"
                                :title="item.label"
                                :aria-current="linkActive(item) || item.active ? 'page' : undefined"
                                class="nav-rail-link layout-menu-link nav-rail-link--main"
                                :class="{
                                    'nav-rail-link--active router-link-active': linkActive(item) || item.active,
                                    'nav-rail-link--pending': linkPending(item.href),
                                }"
                                :style="{ '--nav-stagger': sIdx * 4 + idx }"
                            >
                                <span class="menu-icon nav-rail-icon" aria-hidden="true">
                                    <i :class="shellNavIconClass(item.icon)" />
                                </span>
                                <span class="shell-sidebar-label nav-rail-label">{{ item.label }}</span>
                            </Link>
                            <button
                                type="button"
                                class="nav-rail-pin-btn"
                                :title="isPinned(item.href) ? 'Unpin' : 'Pin to top'"
                                :aria-label="(isPinned(item.href) ? 'Unpin ' : 'Pin ') + item.label"
                                :aria-pressed="isPinned(item.href)"
                                @click="togglePin(item.href, $event)"
                            >
                                <i
                                    :class="isPinned(item.href) ? 'pi pi-star-fill' : 'pi pi-star'"
                                    aria-hidden="true"
                                />
                            </button>
                        </div>
                    </li>
                </ol>
            </details>
        </template>

        <div
            class="flowos-nav-ai-block"
            :class="{ 'flowos-nav-ai-block--empty': aiRows.length === 0 }"
        >
            <div class="flowos-nav-section-rule" role="presentation" aria-hidden="true" />

            <span class="menu-child-category flowos-menu-child-category flowos-sidebar-ai-head">
                <span class="flowos-sidebar-ai-head__brand">FlowOS</span><span class="flowos-sidebar-ai-head__accent"> AI</span>
            </span>

            <p
                v-if="aiRows.length === 0 && !isRail"
                class="flowos-nav-ai-empty"
            >
                Shortcuts for AI-assisted workflows will show here when enabled for your workspace.
            </p>

            <ol
                v-if="aiRows.length"
                class="layout-menu layout-menu--flowos-ai"
                aria-label="FlowOS AI"
            >
                <li v-for="(item, idx) in aiRows" :key="'ai-' + idx">
                    <Link
                        :href="item.href"
                        :title="item.label"
                        :aria-current="isNavLinkActive(item, longestAiPath) || item.active ? 'page' : undefined"
                        :data-nav-tip="isRail ? item.label : undefined"
                        class="nav-rail-link layout-menu-link"
                        :class="{
                            'nav-rail-link--active router-link-active': isNavLinkActive(item, longestAiPath) || item.active,
                            'nav-rail-link--pending': linkPending(item.href),
                        }"
                        :style="{ '--nav-stagger': idx }"
                    >
                        <span class="menu-icon nav-rail-icon" aria-hidden="true">
                            <i :class="shellNavIconClass(item.icon)" />
                        </span>
                        <span class="shell-sidebar-label nav-rail-label">{{ item.label }}</span>
                    </Link>
                </li>
            </ol>
        </div>
    </nav>
</template>
