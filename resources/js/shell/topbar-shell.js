/**
 * Shell topbar: read document layout state from <body> only. Do not set data-sidebar here.
 * Step 6 (⌘K palette): mount under the element returned by getShellCommandRoot().
 */

export function getShellSidebarMode() {
    if (typeof document === 'undefined') {
        return 'expanded';
    }
    const v = document.body?.getAttribute('data-sidebar');

    return v === 'rail' ? 'rail' : 'expanded';
}

export function getShellCommandRoot() {
    if (typeof document === 'undefined') {
        return null;
    }

    return document.querySelector('[data-shell-command-root]');
}

if (typeof window !== 'undefined') {
    window.__FLOWOS_SHELL__ = Object.assign(window.__FLOWOS_SHELL__ || {}, {
        getShellSidebarMode,
        getShellCommandRoot,
    });
}
