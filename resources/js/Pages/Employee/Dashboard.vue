<script setup>
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import DashboardWidgetGrid from '../../Components/DashboardWidgetGrid.vue';
import AppShell from '../../Layouts/AppShell.vue';

const page = usePage();
const p = computed(() => page.props);

const prefsUrl = computed(() => page.props.flowos?.uiPreferencesUrl || '');
</script>

<template>
    <AppShell title="Workspace">
        <div class="mb-6">
            <p class="text-[11px] font-bold uppercase tracking-wider text-[var(--muted)]">
                {{ p.greetingPeriod || 'Hello' }}
            </p>
            <h2 class="text-2xl font-bold text-[var(--text)]">Your command center</h2>
        </div>

        <DashboardWidgetGrid
            role="employee"
            :initial-layout="p.dashboardLayout || []"
            :prefs-url="prefsUrl"
        >
            <template #widget-revenue>
                <div class="grid grid-cols-2 gap-3 text-sm">
                    <div class="rounded-xl bg-black/15 p-3">
                        <p class="text-[10px] text-[var(--muted)]">Today</p>
                        <p class="text-lg font-bold tabular-nums text-[var(--text)]">₹{{ Number(p.revToday || 0).toLocaleString('en-IN') }}</p>
                    </div>
                    <div class="rounded-xl bg-black/15 p-3">
                        <p class="text-[10px] text-[var(--muted)]">7 days</p>
                        <p class="text-lg font-bold tabular-nums text-[var(--text)]">₹{{ Number(p.revWeek || 0).toLocaleString('en-IN') }}</p>
                    </div>
                </div>
            </template>
            <template #widget-pending>
                <p class="text-3xl font-bold text-amber-200">{{ p.agg?.pending ?? 0 }}</p>
                <p class="text-[12px] text-[var(--muted)]">Pending jobs</p>
            </template>
            <template #widget-orders>
                <p class="text-3xl font-bold text-sky-200">{{ p.jobsCreatedToday ?? 0 }}</p>
                <p class="text-[12px] text-[var(--muted)]">Created today</p>
            </template>
            <template #widget-invoices>
                <Link href="/invoices" class="text-sm font-semibold text-[var(--accent)] hover:underline">Open invoices →</Link>
                <p class="mt-2 text-[12px] text-[var(--muted)]">Balance &amp; collections live on the Bills page.</p>
            </template>
        </DashboardWidgetGrid>
    </AppShell>
</template>
