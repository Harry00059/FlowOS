<script setup>
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import DashboardAiDigestPanel from '../../Components/DashboardAiDigestPanel.vue';
import DashboardWidgetGrid from '../../Components/DashboardWidgetGrid.vue';
import DashboardWidgetNextSteps from '../../Components/DashboardWidgetNextSteps.vue';
import AppShell from '../../Layouts/AppShell.vue';

const page = usePage();
const p = computed(() => page.props);

const prefsUrl = computed(() => page.props.flowos?.uiPreferencesUrl || '');

const aiContextEmployee = computed(() => ({
    role: 'employee',
    pending: p.value.agg?.pending ?? 0,
    in_progress: p.value.agg?.in_progress ?? 0,
    urgent_count: p.value.agg?.urgent_count ?? 0,
    done_today: p.value.agg?.done_today ?? 0,
    jobs_created_today: p.value.jobsCreatedToday ?? 0,
    notes_to_resolve: p.value.notesToResolve ?? 0,
    rev_today: p.value.revToday ?? 0,
    rev_week: p.value.revWeek ?? 0,
}));
</script>

<template>
    <AppShell title="Workspace">
        <div class="mb-6 max-w-4xl">
            <p class="text-[11px] font-bold uppercase tracking-wider text-[var(--muted)]">
                {{ p.greetingPeriod || 'Hello' }}
            </p>
            <h2 class="text-2xl font-bold tracking-tight text-[var(--text)]">Your command center</h2>
        </div>

        <DashboardAiDigestPanel
            :context="aiContextEmployee"
            title="AI briefing"
            subtitle="Grounded in your workload stats. Add a short question and refresh when you want a sharper angle (requires OpenAI key on the server)."
        />

        <DashboardWidgetGrid
            role="employee"
            :initial-layout="p.dashboardLayout || []"
            :prefs-url="prefsUrl"
        >
            <template #widget-revenue>
                <div class="grid grid-cols-2 gap-2">
                    <div class="rounded-lg bg-black/15 p-2">
                        <p class="text-[9px] font-semibold uppercase tracking-wide text-[var(--muted)]">Today</p>
                        <p class="text-base font-bold tabular-nums leading-tight text-[var(--text)]">₹{{ Number(p.revToday || 0).toLocaleString('en-IN') }}</p>
                    </div>
                    <div class="rounded-lg bg-black/15 p-2">
                        <p class="text-[9px] font-semibold uppercase tracking-wide text-[var(--muted)]">7 days</p>
                        <p class="text-base font-bold tabular-nums leading-tight text-[var(--text)]">₹{{ Number(p.revWeek || 0).toLocaleString('en-IN') }}</p>
                    </div>
                </div>
            </template>
            <template #widget-pending>
                <p class="text-2xl font-bold tabular-nums text-amber-200">{{ p.agg?.pending ?? 0 }}</p>
                <p class="text-[10px] leading-snug text-[var(--muted)]">Pending jobs</p>
            </template>
            <template #widget-orders>
                <p class="text-2xl font-bold tabular-nums text-sky-200">{{ p.jobsCreatedToday ?? 0 }}</p>
                <p class="text-[10px] leading-snug text-[var(--muted)]">Created today</p>
            </template>
            <template #widget-invoices>
                <Link href="/invoices" class="text-[11px] font-semibold text-[var(--accent)] hover:underline">Open invoices →</Link>
                <p class="mt-1.5 text-[10px] leading-relaxed text-[var(--muted)]">Balance &amp; collections live on the Bills page.</p>
            </template>
            <template #widget-next-steps>
                <DashboardWidgetNextSteps role="employee" :page-props="p" />
            </template>
            <template #widget-attention>
                <ul class="space-y-2 text-[11px] leading-relaxed text-[var(--text)]">
                    <li class="flex flex-wrap items-baseline justify-between gap-2">
                        <span class="text-[var(--muted)]">Pending jobs</span>
                        <span class="text-base font-bold tabular-nums text-amber-200">{{ p.agg?.pending ?? 0 }}</span>
                    </li>
                    <li class="flex flex-wrap items-baseline justify-between gap-2">
                        <span class="text-[var(--muted)]">In progress</span>
                        <span class="text-base font-bold tabular-nums text-sky-200">{{ p.agg?.in_progress ?? 0 }}</span>
                    </li>
                    <li class="flex flex-wrap items-baseline justify-between gap-2">
                        <span class="text-[var(--muted)]">Urgent</span>
                        <span class="text-base font-bold tabular-nums">{{ p.agg?.urgent_count ?? 0 }}</span>
                    </li>
                    <li class="flex flex-wrap items-baseline justify-between gap-2">
                        <span class="text-[var(--muted)]">Smart-note alerts</span>
                        <span class="text-base font-bold tabular-nums">{{ p.notesToResolve ?? 0 }}</span>
                    </li>
                </ul>
            </template>
        </DashboardWidgetGrid>
    </AppShell>
</template>
