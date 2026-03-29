<script setup>
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import AdminDashboardPanels from '../../Components/AdminDashboardPanels.vue';
import DashboardAiDigestPanel from '../../Components/DashboardAiDigestPanel.vue';
import DashboardWidgetDivisionSparklines from '../../Components/DashboardWidgetDivisionSparklines.vue';
import DashboardWidgetGrid from '../../Components/DashboardWidgetGrid.vue';
import DashboardWidgetNextSteps from '../../Components/DashboardWidgetNextSteps.vue';
import AppShell from '../../Layouts/AppShell.vue';
import { adminDashboardCopy as C, formatDivisionAlertMessage, formatPulseMessage } from '../../lib/adminDashboardCopy';

const page = usePage();
const p = computed(() => page.props);
const prefsUrl = computed(() => page.props.flowos?.uiPreferencesUrl || '');

const aiContextAdmin = computed(() => ({
    role: 'admin',
    unapproved_today: p.value.unapprovedToday ?? 0,
    pending_reset_count: p.value.pendingResetCount ?? 0,
    attention_count: p.value.attentionCount ?? 0,
    followup_count: (p.value.upcomingFollowups || []).length,
    jobs_today: p.value.jobsToday ?? 0,
    jobs_completed_week: p.value.jobsCompletedWeek ?? 0,
    customers_week: p.value.customersWeek ?? 0,
    active_employees_today: p.value.activeEmployeesToday ?? 0,
    division_alert: p.value.divisionAlert ?? null,
}));

/** UI copy + formatting live in Vue; backend sends `attentionCount` only. */
const greetingPeriod = computed(() => {
    const h = new Date().getHours();
    if (h < 12) {
        return 'morning';
    }
    if (h < 17) {
        return 'afternoon';
    }

    return 'evening';
});

const pulseMessage = computed(() => formatPulseMessage(p.value.attentionCount));
const showPulseSubline = computed(() => Number(p.value.attentionCount ?? 0) > 0);
</script>

<template>
    <AppShell :title="C.appShellTitle">
        <div class="mb-8 max-w-4xl">
            <p class="text-[11px] font-bold uppercase tracking-wider text-[var(--muted)]">{{ greetingPeriod }}</p>
            <h2 class="mt-1 text-2xl font-bold tracking-tight text-[var(--text)]">{{ C.introHeading }}</h2>
            <p v-if="showPulseSubline" class="mt-2 text-[12px] leading-relaxed text-[var(--muted)]">{{ pulseMessage }}</p>
        </div>

        <DashboardAiDigestPanel :context="aiContextAdmin" />

        <DashboardWidgetGrid role="admin" :initial-layout="p.dashboardLayout || []" :prefs-url="prefsUrl">
            <template #widget-revenue>
                <div class="grid grid-cols-2 gap-2">
                    <div class="rounded-lg bg-black/15 p-2">
                        <p class="text-[9px] font-semibold uppercase tracking-wide text-[var(--muted)]">{{ C.widgetJobs }}</p>
                        <p class="text-lg font-bold tabular-nums leading-tight">{{ p.total_jobs }}</p>
                    </div>
                    <div class="rounded-lg bg-black/15 p-2">
                        <p class="text-[9px] font-semibold uppercase tracking-wide text-[var(--muted)]">{{ C.widgetInvoices }}</p>
                        <p class="text-lg font-bold tabular-nums leading-tight">{{ p.total_invoices }}</p>
                    </div>
                </div>
            </template>
            <template #widget-pending>
                <p class="text-2xl font-bold tabular-nums text-amber-200">{{ p.unapprovedToday ?? 0 }}</p>
                <p class="text-[10px] leading-snug text-[var(--muted)]">{{ C.widgetUnapprovedLabel }}</p>
            </template>
            <template #widget-orders>
                <p class="text-2xl font-bold tabular-nums text-sky-200">{{ p.pendingResetCount ?? 0 }}</p>
                <p class="text-[10px] leading-snug text-[var(--muted)]">{{ C.widgetPasswordResetsLabel }}</p>
            </template>
            <template #widget-invoices>
                <Link href="/invoices" class="text-[11px] font-semibold text-[var(--accent)]">{{ C.widgetInvoicesLink }}</Link>
            </template>
            <template #widget-next-steps>
                <DashboardWidgetNextSteps role="admin" :page-props="p" />
            </template>
            <template #widget-divisions-spark>
                <DashboardWidgetDivisionSparklines :division-cards="p.divisionCards || []" />
            </template>
            <template #widget-followups>
                <div v-if="(p.upcomingFollowups || []).length" class="space-y-1.5">
                    <p class="text-[10px] leading-relaxed text-[var(--muted)]">
                        {{ (p.upcomingFollowups || []).length }} in the next seven days
                    </p>
                    <ul class="space-y-1.5 text-[11px] leading-snug">
                        <li v-for="(fu, idx) in (p.upcomingFollowups || []).slice(0, 4)" :key="idx" class="flex flex-wrap justify-between gap-2 border-b border-[var(--border)]/40 pb-1.5 last:border-0">
                            <span class="min-w-0 font-medium text-[var(--text)]">{{ fu.customer_name }}</span>
                            <span class="shrink-0 tabular-nums text-[var(--muted)]">{{ fu.due_date }}</span>
                        </li>
                    </ul>
                </div>
                <p v-else class="text-[11px] leading-relaxed text-[var(--muted)]">No follow-ups in this window.</p>
            </template>
            <template #widget-briefing>
                <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
                    <div class="rounded-lg border border-[var(--border)]/50 bg-white/[0.04] p-2">
                        <p class="text-[9px] font-semibold uppercase tracking-wide text-[var(--muted)]">{{ C.briefingJobsToday }}</p>
                        <p class="mt-0.5 text-base font-bold tabular-nums">{{ p.jobsToday }}</p>
                    </div>
                    <div class="rounded-lg border border-[var(--border)]/50 bg-white/[0.04] p-2">
                        <p class="text-[9px] font-semibold uppercase tracking-wide text-[var(--muted)]">{{ C.briefingCompletedWeek }}</p>
                        <p class="mt-0.5 text-base font-bold tabular-nums">{{ p.jobsCompletedWeek }}</p>
                    </div>
                    <div class="rounded-lg border border-[var(--border)]/50 bg-white/[0.04] p-2">
                        <p class="text-[9px] font-semibold uppercase tracking-wide text-[var(--muted)]">{{ C.briefingCustomersWeek }}</p>
                        <p class="mt-0.5 text-base font-bold tabular-nums">{{ p.customersWeek }}</p>
                    </div>
                    <div class="rounded-lg border border-[var(--border)]/50 bg-white/[0.04] p-2">
                        <p class="text-[9px] font-semibold uppercase tracking-wide text-[var(--muted)]">{{ C.briefingActiveEmployees }}</p>
                        <p class="mt-0.5 text-base font-bold tabular-nums">{{ p.activeEmployeesToday }}</p>
                    </div>
                </div>
            </template>
            <template #widget-attention>
                <ul class="space-y-2 text-[11px] leading-relaxed text-[var(--text)]">
                    <li class="flex flex-wrap items-baseline justify-between gap-2">
                        <span class="text-[var(--muted)]">{{ C.widgetUnapprovedLabel }}</span>
                        <span class="text-base font-bold tabular-nums text-amber-200">{{ p.unapprovedToday ?? 0 }}</span>
                    </li>
                    <li class="flex flex-wrap items-baseline justify-between gap-2">
                        <span class="text-[var(--muted)]">{{ C.widgetPasswordResetsLabel }}</span>
                        <span class="text-base font-bold tabular-nums text-sky-200">{{ p.pendingResetCount ?? 0 }}</span>
                    </li>
                    <li class="flex flex-wrap items-baseline justify-between gap-2">
                        <span class="text-[var(--muted)]">{{ C.sectionFollowups }}</span>
                        <span class="text-base font-bold tabular-nums">{{ (p.upcomingFollowups || []).length }}</span>
                    </li>
                    <li v-if="formatDivisionAlertMessage(p.divisionAlert)" class="text-[10px] text-amber-100/90">
                        {{ formatDivisionAlertMessage(p.divisionAlert) }}
                    </li>
                </ul>
            </template>
        </DashboardWidgetGrid>

        <AdminDashboardPanels class="mt-10" />
    </AppShell>
</template>
