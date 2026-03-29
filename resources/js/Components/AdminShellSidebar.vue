<script setup>
import { Link, usePage } from '@inertiajs/vue3';
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';
import { useAdminShellSidebar } from '../composables/useAdminShellSidebar';
import NavRail from './NavRail.vue';

const { persistSidebarWidth, sidebarWidthBounds, syncSidebarRefFromBody } = useAdminShellSidebar();

let bodySidebarObserver = null;

const page = usePage();

const sidebarAsideRef = ref(null);
const scrollInnerEl = ref(null);
const scrollHasOverflow = ref(false);

let resizeStartX = 0;
let resizeStartW = 0;
let offMove = () => {};
let offUp = () => {};
let ro = null;

function measureScrollOverflow() {
    const el = scrollInnerEl.value;
    if (!el) {
        return;
    }
    scrollHasOverflow.value = el.scrollHeight > el.clientHeight + 6;
}

function onResizePointerDown(e) {
    if (e.button !== 0 || document.body.getAttribute('data-sidebar') === 'rail') {
        return;
    }
    if (window.matchMedia('(max-width: 900px)').matches) {
        return;
    }
    const aside = sidebarAsideRef.value;
    if (!aside) {
        return;
    }
    e.preventDefault();
    resizeStartX = e.clientX;
    resizeStartW = aside.getBoundingClientRect().width;
    document.body.classList.add('flowos-sidebar-resizing');

    offMove = (ev) => {
        const dx = ev.clientX - resizeStartX;
        const { min, max } = sidebarWidthBounds();
        const next = Math.min(max, Math.max(min, resizeStartW + dx));
        persistSidebarWidth(next);
        measureScrollOverflow();
    };
    offUp = () => {
        document.body.classList.remove('flowos-sidebar-resizing');
        window.removeEventListener('pointermove', offMove);
        window.removeEventListener('pointerup', offUp);
        window.removeEventListener('pointercancel', offUp);
        offMove = () => {};
        offUp = () => {};
    };
    window.addEventListener('pointermove', offMove);
    window.addEventListener('pointerup', offUp);
    window.addEventListener('pointercancel', offUp);
}

onMounted(() => {
    syncSidebarRefFromBody();
    measureScrollOverflow();
    const el = scrollInnerEl.value;
    el?.addEventListener('scroll', measureScrollOverflow, { passive: true });
    ro = typeof ResizeObserver !== 'undefined' ? new ResizeObserver(() => measureScrollOverflow()) : null;
    if (el && ro) {
        ro.observe(el);
    }
    bodySidebarObserver = new MutationObserver(() => syncSidebarRefFromBody());
    bodySidebarObserver.observe(document.body, { attributes: true, attributeFilter: ['data-sidebar'] });
});

onUnmounted(() => {
    scrollInnerEl.value?.removeEventListener('scroll', measureScrollOverflow);
    ro?.disconnect();
    bodySidebarObserver?.disconnect();
    bodySidebarObserver = null;
    offUp();
});

/**
 * Primary Inertia sidebar (admin, employee, accountant, HR) — same shell + FlowOS AI block.
 */
const shellNav = computed(() => page.props.shellNav ?? []);
const shellNavAi = computed(() => page.props.shellNavAi ?? []);
const flowos = computed(() => page.props.flowos ?? {});
const user = computed(() => page.props.auth?.user);

watch(
    shellNav,
    () => {
        nextTick(() => measureScrollOverflow());
    },
    { deep: true },
);

const brandInitial = computed(() => {
    const t = String(flowos.value.brandTitle || 'FlowOS').trim();

    return t ? t.charAt(0).toUpperCase() : 'F';
});

const userInitials = computed(() => {
    const name = user.value?.name;
    if (!name || typeof name !== 'string') {
        return '?';
    }
    const parts = name.trim().split(/\s+/);
    if (parts.length >= 2) {
        return (parts[0].charAt(0) + parts[1].charAt(0)).toUpperCase();
    }

    return name.slice(0, 2).toUpperCase();
});

const isElevatedAdminRole = computed(() => {
    const r = String(user.value?.role ?? '').toLowerCase();

    return r.includes('admin') || r.includes('super') || r === 'owner';
});

const accountUrl = computed(() => flowos.value.accountUrl || '');
const jobsIndexUrl = computed(() => flowos.value.jobsIndexUrl || '');

const chatDockTitle = computed(() => {
    const r = String(flowos.value.role ?? '');
    if (r === 'admin' || r === 'employee') {
        return 'Jobs & FlowChat';
    }

    return 'Workspace';
});

function openCommandPalette() {
    window.dispatchEvent(new CustomEvent('flowos:open-command-palette'));
}
</script>

<template>
    <aside
        id="app-shell-sidebar"
        ref="sidebarAsideRef"
        class="layout-sidebar flowos-admin-sidebar inertia-app-sidebar admin-sidebar shell-sidebar relative flex h-full min-h-0 min-w-0 shrink-0 flex-col"
        aria-label="Primary navigation"
    >
        <div
            class="flowos-inertia-sidebar-surface flowos-admin-sidebar-surface glass-panel glass-edge relative flex min-h-0 flex-1 flex-col overflow-hidden rounded-none border-0 shadow-none"
        >
            <div class="admin-sidebar-top-rule pointer-events-none" aria-hidden="true" />

            <!-- Premium header: product only (profile lives in dock) -->
            <div class="admin-sidebar-header relative z-[1] border-b border-[var(--sidebar-border)]">
                <Link
                    :href="flowos.homeUrl || '/'"
                    class="admin-sidebar-brand-card group flex items-center gap-2.5 rounded-xl p-2.5 font-bold leading-tight transition-colors duration-[var(--motion-fast)] ease-out focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[color-mix(in_srgb,var(--accent)_50%,transparent)]"
                >
                    <span
                        class="admin-sidebar-brand-mark flex h-9 w-9 shrink-0 items-center justify-center text-xs font-bold tabular-nums text-[var(--sidebar-text)]"
                        aria-hidden="true"
                    >
                        {{ brandInitial }}
                    </span>
                    <span class="shell-sidebar-label shell-sidebar-label--brand admin-sidebar-brand-title min-w-0 truncate">{{
                        flowos.brandTitle || 'FlowOS'
                    }}</span>
                </Link>
            </div>

            <div
                class="admin-sidebar-scroll layout-sidebar-scroll relative z-[1] min-h-0 flex-1 overflow-x-hidden overflow-y-hidden overscroll-contain"
                :class="{ 'admin-sidebar-scroll--overflow': scrollHasOverflow }"
            >
                <div
                    ref="scrollInnerEl"
                    class="admin-sidebar-scroll-inner flowos-sidebar-scroll-area min-h-0 flex-1 overflow-x-hidden overflow-y-auto overscroll-contain"
                >
                    <NavRail :items="shellNav" :ai-items="shellNavAi" />
                </div>
            </div>

            <!-- Bottom dock: quick actions + profile + sign out (PrimeVue / Apollo-style) -->
            <div class="admin-sidebar-dock relative z-[2] shrink-0">
                <div class="admin-sidebar-quick" role="toolbar" aria-label="Quick actions">
                    <button
                        type="button"
                        class="admin-sidebar-quick-btn"
                        title="Search (Ctrl+K or Cmd+K)"
                        aria-label="Open search"
                        aria-keyshortcuts="Control+K Meta+K"
                        @click="openCommandPalette"
                    >
                        <i class="pi pi-search" aria-hidden="true" />
                        <span class="admin-sidebar-quick-label shell-sidebar-label">Search</span>
                    </button>
                    <Link
                        v-if="jobsIndexUrl"
                        :href="jobsIndexUrl"
                        class="admin-sidebar-quick-btn"
                        :title="chatDockTitle"
                    >
                        <i class="pi pi-comments" aria-hidden="true" />
                        <span class="admin-sidebar-quick-label shell-sidebar-label">Chat</span>
                    </Link>
                    <Link v-if="accountUrl" :href="accountUrl" class="admin-sidebar-quick-btn" title="Account">
                        <i class="pi pi-user" aria-hidden="true" />
                        <span class="admin-sidebar-quick-label shell-sidebar-label">Account</span>
                    </Link>
                </div>

                <Link
                    v-if="user && accountUrl"
                    :href="accountUrl"
                    class="admin-sidebar-profile-card shell-sidebar-profile-card"
                >
                    <span class="admin-sidebar-profile-avatar" aria-hidden="true">{{ userInitials }}</span>
                    <div class="admin-sidebar-profile-text shell-sidebar-label shell-sidebar-label--user min-w-0 flex-1">
                        <span class="admin-sidebar-profile-name block truncate">{{ user.name }}</span>
                        <span
                            class="admin-sidebar-role-badge mt-0.5 inline-flex max-w-full items-center rounded px-1.5 py-px text-[9px] font-bold uppercase tracking-[0.08em]"
                            :class="isElevatedAdminRole ? 'admin-sidebar-role-badge--admin' : ''"
                        >
                            {{ user.role }}
                        </span>
                    </div>
                    <i class="pi pi-angle-right admin-sidebar-profile-chevron shell-sidebar-label" aria-hidden="true" />
                </Link>

                <div v-else-if="user" class="admin-sidebar-profile-card admin-sidebar-profile-card--static">
                    <span class="admin-sidebar-profile-avatar" aria-hidden="true">{{ userInitials }}</span>
                    <div class="admin-sidebar-profile-text shell-sidebar-label shell-sidebar-label--user min-w-0 flex-1">
                        <span class="admin-sidebar-profile-name block truncate">{{ user.name }}</span>
                        <span
                            class="admin-sidebar-role-badge mt-0.5 inline-flex max-w-full items-center rounded px-1.5 py-px text-[9px] font-bold uppercase tracking-[0.08em]"
                            :class="isElevatedAdminRole ? 'admin-sidebar-role-badge--admin' : ''"
                        >
                            {{ user.role }}
                        </span>
                    </div>
                </div>

                <div class="admin-sidebar-footer">
                    <form v-if="flowos.logoutUrl" :action="flowos.logoutUrl" method="post" class="relative">
                        <input type="hidden" name="_token" :value="page.props.csrf_token" />
                        <button
                            type="submit"
                            class="nav-rail-signout admin-sidebar-signout flex w-full min-h-[36px] items-center justify-center gap-2 rounded-md border px-2.5 py-2 text-xs font-semibold tracking-wide transition-[background-color,border-color,color] duration-[var(--motion-fast)] ease-out flowos-press"
                            aria-label="Sign out of SST Ventures OS"
                            title="Sign out"
                        >
                            <i class="pi pi-sign-out admin-sidebar-signout-icon text-[0.85rem] leading-none" aria-hidden="true" />
                            <span class="admin-sidebar-signout-text">Sign out</span>
                        </button>
                    </form>
                </div>
            </div>

            <button
                type="button"
                class="admin-sidebar-resize-handle"
                aria-label="Resize sidebar"
                title="Drag to resize"
                tabindex="-1"
                @pointerdown="onResizePointerDown"
            />
        </div>
    </aside>
</template>
