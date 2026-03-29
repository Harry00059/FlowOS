<script setup>
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed, onMounted, onUnmounted, ref } from 'vue';
import {
    isNavLinkActive,
    longestActiveNavPath,
    shellNavIconClass,
} from '../lib/shellNavShared';

const props = defineProps({
    open: { type: Boolean, default: false },
    items: { type: Array, default: () => [] },
    logoutUrl: { type: String, default: '' },
});

const emit = defineEmits(['close']);

const page = usePage();
const csrfToken = ref('');
const pendingPath = ref('');

let offStart = () => {};
let offFinish = () => {};

const rows = computed(() => (props.items || []).filter((i) => i.href));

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

onMounted(() => {
    csrfToken.value = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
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
    offStart();
    offFinish();
});
</script>

<template>
    <teleport to="body">
        <Transition name="flowos-drawer-fade">
            <div
                v-show="open"
                id="app-shell-mobile-menu"
                class="fixed inset-0 z-[150] md:hidden"
                role="dialog"
                aria-modal="true"
                aria-label="Navigation menu"
                :aria-hidden="!open"
            >
                <div
                    class="absolute inset-0 bg-black/50 backdrop-blur-sm supports-[backdrop-filter]:bg-black/40"
                    @click="emit('close')"
                />
                <div
                    class="flowos-mobile-drawer-sheet glass-panel glass-edge absolute bottom-0 left-0 right-0 max-h-[70vh] overflow-auto rounded-t-2xl border border-[var(--border)] p-4 pb-[max(1rem,env(safe-area-inset-bottom))] shadow-[0_-12px_40px_rgba(0,0,0,0.2)] ring-1 ring-[var(--border)]"
                >
                    <div class="mb-3 text-center text-[11px] font-bold uppercase tracking-wider text-[var(--muted)]">
                        Menu
                    </div>
                    <div class="flowos-mobile-nav-list flex flex-col gap-1">
                        <Link
                            v-for="(item, idx) in rows"
                            :key="idx"
                            :href="item.href"
                            class="flowos-mobile-nav-link flex items-center gap-3 rounded-xl px-3 py-3 text-[var(--text)] transition-colors hover:bg-white/[0.06]"
                            :class="{
                                'flowos-mobile-nav-link--active': linkActive(item) || item.active,
                                'flowos-mobile-nav-link--pending': linkPending(item.href),
                            }"
                            @click="emit('close')"
                        >
                            <span
                                class="flowos-mobile-nav-icon inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-[var(--border)] bg-[color-mix(in_srgb,var(--surface)_50%,transparent)] text-[var(--text)]"
                                aria-hidden="true"
                            >
                                <i :class="shellNavIconClass(item.icon)" class="text-base" />
                            </span>
                            <span class="min-w-0 flex-1 font-medium leading-snug">{{ item.label }}</span>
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
        </Transition>
    </teleport>
</template>
