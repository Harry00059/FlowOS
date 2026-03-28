import { ref } from 'vue';
import { usePage } from '@inertiajs/vue3';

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
        sidebarIsRail.value = document.body.getAttribute('data-sidebar') === 'rail';
    }

    /** @param {'rail' | 'expanded'} mode */
    function applySidebarMode(mode) {
        document.body.setAttribute('data-sidebar', mode === 'rail' ? 'rail' : 'expanded');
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
        try {
            localStorage.setItem('ui.sidebar', mode);
        } catch {
            //
        }
    }

    return {
        sidebarIsRail,
        syncSidebarRefFromBody,
        applySidebarMode,
        applySidebarModeFromServer,
        initSidebarFromLocalStorage,
        persistSidebarMode,
        toggleSidebarMode,
    };
}
