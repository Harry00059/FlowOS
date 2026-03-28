<script setup>
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import AdminDashboardPanels from '../../Components/AdminDashboardPanels.vue';
import DashboardWidgetGrid from '../../Components/DashboardWidgetGrid.vue';
import AppShell from '../../Layouts/AppShell.vue';
import { adminDashboardCopy as C, formatPulseMessage } from '../../lib/adminDashboardCopy';

const page = usePage();
const p = computed(() => page.props);
const prefsUrl = computed(() => page.props.flowos?.uiPreferencesUrl || '');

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
</script>

<template>
    <AppShell :title="C.appShellTitle">
        <div class="mb-8 max-w-4xl">
            <p class="text-[11px] font-bold uppercase tracking-wider text-[var(--muted)]">{{ greetingPeriod }}</p>
            <h2 class="mt-1 text-2xl font-bold tracking-tight text-[var(--text)]">{{ C.introHeading }}</h2>
            <p class="mt-2 text-sm leading-relaxed text-[var(--muted)]">{{ pulseMessage }}</p>
        </div>

        <DashboardWidgetGrid role="admin" :initial-layout="p.dashboardLayout || []" :prefs-url="prefsUrl">
            <template #widget-revenue>
                <div class="grid grid-cols-2 gap-2 text-sm">
                    <div class="rounded-lg bg-black/15 p-2">
                        <p class="text-[10px] text-[var(--muted)]">{{ C.widgetJobs }}</p>
                        <p class="text-xl font-bold">{{ p.total_jobs }}</p>
                    </div>
                    <div class="rounded-lg bg-black/15 p-2">
                        <p class="text-[10px] text-[var(--muted)]">{{ C.widgetInvoices }}</p>
                        <p class="text-xl font-bold">{{ p.total_invoices }}</p>
                    </div>
                </div>
            </template>
            <template #widget-pending>
                <p class="text-3xl font-bold text-amber-200">{{ p.unapprovedToday ?? 0 }}</p>
                <p class="text-[12px] text-[var(--muted)]">{{ C.widgetUnapprovedLabel }}</p>
            </template>
            <template #widget-orders>
                <p class="text-3xl font-bold text-sky-200">{{ p.pendingResetCount ?? 0 }}</p>
                <p class="text-[12px] text-[var(--muted)]">{{ C.widgetPasswordResetsLabel }}</p>
            </template>
            <template #widget-invoices>
                <Link href="/invoices" class="text-sm font-semibold text-[var(--accent)]">{{ C.widgetInvoicesLink }}</Link>
            </template>
        </DashboardWidgetGrid>

        <AdminDashboardPanels class="mt-10" />
    </AppShell>
</template>
