/**
 * Global keyboard shortcuts registry (Linear-style help surface).
 */
const handlers = new Map();

export function registerShortcut(keyCombo, fn, meta = {}) {
    handlers.set(keyCombo, { fn, ...meta });
    return () => handlers.delete(keyCombo);
}

export function shortcutHelpList() {
    return [
        { keys: '⌘/Ctrl + K', label: 'Command palette' },
        { keys: 'Shift + ?', label: 'Keyboard shortcuts' },
    ];
}

export function bindShortcutRoot() {
    document.addEventListener('keydown', (e) => {
        const mod = e.ctrlKey || e.metaKey;
        if (mod && (e.key === 'k' || e.key === 'K')) {
            return;
        }
        if (e.key === '?' && e.shiftKey) {
            e.preventDefault();
            window.dispatchEvent(new CustomEvent('flowos:toggle-shortcuts-help'));
        }
    });
}
