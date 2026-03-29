/**
 * Admin dashboard — all presentation (copy, classes, date labels). Backend sends raw props only.
 */

/** Lowercase keys — matches SST order: Greenchip → Cards & Printers → Digital Copier → Automation. */
export const DIVISION_SECTION_ORDER = ['gc', 'cp', 'dc', 'au'];

const PANEL_ACCENTS = {
    gc: { border: 'var(--accent)', bg: 'rgba(99,173,242,.06)', head: 'var(--accent)' },
    cp: { border: '#A78BFA', bg: 'rgba(124,58,237,.06)', head: '#A78BFA' },
    dc: { border: '#34D399', bg: 'rgba(5,150,105,.06)', head: '#34D399' },
    au: { border: '#FBBF24', bg: 'rgba(217,119,6,.06)', head: '#FBBF24' },
};

export function panelAccentForDivisionCode(code) {
    const k = String(code || '').toLowerCase();

    return PANEL_ACCENTS[k] ?? PANEL_ACCENTS.gc;
}

/** Badge style key for division chip (matches prior PHP badge_class). */
export function divisionBadgeKey(codeKey) {
    const k = String(codeKey || '').toLowerCase();

    return ['gc', 'cp', 'dc', 'au'].includes(k) ? k : 'default';
}

export function formatJobDateShort(job) {
    const src = job?.start_time || job?.created_at;
    if (!src) {
        return '—';
    }
    try {
        const d = new Date(String(src).replace(' ', 'T'));

        return d.toLocaleDateString(undefined, { day: '2-digit', month: 'short' });
    } catch {
        return '—';
    }
}

/**
 * @param {string} tpl URL with literal "__ID__" placeholder
 * @param {string|number} id
 */
export function expandUrlTpl(tpl, id) {
    if (!tpl || id === undefined || id === null) {
        return '#';
    }

    return String(tpl).split('__ID__').join(String(id));
}
