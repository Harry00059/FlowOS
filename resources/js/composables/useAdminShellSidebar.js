import { ref } from 'vue';
import { usePage } from '@inertiajs/vue3';

/** @type {import('vue').Ref<'rail' | 'expanded'>} */
export const shellSidebarMode = ref('expanded');

const SIDEBAR_WIDTH_STORAGE_KEY = 'flowos.sidebar.widthPx';
const SIDEBAR_WIDTH_MIN = 220;
const SIDEBAR_WIDTH_MAX = 320;

/**
 * Admin Inertia shell — sidebar rail/expanded state, localStorage, and backend sync.
 * Backend: UserUiPreference `sidebar_mode` via `flowos.uiPreferencesUrl` (PUT JSON).
 * Local: `localStorage['ui.sidebar']` = `rail` | `expanded`.
 */
export function useAdminShellSidebar() {
    const page = usePage();

    /** Mirrors `body[data-sidebar]` for the top-bar toggle (rail vs expanded). */
    const sidebarIsRail = ref(false);

    function syncSidebarRefFromBody() {
        const rail = document.body.getAttribute('data-sidebar') === 'rail';
        sidebarIsRail.value = rail;
        shellSidebarMode.value = rail ? 'rail' : 'expanded';
    }

    function clearUserSidebarWidth() {
        document.body.style.removeProperty('--shell-sidebar-user-w');
        document.body.removeAttribute('data-sidebar-user-w');
    }

    /** @param {'rail' | 'expanded'} mode */
    function applySidebarMode(mode) {
        document.body.setAttribute('data-sidebar', mode === 'rail' ? 'rail' : 'expanded');
        if (mode === 'rail') {
            clearUserSidebarWidth();
        }
        syncSidebarRefFromBody();
    }

    function initSidebarFromLocalStorage() {
        try {
            const v = localStorage.getItem('ui.sidebar');
            if (v === 'rail' || v === 'expanded') {
                applySidebarMode(v);
            }
        } catch {
            //
        }
        initSidebarWidthFromStorage();
    }

    function initSidebarWidthFromStorage() {
        if (document.body.getAttribute('data-sidebar') === 'rail') {
            return;
        }
        try {
            const n = parseInt(localStorage.getItem(SIDEBAR_WIDTH_STORAGE_KEY) || '', 10);
            if (!Number.isFinite(n) || n < SIDEBAR_WIDTH_MIN || n > SIDEBAR_WIDTH_MAX) {
                return;
            }
            document.body.style.setProperty('--shell-sidebar-user-w', `${n}px`);
            document.body.setAttribute('data-sidebar-user-w', '1');
        } catch {
            //
        }
    }

    /**
     * Persist custom expanded width (desktop). Ignored in rail mode.
     * @param {number} px
     */
    function persistSidebarWidth(px) {
        const clamped = Math.min(SIDEBAR_WIDTH_MAX, Math.max(SIDEBAR_WIDTH_MIN, Math.round(px)));
        if (document.body.getAttribute('data-sidebar') === 'rail') {
            return;
        }
        document.body.style.setProperty('--shell-sidebar-user-w', `${clamped}px`);
        document.body.setAttribute('data-sidebar-user-w', '1');
        try {
            localStorage.setItem(SIDEBAR_WIDTH_STORAGE_KEY, String(clamped));
        } catch {
            //
        }
    }

    function sidebarWidthBounds() {
        return { min: SIDEBAR_WIDTH_MIN, max: SIDEBAR_WIDTH_MAX };
    }

    function persistSidebarMode(mode) {
        try {
            localStorage.setItem('ui.sidebar', mode);
        } catch {
            //
        }
        const url = page.props.flowos?.uiPreferencesUrl;
        if (!url) {
            return;
        }
        const token = page.props.csrf_token || '';
        fetch(url, {
            method: 'PUT',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-CSRF-TOKEN': token,
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: JSON.stringify({ sidebar_mode: mode }),
        }).catch(() => {});
    }

    function toggleSidebarMode() {
        const next = document.body.getAttribute('data-sidebar') === 'rail' ? 'expanded' : 'rail';
        applySidebarMode(next);
        if (next === 'expanded') {
            initSidebarWidthFromStorage();
        }
        persistSidebarMode(next);
    }

    /**
     * Apply server preference after load (call from hydratePrefs).
     * @param {'rail' | 'expanded'} mode
     */
    function applySidebarModeFromServer(mode) {
        if (mode !== 'rail' && mode !== 'expanded') {
            return;
        }
        applySidebarMode(mode);
        if (mode === 'expanded') {
            initSidebarWidthFromStorage();
        }
        try {
            localStorage.setItem('ui.sidebar', mode);
        } catch {
            //
        }
    }

    return {
        sidebarIsRail,
        shellSidebarMode,
        syncSidebarRefFromBody,
        applySidebarMode,
        applySidebarModeFromServer,
        initSidebarFromLocalStorage,
        persistSidebarMode,
        toggleSidebarMode,
        persistSidebarWidth,
        sidebarWidthBounds,
        initSidebarWidthFromStorage,
    };
}
