const SNOOZE_KEY = 'flowos.proactiveSnooze.v1';
const DEFAULT_SNOOZE_MS = 4 * 60 * 60 * 1000;

function readMap() {
    try {
        const raw = localStorage.getItem(SNOOZE_KEY);
        if (!raw) {
            return {};
        }
        const o = JSON.parse(raw);
        return o && typeof o === 'object' ? o : {};
    } catch {
        return {};
    }
}

function writeMap(map) {
    try {
        localStorage.setItem(SNOOZE_KEY, JSON.stringify(map));
    } catch {
        //
    }
}

/** @param {string} id */
export function isProactiveSnoozed(id, now = Date.now()) {
    const until = Number(readMap()[id] || 0);
    return until > now;
}

/** @param {string} id */
export function snoozeProactiveItem(id, ms = DEFAULT_SNOOZE_MS) {
    const map = readMap();
    map[id] = Date.now() + ms;
    writeMap(map);
}

/** @param {unknown} [_tick] bump when snooze map changes (reactive dependency) */
export function buildAdminProactiveItems(p, _tick = 0) {
    const now = Date.now();
    void _tick;
    /** @type {{ id: string, title: string, body: string, href?: string, variant: 'warn'|'accent'|'neutral' }[]} */
    const out = [];

    const unapproved = Number(p.unapprovedToday ?? 0);
    const resets = Number(p.pendingResetCount ?? 0);
    const followups = Array.isArray(p.upcomingFollowups) ? p.upcomingFollowups.length : 0;
    const alert = p.divisionAlert;

    if (unapproved > 0) {
        out.push({
            id: 'approve-today',
            title: 'Approvals',
            body: `${unapproved} job${unapproved === 1 ? '' : 's'} from today still need approval.`,
            href: '/admin/approve-day',
            variant: 'warn',
        });
    }

    if (resets > 0) {
        out.push({
            id: 'password-resets',
            title: 'Access',
            body: `${resets} password reset request${resets === 1 ? '' : 's'} pending.`,
            href: '/admin/password-reset-requests',
            variant: 'accent',
        });
    }

    if (followups > 0) {
        out.push({
            id: 'followups-week',
            title: 'Follow-ups',
            body: `${followups} follow-up${followups === 1 ? '' : 's'} due within seven days.`,
            href: '#flowos-dash-followups',
            variant: 'accent',
        });
    }

    if (alert && alert.short_code && Number(alert.pending_count ?? 0) > 0) {
        const code = String(alert.short_code);
        const n = Number(alert.pending_count);
        out.push({
            id: `division-${code}`,
            title: 'Division load',
            body: `${code} has the largest pending queue right now (${n} job${n === 1 ? '' : 's'}).`,
            variant: 'warn',
        });
    }

    if (out.length === 0) {
        out.push({
            id: 'all-clear',
            title: 'All clear',
            body: 'No approval, reset, or follow-up alerts matched your current thresholds.',
            variant: 'neutral',
        });
    }

    return out.filter((item) => !isProactiveSnoozed(item.id, now));
}

/** @param {unknown} [_tick] bump when snooze map changes */
export function buildEmployeeProactiveItems(p, _tick = 0) {
    const now = Date.now();
    const agg = p.agg || {};
    const pending = Number(agg.pending ?? 0);
    const inProg = Number(agg.in_progress ?? 0);
    const urgent = Number(agg.urgent_count ?? 0);
    const notes = Number(p.notesToResolve ?? 0);
    const created = Number(p.jobsCreatedToday ?? 0);

    /** @type {{ id: string, title: string, body: string, href?: string, variant: 'warn'|'accent'|'neutral' }[]} */
    const out = [];

    if (urgent > 0) {
        out.push({
            id: 'urgent-jobs',
            title: 'Urgent',
            body: `${urgent} job${urgent === 1 ? '' : 's'} marked urgent need attention first.`,
            href: '/employee/jobs',
            variant: 'warn',
        });
    }

    if (notes > 0) {
        out.push({
            id: 'smart-notes',
            title: 'Notes',
            body: `${notes} smart-note alert${notes === 1 ? '' : 's'} to resolve.`,
            href: '/employee/jobs',
            variant: 'accent',
        });
    }

    const active = pending + inProg;
    if (active > 0 && urgent === 0) {
        out.push({
            id: 'active-load',
            title: 'Workload',
            body: `${active} job${active === 1 ? '' : 's'} in pending or in progress; ${created} created today.`,
            href: '/employee/jobs',
            variant: 'accent',
        });
    }

    if (out.length === 0) {
        out.push({
            id: 'employee-clear',
            title: 'Steady',
            body: 'No urgent flags on your board. Good time to plan routes or follow up with customers.',
            variant: 'neutral',
        });
    }

    void _tick;
    return out.filter((item) => !isProactiveSnoozed(item.id, now));
}
