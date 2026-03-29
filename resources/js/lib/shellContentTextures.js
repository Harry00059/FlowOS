/** Matches `resources/css/flowos-shell-content-textures.css` — main column backdrop options. */
export const SHELL_CONTENT_TEXTURE_OPTIONS = [
    { id: 'none', label: 'Default (no texture)' },
    { id: 'glass', label: 'Glass veil' },
    { id: 'linen', label: 'Linen weave' },
    { id: 'dot-grid', label: 'Dot grid' },
    { id: 'paper', label: 'Paper grain' },
    { id: 'mesh', label: 'Accent mesh' },
    { id: 'hex', label: 'Honeycomb' },
    { id: 'scanlines', label: 'Scanlines' },
    { id: 'diagonal', label: 'Diagonal hatch' },
    { id: 'stardust', label: 'Stardust' },
];

export const SHELL_TEXTURE_IDS = new Set(SHELL_CONTENT_TEXTURE_OPTIONS.map((o) => o.id));

/** @returns {string} */
export function readStoredShellContentTexture() {
    try {
        const raw = localStorage.getItem('flowos.shellContentTexture');
        if (raw === 'none') {
            return 'none';
        }
        if (raw && SHELL_TEXTURE_IDS.has(raw)) {
            return raw;
        }
    } catch {
        //
    }

    /* First visit (no key): premium glass so the column visibly reads as designed */
    return 'glass';
}

/**
 * @param {string} id
 */
export function persistShellContentTexture(id) {
    const normalized = SHELL_TEXTURE_IDS.has(id) ? id : 'none';
    try {
        localStorage.setItem('flowos.shellContentTexture', normalized);
    } catch {
        //
    }
}
