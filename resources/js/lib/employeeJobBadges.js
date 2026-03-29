/** Mirrors App\Support\EmployeeDashboard::statusBadgeClasses / divisionBadgeClasses for Vue pages. */
export function statusBadgeClasses(status) {
    const s = String(status ?? '');
    const map = {
        Pending: 'bg-amber-500/15 text-amber-400 ring-amber-500/25',
        Diagnosing: 'bg-sky-500/15 text-sky-300 ring-sky-500/25',
        'In Progress': 'bg-[var(--accent)]/15 text-[var(--accent)] ring-[var(--accent-border)]/40',
        Ready: 'bg-cyan-500/15 text-cyan-300 ring-cyan-500/25',
        'On Hold': 'bg-red-500/15 text-red-400 ring-red-500/25',
        Completed: 'bg-emerald-500/15 text-emerald-400 ring-emerald-500/25',
        Delivered: 'bg-emerald-500/15 text-emerald-400 ring-emerald-500/25',
        Cancelled: 'bg-slate-600/20 text-slate-400 ring-slate-500/25',
    };
    return map[s] || 'bg-slate-500/15 text-[var(--muted)] ring-[var(--border)]';
}

/** Subtle left edge for job list rows by priority */
export function priorityRowEdgeClass(priority) {
    const p = String(priority ?? 'normal').toLowerCase();
    if (p === 'urgent') {
        return 'border-l-[3px] border-l-amber-400/75';
    }
    if (p === 'high') {
        return 'border-l-[3px] border-l-red-400/65';
    }

    return 'border-l-[3px] border-l-transparent';
}

export function divisionBadgeClasses(code) {
    const c = String(code ?? '')
        .trim()
        .toUpperCase();
    const map = {
        GC: 'bg-[var(--accent)]/15 text-[var(--accent)] ring-[var(--accent-border)]/35',
        CP: 'bg-violet-500/15 text-violet-300 ring-violet-500/25',
        DC: 'bg-emerald-500/15 text-emerald-300 ring-emerald-500/25',
        AU: 'bg-amber-500/15 text-amber-300 ring-amber-500/25',
    };
    return map[c] || 'bg-slate-500/15 text-[var(--muted)] ring-[var(--border)]';
}
