/** Admin dashboard — all user-visible English copy (single source; swap for i18n later). */

export function formatPulseMessage(attentionCount) {
    const n = Number(attentionCount ?? 0);
    if (n === 0) {
        return 'All clear';
    }

    return `${n} item${n !== 1 ? 's' : ''} need your attention`;
}

/**
 * @param {{ short_code: string, pending_count: number }|null|undefined} alert
 */
export function formatDivisionAlertMessage(alert) {
    if (!alert || !alert.short_code) {
        return null;
    }

    const n = Number(alert.pending_count ?? 0);
    if (n <= 0) {
        return null;
    }

    return `${alert.short_code} (${n} pending)`;
}

/** Widget chrome titles (admin dashboard grid). */
export const adminWidgetTitles = {
    revenue: 'Revenue pulse',
    pending: 'Pending work',
    orders: 'Throughput',
    invoices: 'Recent invoices',
    followups: 'Follow-ups (7 days)',
    briefing: 'Briefing KPIs',
    attention: 'Attention summary',
    'next-steps': 'Next steps',
    'divisions-spark': 'Divisions trend',
};

/** Employee dashboard widget titles (extended catalog). */
export const employeeWidgetTitles = {
    revenue: 'Revenue pulse',
    pending: 'Pending work',
    orders: 'Throughput',
    invoices: 'Recent invoices',
    attention: 'Workload & flags',
    'next-steps': 'Next steps',
};

export const adminDashboardCopy = {
    appShellTitle: 'Admin overview',
    introHeading: 'Operations pulse',
    widgetJobs: 'Jobs',
    widgetInvoices: 'Invoices',
    widgetUnapprovedLabel: 'Unapproved today',
    widgetPasswordResetsLabel: 'Password resets',
    widgetInvoicesLink: 'All invoices →',
    briefingJobsToday: 'Jobs today',
    briefingCompletedWeek: 'Completed this week',
    briefingCustomersWeek: 'Customers (week)',
    briefingActiveEmployees: 'Active employees today',
    sectionDivisionPulse: 'Division pulse (pending)',
    sectionFollowups: 'Upcoming follow-ups (7 days)',
    sectionDivisions: 'Divisions',
    sectionRecentByDivision: 'Recent jobs by division',
    tableJob: 'Job',
    tableCustomer: 'Customer',
    tableStatus: 'Status',
    tableDate: 'Date',
    divisionJobs: 'Jobs',
    divisionPending: 'Pending',
};
