<script setup>
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed, onMounted, onUnmounted, ref } from 'vue';

const props = defineProps({
    /** Mobile-only: opens full nav drawer (replaces left hamburger). */
    showMobileNavButton: { type: Boolean, default: false },
    mobileNavOpen: { type: Boolean, default: false },
    toggleDensity: { type: Function, required: true },
    toggleTheme: { type: Function, required: true },
    setAccentHue: { type: Function, required: true },
});

const emit = defineEmits(['open-shortcuts', 'open-mobile-nav']);

const page = usePage();
const flowos = computed(() => page.props.flowos ?? {});

const todayUrl = computed(() => flowos.value.topBarTodayUrl || '');

const copyFeedback = ref(false);
let copyTimer = null;

const notificationsOpen = ref(false);
const appearanceRef = ref(null);
const notificationsRef = ref(null);

function copyPageLink() {
    const url = window.location.href;
    if (navigator.clipboard?.writeText) {
        navigator.clipboard.writeText(url).then(showCopyDone).catch(fallbackCopy);
    } else {
        fallbackCopy();
    }
}

function fallbackCopy() {
    try {
        const ta = document.createElement('textarea');
        ta.value = window.location.href;
        ta.setAttribute('readonly', '');
        ta.style.position = 'fixed';
        ta.style.left = '-9999px';
        document.body.appendChild(ta);
        ta.select();
        document.execCommand('copy');
        document.body.removeChild(ta);
        showCopyDone();
    } catch {
        //
    }
}

function showCopyDone() {
    copyFeedback.value = true;
    clearTimeout(copyTimer);
    copyTimer = setTimeout(() => {
        copyFeedback.value = false;
    }, 2000);
}

function refreshPage() {
    router.reload({ preserveScroll: true });
}

function onDocClick(e) {
    const t = e.target;
    if (notificationsRef.value && !notificationsRef.value.contains(t)) {
        notificationsOpen.value = false;
    }
    if (appearanceRef.value && !appearanceRef.value.contains(t)) {
        const details = appearanceRef.value.querySelector('details');
        if (details) {
            details.open = false;
        }
    }
}

onMounted(() => {
    document.addEventListener('click', onDocClick, true);
});

onUnmounted(() => {
    document.removeEventListener('click', onDocClick, true);
    clearTimeout(copyTimer);
});
</script>

<template>
    <div
        class="admin-topbar__actions flex min-w-0 shrink-0 flex-wrap items-center justify-end"
        role="toolbar"
        aria-label="Page tools"
    >
        <!-- Mobile: menu (sidebar hidden); desktop rail toggle removed from top bar -->
        <button
            v-if="showMobileNavButton"
            type="button"
            class="admin-topbar-btn admin-topbar-btn--icon min-[901px]:hidden"
            aria-label="Open menu"
            aria-controls="app-shell-mobile-menu"
            :aria-expanded="mobileNavOpen"
            @click="emit('open-mobile-nav')"
        >
            <i class="pi pi-bars" aria-hidden="true" />
        </button>

        <!-- 1) Jump to Today / hub — calendar, distinct from sidebar Chat -->
        <Link
            v-if="todayUrl"
            :href="todayUrl"
            class="admin-topbar-btn admin-topbar-btn--icon"
            title="Today & approvals"
            aria-label="Open today and approvals"
        >
            <i class="pi pi-calendar" aria-hidden="true" />
        </Link>

        <!-- 2) Keyboard shortcuts -->
        <button
            type="button"
            class="admin-topbar-btn admin-topbar-btn--icon"
            title="Keyboard shortcuts"
            aria-label="Show keyboard shortcuts"
            @click="emit('open-shortcuts')"
        >
            <i class="pi pi-bolt" aria-hidden="true" />
        </button>

        <!-- 3) Notifications (placeholder — wire API later) -->
        <div ref="notificationsRef" class="admin-topbar-popover-wrap relative">
            <button
                type="button"
                class="admin-topbar-btn admin-topbar-btn--icon"
                title="Notifications"
                aria-label="Notifications"
                aria-expanded="notificationsOpen"
                @click.stop="notificationsOpen = !notificationsOpen"
            >
                <i class="pi pi-bell" aria-hidden="true" />
            </button>
            <div
                v-show="notificationsOpen"
                class="admin-topbar-popover admin-topbar-popover--sm"
                role="dialog"
                aria-label="Notifications"
                @click.stop
            >
                <p class="text-xs font-semibold text-[var(--text)]">Notifications</p>
                <p class="mt-2 text-[11px] leading-relaxed text-[var(--muted)]">
                    Activity feed will appear here. Connect alerts in a future update.
                </p>
            </div>
        </div>

        <!-- 4) Copy page link -->
        <div class="relative">
            <button
                type="button"
                class="admin-topbar-btn admin-topbar-btn--icon"
                title="Copy page link"
                aria-label="Copy page link to clipboard"
                @click="copyPageLink"
            >
                <i class="pi pi-link" aria-hidden="true" />
            </button>
            <span
                v-show="copyFeedback"
                class="pointer-events-none absolute -bottom-7 left-1/2 z-10 -translate-x-1/2 whitespace-nowrap rounded-md border border-[var(--border)] bg-[var(--surface)] px-2 py-0.5 text-[10px] font-medium text-[var(--accent)] shadow-sm"
                role="status"
            >
                Copied
            </span>
        </div>

        <!-- 5) Refresh page data -->
        <button
            type="button"
            class="admin-topbar-btn admin-topbar-btn--icon"
            title="Reload page"
            aria-label="Reload current page"
            @click="refreshPage"
        >
            <i class="pi pi-refresh" aria-hidden="true" />
        </button>

        <!-- Appearance: density, theme, accent — one control (not in sidebar) -->
        <div ref="appearanceRef" class="admin-topbar-popover-wrap relative">
            <details class="admin-topbar-appearance">
                <summary
                    class="admin-topbar-btn admin-topbar-btn--icon list-none [&::-webkit-details-marker]:hidden"
                    title="Appearance"
                    aria-label="Appearance and density"
                >
                    <i class="pi pi-sliders-h" aria-hidden="true" />
                </summary>
                <div class="admin-topbar-popover admin-topbar-popover--wide" @click.stop>
                    <p class="mb-3 text-[10px] font-bold uppercase tracking-wider text-[var(--muted)]">Appearance</p>
                    <div class="flex flex-wrap items-center gap-2">
                        <button
                            type="button"
                            class="admin-topbar-btn admin-topbar-btn--ghost min-h-[32px] px-2 text-[10px]"
                            @click="toggleDensity"
                        >
                            <i class="pi pi-arrows-v mr-1" aria-hidden="true" />
                            Density
                        </button>
                        <button
                            type="button"
                            class="admin-topbar-btn admin-topbar-btn--ghost min-h-[32px] px-2 text-[10px]"
                            @click="toggleTheme"
                        >
                            <i class="pi pi-palette mr-1" aria-hidden="true" />
                            Theme
                        </button>
                    </div>
                    <label class="mt-3 flex items-center gap-2 text-[10px] text-[var(--muted)]">
                        <span class="sr-only">Accent hue</span>
                        <span class="shrink-0">Hue</span>
                        <input
                            type="range"
                            min="0"
                            max="360"
                            value="210"
                            class="h-1.5 min-w-0 flex-1 accent-[var(--accent)]"
                            @input="setAccentHue($event.target.valueAsNumber)"
                        />
                    </label>
                </div>
            </details>
        </div>
    </div>
</template>
