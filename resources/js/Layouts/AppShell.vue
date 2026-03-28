<script setup>
import { Link, usePage } from '@inertiajs/vue3';
import { computed, onMounted, ref, watch } from 'vue';
import CommandPalette from '../Components/CommandPalette.vue';
import MobileNavDrawer from '../Components/MobileNavDrawer.vue';
import NavRail from '../Components/NavRail.vue';
import { bindShortcutRoot, shortcutHelpList } from '../lib/shortcuts';

const page = usePage();

const props = defineProps({
    title: { type: String, default: '' },
    /** @type {{ label: string, href?: string }[]} */
    breadcrumbs: { type: Array, default: () => [] },
});

const shellNav = computed(() => page.props.shellNav ?? []);
const flowos = computed(() => page.props.flowos ?? {});
const user = computed(() => page.props.auth?.user);

const mobileOpen = ref(false);
const shortcutsOpen = ref(false);
const reduceGlass = ref(false);
const flashVisible = ref(true);

const flashSuccess = computed(() => page.props.flash?.success ?? '');
const flashError = computed(() => page.props.flash?.error ?? '');

watch(
    () => page.url,
    () => {
        flashVisible.value = true;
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
        if (data.sidebar_mode === 'rail') {
            document.body.setAttribute('data-sidebar', 'rail');
        }
    } catch {
        //
    }
}

onMounted(() => {
    initThemeFromLocalStorage();
    bindShortcutRoot();
    hydratePrefs();
    window.addEventListener('flowos:toggle-shortcuts-help', () => {
        shortcutsOpen.value = !shortcutsOpen.value;
    });
});
</script>

<template>
    <div class="relative min-h-dvh bg-[var(--bg)] text-[var(--text)]" :data-chrome="reduceGlass ? 'solid' : undefined">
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
            <aside class="inertia-app-sidebar admin-sidebar flex min-h-dvh min-w-0 flex-col border-r border-[var(--sidebar-border)]">
                <div
                    class="flowos-inertia-sidebar-surface glass-panel glass-edge flex min-h-0 flex-1 flex-col rounded-none border-0 shadow-none"
                >
                    <div class="border-b border-[var(--sidebar-border)] px-5 pb-4 pt-6">
                        <Link
                            :href="flowos.homeUrl || '/'"
                            class="text-sm font-bold tracking-tight text-[var(--sidebar-text)]"
                        >
                            {{ flowos.brandTitle || 'FlowOS' }}
                        </Link>
                        <p v-if="user" class="mt-1 text-[11px] text-[var(--sidebar-muted)]">{{ user.name }} · {{ user.role }}</p>
                    </div>
                    <div class="min-h-0 flex-1 overflow-y-auto">
                        <NavRail :items="shellNav" />
                    </div>
                    <form
                        v-if="flowos.logoutUrl"
                        :action="flowos.logoutUrl"
                        method="post"
                        class="border-t border-[var(--sidebar-border)] p-4"
                    >
                        <input type="hidden" name="_token" :value="page.props.csrf_token" />
                        <button
                            type="submit"
                            class="w-full rounded-[10px] border border-white/10 bg-white/[0.04] py-2.5 text-[12px] text-[var(--sidebar-text)] flowos-press"
                        >
                            Sign out
                        </button>
                    </form>
                </div>
            </aside>

            <div class="admin-main relative z-10 flex min-h-dvh min-w-0 flex-col">
                <header
                    class="admin-topbar glass-panel glass-edge sticky top-0 z-30 flex min-h-[52px] items-center gap-3 border-b border-[var(--border)] px-4 py-2.5"
                >
                <button
                    type="button"
                    class="rounded-lg border border-[var(--border)] p-2 min-[901px]:hidden"
                    aria-label="Open menu"
                    @click="mobileOpen = true"
                >
                    ☰
                </button>
                <h1 class="flex-1 truncate text-sm font-semibold text-[var(--text)]">{{ title }}</h1>
                <CommandPalette />
                <button
                    type="button"
                    class="rounded-lg border border-[var(--border)] px-2 py-1 text-[11px] text-[var(--muted)]"
                    title="Density"
                    @click="toggleDensity"
                >
                    ⇕
                </button>
                <button
                    type="button"
                    class="rounded-lg border border-[var(--border)] px-2 py-1 text-[11px] text-[var(--muted)]"
                    @click="toggleTheme"
                >
                    ◐
                </button>
                <label class="hidden items-center gap-1 text-[10px] text-[var(--muted)] sm:flex" title="Accent">
                    <input type="range" min="0" max="360" value="210" class="w-20" @input="setAccentHue($event.target.valueAsNumber)" />
                </label>
                </header>

                <main id="flowos-main-content" class="admin-page flowos-page min-h-0 flex-1" tabindex="-1">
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
