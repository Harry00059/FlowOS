<script setup>
import { Link, usePage } from '@inertiajs/vue3';
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';
import AdminShellSidebar from '../Components/AdminShellSidebar.vue';
import AppShellTopBarActions from '../Components/AppShellTopBarActions.vue';
import CommandPalette from '../Components/CommandPalette.vue';
import MobileBottomNav from '../Components/MobileBottomNav.vue';
import { useAdminShellSidebar } from '../composables/useAdminShellSidebar';
import { addManagedWindowListener, revealClassByViewport } from '../lib/animationUtils';
import { motion } from '../motion/orchestrator';
import { readStoredShellContentTexture } from '../lib/shellContentTextures';
import { bindShortcutRoot, shortcutHelpList } from '../lib/shortcuts';

const page = usePage();

const props = defineProps({
    title: { type: String, default: '' },
});

const mobileNavItems = computed(() => page.props.mobileNavItems ?? []);
const flowos = computed(() => page.props.flowos ?? {});

const { syncSidebarRefFromBody, applySidebarModeFromServer, initSidebarFromLocalStorage } = useAdminShellSidebar();

const greetingFirstName = computed(() => {
    const raw = page.props.auth?.user?.name;
    if (!raw || typeof raw !== 'string') {
        return 'there';
    }
    const first = raw.trim().split(/\s+/)[0];

    return first || 'there';
});

const shortcutsOpen = ref(false);
const reduceGlass = ref(false);
const flashVisible = ref(true);
const scrollProgressPct = ref(0);
const showMainScrollTop = ref(false);
const readingMode = ref(false);

/** Main column backdrop (synced with Appearance → Main backdrop). */
const shellBackdropId = ref(readStoredShellContentTexture());

const MAIN_READING_LS = 'flowos.readingMode';
let removeShortcutToggleListener = null;
let cleanupReveal = null;
let offMainScroll = null;
let offWinScroll = null;

const flashSuccess = computed(() => page.props.flash?.success ?? '');
const flashError = computed(() => page.props.flash?.error ?? '');

function getMainScrollEl() {
    return document.getElementById('flowos-main-content');
}

function isMainScrollContainer(el) {
    if (!el) {
        return false;
    }
    const y = getComputedStyle(el).overflowY;
    return (y === 'auto' || y === 'scroll') && el.scrollHeight > el.clientHeight + 2;
}

function updateMainScrollUi() {
    const main = getMainScrollEl();
    let scrollTop = 0;
    let max = 0;

    if (isMainScrollContainer(main)) {
        scrollTop = main.scrollTop;
        max = main.scrollHeight - main.clientHeight;
    } else {
        const doc = document.documentElement;
        scrollTop = window.scrollY || doc.scrollTop || 0;
        max = Math.max(0, doc.scrollHeight - window.innerHeight);
    }

    scrollProgressPct.value = max <= 0 ? 0 : Math.min(100, Math.round((scrollTop / max) * 100));
    showMainScrollTop.value = scrollTop > 340;
}

function scrollMainToTop() {
    const main = getMainScrollEl();
    if (isMainScrollContainer(main)) {
        main.scrollTo({ top: 0, behavior: 'smooth' });
    } else {
        window.scrollTo({ top: 0, behavior: 'smooth' });
    }
}

function applyReadingModeToDocument() {
    if (readingMode.value) {
        document.documentElement.setAttribute('data-flowos-reading-mode', 'on');
    } else {
        document.documentElement.removeAttribute('data-flowos-reading-mode');
    }
}

function toggleReadingMode() {
    readingMode.value = !readingMode.value;
    applyReadingModeToDocument();
    try {
        localStorage.setItem(MAIN_READING_LS, readingMode.value ? '1' : '0');
    } catch {
        //
    }
}

function attachMainScrollListeners() {
    detachMainScrollListeners();
    const main = getMainScrollEl();
    const onScroll = () => updateMainScrollUi();
    if (main) {
        main.addEventListener('scroll', onScroll, { passive: true });
        offMainScroll = () => main.removeEventListener('scroll', onScroll);
    }
    window.addEventListener('scroll', onScroll, { passive: true });
    offWinScroll = () => window.removeEventListener('scroll', onScroll);
}

function detachMainScrollListeners() {
    offMainScroll?.();
    offWinScroll?.();
    offMainScroll = null;
    offWinScroll = null;
}

watch(
    () => page.url,
    () => {
        flashVisible.value = true;
        const main = getMainScrollEl();
        motion.routeChange(main);
        nextTick(() => {
            updateMainScrollUi();
        });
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

function initShellUiPrefsFromLocalStorage() {
    try {
        const scale = localStorage.getItem('ui.scale');
        if (scale === 'sm' || scale === 'md' || scale === 'lg') {
            document.documentElement.setAttribute('data-ui-scale', scale);
        }
        if (localStorage.getItem('ui.forceReducedMotion') === '1') {
            document.documentElement.setAttribute('data-flowos-reduced-motion', 'on');
        }
        if (localStorage.getItem('ui.focusMode') === '1') {
            document.body.classList.add('flowos-focus-mode');
        }
        const rc = localStorage.getItem('ui.reduceChrome');
        if (rc === '1') {
            reduceGlass.value = true;
            document.documentElement.setAttribute('data-chrome', 'solid');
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

function toggleReduceChrome() {
    reduceGlass.value = !reduceGlass.value;
    if (reduceGlass.value) {
        document.documentElement.setAttribute('data-chrome', 'solid');
    } else {
        document.documentElement.removeAttribute('data-chrome');
    }
    try {
        localStorage.setItem('ui.reduceChrome', reduceGlass.value ? '1' : '0');
    } catch {
        //
    }
}

function onResizeScrollUi() {
    updateMainScrollUi();
}

onMounted(() => {
    initThemeFromLocalStorage();
    initShellUiPrefsFromLocalStorage();
    initSidebarFromLocalStorage();
    syncSidebarRefFromBody();
    bindShortcutRoot();
    hydratePrefs();
    syncMobileNavBodyClass();
    try {
        readingMode.value = localStorage.getItem(MAIN_READING_LS) === '1';
    } catch {
        readingMode.value = false;
    }
    applyReadingModeToDocument();
    removeShortcutToggleListener = addManagedWindowListener('flowos:toggle-shortcuts-help', onToggleShortcutsHelp);
    cleanupReveal = revealClassByViewport();
    nextTick(() => {
        attachMainScrollListeners();
        updateMainScrollUi();
    });
    window.addEventListener('resize', onResizeScrollUi, { passive: true });
});

watch(mobileNavItems, () => syncMobileNavBodyClass(), { deep: true });

onUnmounted(() => {
    document.body.classList.remove('has-mobile-nav');
    detachMainScrollListeners();
    window.removeEventListener('resize', onResizeScrollUi);
    document.documentElement.removeAttribute('data-flowos-reading-mode');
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
                <div class="flowos-shell-backdrop-anchor" aria-hidden="true">
                    <Transition name="flowos-shell-backdrop" mode="out-in">
                        <div
                            v-if="shellBackdropId !== 'none'"
                            :key="shellBackdropId"
                            class="flowos-shell-backdrop"
                            :class="`flowos-shell-backdrop--${shellBackdropId}`"
                        >
                            <span v-if="shellBackdropId === 'glass'" class="flowos-shell-backdrop__noise" />
                        </div>
                    </Transition>
                </div>
                <header
                    class="admin-topbar app-shell-topbar flowos-topbar-header glass-panel glass-edge sticky top-0 z-30 flex flex-nowrap items-center gap-x-3 border-b border-transparent px-3 pt-[max(0px,env(safe-area-inset-top,0px))] pb-2 sm:gap-x-4 sm:px-4 sm:pb-2.5"
                    role="banner"
                >
                    <div class="admin-topbar__cluster admin-topbar__cluster--wayfinding min-w-0 flex-1">
                        <h1
                            id="app-shell-page-title"
                            class="admin-topbar__page-title truncate text-[15px] font-semibold leading-snug tracking-tight text-[var(--text)] sm:text-base"
                        >
                            {{ props.title || 'Workspace' }}
                        </h1>
                        <p class="admin-topbar__greeting mt-0.5 text-[11px] leading-tight text-[var(--muted)] sm:text-xs">
                            <span class="font-medium">Hello,</span>
                            <span class="font-semibold text-[var(--text)]"> {{ greetingFirstName }}</span>
                        </p>
                    </div>
                    <div class="admin-topbar__rule" aria-hidden="true" />
                    <div class="admin-topbar__cluster admin-topbar__cluster--end min-w-0 shrink-0">
                        <!-- ⌘K only — Search trigger lives on sidebar dock (no duplicate). -->
                        <CommandPalette :show-trigger="false" />
                        <AppShellTopBarActions
                            v-model:shell-texture="shellBackdropId"
                            :reduce-chrome="reduceGlass"
                            :toggle-density="toggleDensity"
                            :toggle-theme="toggleTheme"
                            :set-accent-hue="setAccentHue"
                            :toggle-reduce-chrome="toggleReduceChrome"
                        />
                    </div>
                </header>

                <main
                    id="flowos-main-content"
                    class="admin-page flowos-page flowos-main-content min-h-0 flex-1 flex flex-col"
                    tabindex="-1"
                    aria-labelledby="app-shell-page-title"
                >
                    <div class="flowos-main-progress" aria-hidden="true">
                        <div
                            class="flowos-main-progress__bar"
                            :style="{ width: `${scrollProgressPct}%` }"
                        />
                    </div>

                    <Transition name="flowos-flash">
                        <div
                            v-if="flashVisible && (flashSuccess || flashError)"
                            :key="String(flashError || flashSuccess)"
                            class="flowos-main-flash mb-5 flex items-start justify-between gap-4 rounded-xl border px-4 py-3.5 text-[15px] leading-relaxed shadow-sm sm:px-5 sm:py-4"
                            :class="
                                flashError
                                    ? 'border-red-500/35 bg-red-500/10 text-red-100'
                                    : 'border-emerald-500/35 bg-emerald-500/10 text-emerald-100'
                            "
                            role="status"
                        >
                            <span class="min-w-0 flex-1 break-words">{{ flashError || flashSuccess }}</span>
                            <button
                                type="button"
                                class="flowos-main-flash-dismiss admin-topbar-btn admin-topbar-btn--ghost min-h-11 min-w-11 shrink-0 border border-[var(--border)] px-3 py-2 text-xs font-semibold uppercase tracking-wide sm:min-h-10 sm:min-w-0"
                                @click="flashVisible = false"
                            >
                                Dismiss
                            </button>
                        </div>
                    </Transition>

                    <div class="flowos-main-slot min-w-0 flex-1">
                        <slot />
                    </div>

                    <div class="flowos-main-floating-tools" aria-label="Page tools">
                        <button
                            v-if="showMainScrollTop"
                            type="button"
                            class="flowos-main-scroll-top"
                            title="Back to top"
                            aria-label="Scroll back to top"
                            @click="scrollMainToTop"
                        >
                            <i class="pi pi-arrow-up" aria-hidden="true" />
                        </button>
                        <button
                            type="button"
                            class="flowos-main-reading-toggle"
                            :aria-pressed="readingMode"
                            :title="readingMode ? 'Standard layout' : 'Comfortable reading (larger type & spacing)'"
                            :aria-label="readingMode ? 'Use standard layout' : 'Use comfortable reading layout'"
                            @click="toggleReadingMode"
                        >
                            <i class="pi pi-book" aria-hidden="true" />
                        </button>
                    </div>
                </main>
            </div>
        </div>

        <MobileBottomNav :items="mobileNavItems" />

        <Transition
            enter-active-class="transition-opacity duration-200 ease-out"
            leave-active-class="transition-opacity duration-150 ease-in"
            enter-from-class="opacity-0"
            leave-to-class="opacity-0"
        >
            <div
                v-if="shortcutsOpen"
                class="fixed inset-0 z-[180] flex items-center justify-center bg-black/50 p-4 backdrop-blur-md supports-[backdrop-filter]:bg-black/40"
                role="dialog"
                aria-modal="true"
                aria-labelledby="flowos-shortcuts-title"
                @click.self="shortcutsOpen = false"
            >
                <div
                    class="flowos-shell-dialog glass-panel glass-panel--modal w-full max-w-sm rounded-2xl p-5 shadow-[0_24px_48px_rgba(0,0,0,0.28)] ring-1 ring-[var(--border)]"
                    @click.stop
                >
                    <h3 id="flowos-shortcuts-title" class="mb-1 text-sm font-bold text-[var(--text)]">Shortcuts</h3>
                    <p class="mb-3 text-[11px] text-[var(--muted)]">Quick keys while focused in the app (where supported).</p>
                    <ul class="max-h-[min(50vh,320px)] space-y-2 overflow-y-auto overscroll-contain text-sm text-[var(--text)]">
                        <li
                            v-for="(s, i) in shortcutHelpList()"
                            :key="i"
                            class="flex items-baseline justify-between gap-4 rounded-lg py-1.5"
                        >
                            <span class="min-w-0 text-[13px] leading-snug">{{ s.label }}</span>
                            <kbd
                                class="shrink-0 rounded-md border border-[var(--border)] bg-[var(--surface2)] px-1.5 py-0.5 font-mono text-[11px] text-[var(--muted)]"
                            >
                                {{ s.keys }}
                            </kbd>
                        </li>
                    </ul>
                    <button
                        type="button"
                        class="admin-topbar-btn mt-5 w-full justify-center rounded-xl border border-[var(--border)] py-2.5 text-sm font-semibold"
                        @click="shortcutsOpen = false"
                    >
                        Close
                    </button>
                </div>
            </div>
        </Transition>
    </div>
</template>
