/**
 * Map domain status strings to DataTable / badge variants.
 */
export function statusVariant(status) {
    const s = String(status || '')
        .trim()
        .toLowerCase()
        .replace(/\s+/g, '_');

    if (s.includes('overdue') || s.includes('late')) {
        return 'danger';
    }
    if (s.includes('complet') || s.includes('deliver')) {
        return 'success';
    }
    if (s.includes('progress') || s.includes('process') || s === 'in_progress') {
        return 'info';
    }
    if (s.includes('pending') || s.includes('hold') || s.includes('wait')) {
        return 'muted';
    }

    return 'default';
}

export const statusToneClass = {
    muted: 'bg-slate-500/15 text-slate-300 ring-1 ring-slate-500/25',
    info: 'bg-sky-500/15 text-sky-200 ring-1 ring-sky-500/30',
    success: 'bg-emerald-500/15 text-emerald-200 ring-1 ring-emerald-500/30',
    danger: 'bg-red-500/15 text-red-200 ring-1 ring-red-500/30',
    default: 'bg-white/5 text-[var(--muted)] ring-1 ring-[var(--border)]',
};
