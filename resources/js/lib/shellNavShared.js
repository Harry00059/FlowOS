/** Shared nav rail + mobile drawer — icons, sections, active matching (frontend-only). */

export const SHELL_NAV_ICON_MAP = {
    dashboard: 'pi pi-th-large',
    jobs: 'pi pi-briefcase',
    invoices: 'pi pi-receipt',
    expenses: 'pi pi-wallet',
    customers: 'pi pi-users',
    employees: 'pi pi-id-card',
    reports: 'pi pi-chart-bar',
    settings: 'pi pi-cog',
    approve: 'pi pi-check-circle',
    checklist: 'pi pi-list-check',
    key: 'pi pi-key',
    home: 'pi pi-home',
    grid: 'pi pi-th-large',
    bills: 'pi pi-file',
    spend: 'pi pi-credit-card',
    people: 'pi pi-users',
    team: 'pi pi-users',
    logout: 'pi pi-sign-out',
    password: 'pi pi-key',
    /** FlowOS Oracle / Flow crew observability UI */
    oracle: 'pi pi-bolt',
};

/** Section display order for grouped nav */
export const SHELL_NAV_SECTION_ORDER = [
    'Workspace',
    'Customers & revenue',
    'Team & HR',
    'System',
    'More',
];

const ICON_TO_SECTION = {
    dashboard: 'Workspace',
    jobs: 'Workspace',
    home: 'Workspace',
    grid: 'Workspace',
    approve: 'Workspace',
    customers: 'Customers & revenue',
    invoices: 'Customers & revenue',
    bills: 'Customers & revenue',
    expenses: 'Customers & revenue',
    spend: 'Customers & revenue',
    reports: 'Customers & revenue',
    employees: 'Team & HR',
    people: 'Team & HR',
    team: 'Team & HR',
    checklist: 'System',
    settings: 'System',
    key: 'System',
    password: 'System',
    oracle: 'Workspace',
};

export const PINS_STORAGE_KEY = 'flowos.nav.pins';
export const SECTIONS_OPEN_STORAGE_KEY = 'flowos.nav.sectionsOpen';
export const MAX_PINS = 3;

export function shellNavIconClass(key) {
    const k = typeof key === 'string' ? key : '';

    return SHELL_NAV_ICON_MAP[k] || 'pi pi-circle';
}

export function sectionForNavItem(item) {
    const icon = typeof item?.icon === 'string' ? item.icon : '';

    return ICON_TO_SECTION[icon] || 'More';
}

export function pathnameForHref(href) {
    try {
        return new URL(href, window.location.origin).pathname;
    } catch {
        return '';
    }
}

/**
 * Longest nav path matching current location (prefix match), so nested routes highlight parent item.
 * @param {Array<{ href?: string }>} items
 * @param {string} currentPath
 */
export function longestActiveNavPath(items, currentPath) {
    let best = '';
    let bestLen = -1;

    for (const item of items) {
        if (!item?.href) {
            continue;
        }
        const p = pathnameForHref(item.href);
        if (!p || p === '/') {
            continue;
        }
        if (currentPath === p || currentPath.startsWith(`${p}/`)) {
            if (p.length > bestLen) {
                best = p;
                bestLen = p.length;
            }
        }
    }

    return best;
}

export function isNavLinkActive(item, longestPath) {
    if (item?.active) {
        return true;
    }
    if (!item?.href || !longestPath) {
        return false;
    }

    return pathnameForHref(item.href) === longestPath;
}

export function normalizeHrefKey(href) {
    try {
        const u = new URL(href, window.location.origin);

        return `${u.pathname}${u.search}`;
    } catch {
        return String(href || '');
    }
}
