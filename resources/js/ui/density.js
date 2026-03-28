/**
 * Global UI density: body[data-density] only; persisted as ui.density (default | compact).
 * Scoped to body.app-shell so guest/public layouts are unchanged.
 */
const STORAGE_KEY = 'ui.density';
const valid = ['default', 'compact'];

function isAppShell() {
    return document.body?.classList.contains('app-shell');
}

function applyDensity(mode) {
    if (!valid.includes(mode) || !isAppShell()) {
        return;
    }
    document.body.setAttribute('data-density', mode);
    try {
        localStorage.setItem(STORAGE_KEY, mode);
    } catch (e) {
        /* ignore */
    }
}

function initDensity() {
    if (!isAppShell()) {
        return;
    }

    let mode = 'default';

    try {
        const saved = localStorage.getItem(STORAGE_KEY);
        if (valid.includes(saved)) {
            mode = saved;
        }
    } catch (e) {
        /* ignore */
    }

    document.body.setAttribute('data-density', mode);
}

function toggleDensity() {
    if (!isAppShell()) {
        return;
    }
    const cur = document.body.getAttribute('data-density') === 'compact' ? 'compact' : 'default';
    const next = cur === 'compact' ? 'default' : 'compact';
    applyDensity(next);
}

function setDensity(mode) {
    if (!valid.includes(mode) || !isAppShell()) {
        return;
    }
    applyDensity(mode);
}

if (typeof window !== 'undefined') {
    window.toggleDensity = toggleDensity;
    window.setDensity = setDensity;
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initDensity);
} else {
    initDensity();
}
