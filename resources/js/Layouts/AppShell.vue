<script setup>
import { Link, usePage } from '@inertiajs/vue3';
import { computed, defineAsyncComponent, onMounted, onUnmounted, ref, watch } from 'vue';
import AdminShellSidebar from '../Components/AdminShellSidebar.vue';
import AppShellTopBarActions from '../Components/AppShellTopBarActions.vue';
import CommandPalette from '../Components/CommandPalette.vue';
import MobileBottomNav from '../Components/MobileBottomNav.vue';
import MobileNavDrawer from '../Components/MobileNavDrawer.vue';
import { useAdminShellSidebar } from '../composables/useAdminShellSidebar';
import { addManagedWindowListener, revealClassByViewport } from '../lib/animationUtils';
import { motion } from '../motion/orchestrator';
import { bindShortcutRoot, shortcutHelpList } from '../lib/shortcuts';

const page = usePage();

const props = defineProps({
    title: { type: String, default: '' },
    /** @type {{ label: string, href?: string }[]} */
    breadcrumbs: { type: Array, default: () => [] },
});

const shellNav = computed(() => page.props.shellNav ?? []);
const mobileNavItems = computed(() => page.props.mobileNavItems ?? []);
const flowos = computed(() => page.props.flowos ?? {});
const flowchatEnabled = computed(() => Boolean(flowos.value.flowchatEnabled));
const FlowChatLauncher = defineAsyncComponent(() => import('../components/flowchat/ChatLauncher.vue'));

const { syncSidebarRefFromBody, applySidebarModeFromServer, initSidebarFromLocalStorage } = useAdminShellSidebar();

const greetingFirstName = computed(() => {
    const raw = page.props.auth?.user?.name;
    if (!raw || typeof raw !== 'string') {
        return 'there';
    }
    const first = raw.trim().split(/\s+/)[0];

    return first || 'there';
});

const mobileOpen = ref(false);
const shortcutsOpen = ref(false);
const reduceGlass = ref(false);
const flashVisible = ref(true);
let removeShortcutToggleListener = null;
let cleanupReveal = null;

const flashSuccess = computed(() => page.props.flash?.success ?? '');
const flashError = computed(() => page.props.flash?.error ?? '');

watch(
    () => page.url,
    () => {
        flashVisible.value = true;
        const main = document.getElementById('flowos-main-content');
        motion.routeChange(main);
    },
);

function initThemeFromLocalStorage() {
    try {
        const v = localStorage.getItem('sst-theme');
        if (v === 'light' || v === 'dark') {
            document.documentElement.setAttribute('data-theme', v);
        }
    } catch {
        //
    }
}

function toggleDensity() {
    const body = document.body;
    const cur = body.getAttribute('data-density') === 'compact' ? 'compact' : 'default';
    const next = cur === 'compact' ? 'default' : 'compact';
    body.setAttribute('data-density', next);
    try {
        localStorage.setItem('ui.density', next);
    } catch {
        //
    }
}

function toggleTheme() {
    const root = document.documentElement;
    const next = root.getAttribute('data-theme') === 'light' ? 'dark' : 'light';
    root.setAttribute('data-theme', next);
    try {
        localStorage.setItem('sst-theme', next);
    } catch {
        //
    }
}

function setAccentHue(h) {
    document.documentElement.style.setProperty('--user-accent-h', String(h));
    document.documentElement.setAttribute('data-user-accent-h', String(h));
}

async function hydratePrefs() {
    const url = flowos.value.uiPreferencesUrl;
    if (!url) {
        return;
    }
    try {
        const r = await fetch(url, { credentials: 'same-origin', headers: { Accept: 'application/json' } });
        const d = await r.json().catch(() => ({}));
        const data = d.data !== undefined ? d.data : {};
        if (data.theme === 'light' || data.theme === 'dark') {
            document.documentElement.setAttribute('data-theme', data.theme);
        }
        if (data.density === 'compact' || data.density === 'default') {
            document.body.setAttribute('data-density', data.density);
        }
        if (typeof data.accent_hue === 'number') {
            setAccentHue(data.accent_hue);
        }
        if (data.reduce_glass) {
            reduceGlass.value = true;
            document.documentElement.setAttribute('data-chrome', 'solid');
        }
        if (data.sidebar_mode === 'rail' || data.sidebar_mode === 'expanded') {
            applySidebarModeFromServer(data.sidebar_mode);
        }
    } catch {
        //
    }
}

function syncMobileNavBodyClass() {
    if (mobileNavItems.value.length > 0) {
        document.body.classList.add('has-mobile-nav');
    } else {
        document.body.classList.remove('has-mobile-nav');
    }
}

function onToggleShortcutsHelp() {
    shortcutsOpen.value = !shortcutsOpen.value;
}

onMounted(() => {
    initThemeFromLocalStorage();
    initSidebarFromLocalStorage();
    syncSidebarRefFromBody();
    bindShortcutRoot();
    hydratePrefs();
    syncMobileNavBodyClass();
    removeShortcutToggleListener = addManagedWindowListener('flowos:toggle-shortcuts-help', onToggleShortcutsHelp);
    cleanupReveal = revealClassByViewport();
});

watch(mobileNavItems, () => syncMobileNavBodyClass(), { deep: true });

onUnmounted(() => {
    document.body.classList.remove('has-mobile-nav');
    removeShortcutToggleListener?.();
    cleanupReveal?.();
    removeShortcutToggleListener = null;
    cleanupReveal = null;
});
</script>

<template>
    <div class="relative flex min-h-0 min-w-0 flex-1 flex-col bg-[var(--bg)] text-[var(--text)]" :data-chrome="reduceGlass ? 'solid' : undefined">
        <a
            href="#flowos-main-content"
            class="sr-only focus:not-sr-only focus:absolute focus:left-3 focus:top-3 focus:z-[200] focus:rounded-xl focus:border focus:border-[var(--border)] focus:bg-[var(--surface)] focus:px-4 focus:py-2 focus:text-sm focus:text-[var(--text)]"
        >
            Skip to main content
        </a>
        <div class="flowos-ambient" aria-hidden="true">
            <div class="flowos-ambient__blob flowos-ambient__blob--a" />
            <div class="flowos-ambient__blob flowos-ambient__blob--b" />
        </div>

        <div class="flowos-inertia-shell">
            <AdminShellSidebar />

            <div class="admin-main relative z-10 flex h-full min-h-0 min-w-0 flex-col">
                <header
                    class="admin-topbar app-shell-topbar glass-panel glass-edge sticky top-0 z-30 flex items-center gap-2 border-b border-transparent pt-[max(0px,env(safe-area-inset-top,0px))] sm:gap-3"
                    role="banner"
                >
                    <div class="admin-topbar__cluster flex min-w-0 flex-1 items-center gap-2 sm:gap-3">
                        <h1
                            id="app-shell-page-title"
                            class="admin-topbar__title-wrap min-w-0 truncate text-sm tracking-tight sm:text-base"
                        >
                            <span v-if="props.title" class="sr-only">{{ props.title }}. </span>
                            <span class="font-medium text-[var(--muted)]">Hello,</span>
                            <span class="font-semibold text-[var(--text)]"> {{ greetingFirstName }}!</span>
                        </h1>
                    </div>
                    <div class="admin-topbar__cluster admin-topbar__cluster--end min-w-0 shrink-0">
                        <!-- ⌘K only — Search trigger lives on sidebar dock (no duplicate). -->
                        <CommandPalette :show-trigger="false" />
                        <AppShellTopBarActions
                            :show-mobile-nav-button="mobileNavItems.length > 0"
                            :mobile-nav-open="mobileOpen"
                            :toggle-density="toggleDensity"
                            :toggle-theme="toggleTheme"
                            :set-accent-hue="setAccentHue"
                            @open-shortcuts="shortcutsOpen = true"
                            @open-mobile-nav="mobileOpen = true"
                        />
                    </div>
                </header>

                <main
                    id="flowos-main-content"
                    class="admin-page flowos-page min-h-0 flex-1"
                    tabindex="-1"
                    aria-labelledby="app-shell-page-title"
                >
                    <nav
                        v-if="props.breadcrumbs?.length"
                        class="mb-4 flex flex-wrap items-center gap-2 text-[11px] text-[var(--muted)]"
                        aria-label="Breadcrumb"
                    >
                        <template v-for="(cr, i) in props.breadcrumbs" :key="i">
                            <Link v-if="cr.href" :href="cr.href" class="hover:text-[var(--accent)]">{{ cr.label }}</Link>
                            <span v-else class="font-medium text-[var(--text)]">{{ cr.label }}</span>
                            <span v-if="i < props.breadcrumbs.length - 1" aria-hidden="true">›</span>
                        </template>
                    </nav>
                    <div
                        v-if="flashVisible && (flashSuccess || flashError)"
                        class="mb-4 flex items-start justify-between gap-3 rounded-xl border px-4 py-3 text-sm"
                        :class="
                            flashError
                                ? 'border-red-500/35 bg-red-500/10 text-red-100'
                                : 'border-emerald-500/35 bg-emerald-500/10 text-emerald-100'
                        "
                        role="status"
                    >
                        <span>{{ flashError || flashSuccess }}</span>
                        <button
                            type="button"
                            class="shrink-0 rounded-lg border border-white/20 px-2 py-0.5 text-[11px] uppercase tracking-wide text-[var(--muted)] hover:text-[var(--text)]"
                            @click="flashVisible = false"
                        >
                            Dismiss
                        </button>
                    </div>
                    <slot />
                </main>
            </div>
        </div>

        <MobileNavDrawer
            :open="mobileOpen"
            :items="shellNav"
            :logout-url="flowos.logoutUrl"
            @close="mobileOpen = false"
        />

        <MobileBottomNav :items="mobileNavItems" />
        <FlowChatLauncher v-if="flowchatEnabled" />

        <div
            v-show="shortcutsOpen"
            class="fixed inset-0 z-[180] flex items-center justify-center bg-black/60 p-4"
            @click.self="shortcutsOpen = false"
        >
            <div class="glass-panel glass-panel--modal max-w-sm rounded-2xl p-4">
                <h3 class="mb-3 text-sm font-bold">Shortcuts</h3>
                <ul class="space-y-2 text-sm text-[var(--text)]">
                    <li v-for="(s, i) in shortcutHelpList()" :key="i" class="flex justify-between gap-4">
                        <span>{{ s.label }}</span>
                        <kbd class="text-[var(--muted)]">{{ s.keys }}</kbd>
                    </li>
                </ul>
                <button type="button" class="mt-4 w-full rounded-xl border border-[var(--border)] py-2" @click="shortcutsOpen = false">
                    Close
                </button>
            </div>
        </div>
    </div>
</template>
