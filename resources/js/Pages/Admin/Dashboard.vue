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
    <AppShell title="Admin overview">
        <div class="mb-6">
            <p class="text-[11px] font-bold uppercase tracking-wider text-[var(--muted)]">{{ p.greetingPeriod }}</p>
            <h2 class="text-2xl font-bold">Operations pulse</h2>
            <p class="mt-1 text-sm text-[var(--muted)]">{{ p.pulseMessage }}</p>
        </div>

        <DashboardWidgetGrid role="admin" :initial-layout="p.dashboardLayout || []" :prefs-url="prefsUrl">
            <template #widget-revenue>
                <div class="grid grid-cols-2 gap-2 text-sm">
                    <div class="rounded-lg bg-black/15 p-2">
                        <p class="text-[10px] text-[var(--muted)]">Jobs</p>
                        <p class="text-xl font-bold">{{ p.total_jobs }}</p>
                    </div>
                    <div class="rounded-lg bg-black/15 p-2">
                        <p class="text-[10px] text-[var(--muted)]">Invoices</p>
                        <p class="text-xl font-bold">{{ p.total_invoices }}</p>
                    </div>
                </div>
            </template>
            <template #widget-pending>
                <p class="text-3xl font-bold text-amber-200">{{ p.unapprovedToday ?? 0 }}</p>
                <p class="text-[12px] text-[var(--muted)]">Unapproved today</p>
            </template>
            <template #widget-orders>
                <p class="text-3xl font-bold text-sky-200">{{ p.pendingResetCount ?? 0 }}</p>
                <p class="text-[12px] text-[var(--muted)]">Password resets</p>
            </template>
            <template #widget-invoices>
                <Link href="/invoices" class="text-sm font-semibold text-[var(--accent)]">All invoices →</Link>
            </template>
        </DashboardWidgetGrid>
    </AppShell>
</template>
