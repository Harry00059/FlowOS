<script setup>
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { adminDashboardCopy as C, formatDivisionAlertMessage } from '../lib/adminDashboardCopy';
import {
    DIVISION_SECTION_ORDER,
    divisionBadgeKey,
    expandUrlTpl,
    formatJobDateShort,
    panelAccentForDivisionCode,
} from '../lib/adminDashboardUi';
import StatusBadge from './StatusBadge.vue';

const page = usePage();
const p = computed(() => page.props);

const urls = computed(() => p.value.urls || {});
const jobShow = (id) => expandUrlTpl(urls.value.job_show, id);
const customerShow = (id) => expandUrlTpl(urls.value.customer_show, id);

const alertLine = computed(() => formatDivisionAlertMessage(p.value.divisionAlert));

const divisionCodesOrdered = computed(() => {
    const raw = p.value.recentByDivision || {};
    const keys = Object.keys(raw);
    const rank = (k) => {
        const i = DIVISION_SECTION_ORDER.indexOf(String(k).toLowerCase());

        return i === -1 ? 100 : i;
    };

    return [...keys].sort((a, b) => rank(a) - rank(b) || String(a).localeCompare(String(b)));
});

function accent(code) {
    return panelAccentForDivisionCode(code);
}
</script>

<template>
    <div class="flowos-dashboard-panels">
        <!-- Briefing -->
        <section v-if="p.jobsToday != null" class="flowos-dash-briefing flowos-dash-briefing-grid">
            <div class="flowos-dash-tile data-surface rounded-xl border border-[var(--border)]/60 p-3">
                <p class="text-[10px] font-semibold uppercase tracking-wide text-[var(--muted)]">{{ C.briefingJobsToday }}</p>
                <p class="mt-1 text-2xl font-bold tabular-nums text-[var(--text)]">{{ p.jobsToday }}</p>
            </div>
            <div class="flowos-dash-tile data-surface rounded-xl border border-[var(--border)]/60 p-3">
                <p class="text-[10px] font-semibold uppercase tracking-wide text-[var(--muted)]">{{ C.briefingCompletedWeek }}</p>
                <p class="mt-1 text-2xl font-bold tabular-nums text-[var(--text)]">{{ p.jobsCompletedWeek }}</p>
            </div>
            <div class="flowos-dash-tile data-surface rounded-xl border border-[var(--border)]/60 p-3">
                <p class="text-[10px] font-semibold uppercase tracking-wide text-[var(--muted)]">{{ C.briefingCustomersWeek }}</p>
                <p class="mt-1 text-2xl font-bold tabular-nums text-[var(--text)]">{{ p.customersWeek }}</p>
            </div>
            <div class="flowos-dash-tile data-surface rounded-xl border border-[var(--border)]/60 p-3">
                <p class="text-[10px] font-semibold uppercase tracking-wide text-[var(--muted)]">{{ C.briefingActiveEmployees }}</p>
                <p class="mt-1 text-2xl font-bold tabular-nums text-[var(--text)]">{{ p.activeEmployeesToday }}</p>
            </div>
        </section>

        <!-- Division alert -->
        <div
            v-if="alertLine"
            class="flowos-dash-alert rounded-xl border border-amber-500/35 bg-amber-500/10 px-4 py-3 text-sm text-amber-100"
            role="status"
        >
            {{ alertLine }}
        </div>

        <!-- Division pulse + division cards — full main-column width with shared backdrop -->
        <div
            v-if="(p.divisionPulse || []).length || (p.divisionCards || []).length"
            class="flowos-dash-bleed"
        >
            <section v-if="(p.divisionPulse || []).length" class="flowos-dash-bleed__section">
                <h3 class="flowos-dash-bleed__title">{{ C.sectionDivisionPulse }}</h3>
                <div class="flowos-dash-pulse-grid">
                    <div
                        v-for="row in p.divisionPulse"
                        :key="row.code"
                        class="flowos-dash-pulse-chip border border-[var(--border)] bg-white/[0.04] text-[12px]"
                    >
                        <div class="flowos-dash-pulse-chip__main min-w-0">
                            <span class="font-semibold tracking-tight text-[var(--text)]">{{ row.code }}</span>
                            <span class="line-clamp-2 text-[11px] leading-snug text-[var(--muted)]">{{ row.name }}</span>
                        </div>
                        <span class="flowos-dash-pulse-chip__pending tabular-nums text-amber-200">{{ row.pending }}</span>
                    </div>
                </div>
            </section>

            <section v-if="(p.divisionCards || []).length" class="flowos-dash-bleed__section flowos-dash-bleed__section--divisions">
                <h3 class="flowos-dash-bleed__title">{{ C.sectionDivisions }}</h3>
                <div class="flowos-dash-division-grid--dense">
                    <div
                        v-for="d in p.divisionCards"
                        :key="d.id"
                        class="flowos-dash-division-card data-surface flex h-full min-h-0 flex-col border border-[var(--border)]/60 p-3"
                    >
                        <div class="flex items-start justify-between gap-2">
                            <span
                                class="rounded-md px-2 py-0.5 text-[10px] font-bold uppercase"
                                :class="{
                                    'bg-[var(--accent)]/15 text-[var(--accent)]': divisionBadgeKey(d.code_key) === 'gc',
                                    'bg-violet-500/15 text-violet-300': divisionBadgeKey(d.code_key) === 'cp',
                                    'bg-emerald-500/15 text-emerald-300': divisionBadgeKey(d.code_key) === 'dc',
                                    'bg-amber-500/15 text-amber-200': divisionBadgeKey(d.code_key) === 'au',
                                    'bg-white/10 text-[var(--muted)]': divisionBadgeKey(d.code_key) === 'default',
                                }"
                            >
                                {{ d.short_code }}
                            </span>
                        </div>
                        <p class="mt-1.5 text-[13px] font-semibold leading-snug text-[var(--text)]">{{ d.name }}</p>
                        <p v-if="d.description" class="mt-1 line-clamp-2 text-[11px] leading-snug text-[var(--muted)]">{{ d.description }}</p>
                        <div class="mt-auto flex flex-wrap gap-x-4 gap-y-1 pt-2 text-[11px] text-[var(--muted)]">
                            <span>{{ C.divisionJobs }} <strong class="text-[var(--text)]">{{ d.job_count }}</strong></span>
                            <span>{{ C.divisionPending }} <strong class="text-amber-200">{{ d.pending_count }}</strong></span>
                        </div>
                    </div>
                </div>
            </section>
        </div>

        <!-- Upcoming follow-ups -->
        <section v-if="(p.upcomingFollowups || []).length" id="flowos-dash-followups">
            <h3 class="mb-3 text-[11px] font-bold uppercase tracking-wide text-[var(--muted)]">{{ C.sectionFollowups }}</h3>
            <ul class="flowos-dash-list-panel divide-y divide-[var(--border)]/50 rounded-xl border border-[var(--border)]/60 bg-[var(--surface)]">
                <li
                    v-for="(fu, idx) in p.upcomingFollowups"
                    :key="idx"
                    class="flex flex-wrap items-center justify-between gap-2 px-4 py-2.5 text-[13px]"
                >
                    <div>
                        <Link
                            v-if="fu.job_id"
                            :href="jobShow(fu.job_id)"
                            class="font-mono font-semibold text-[var(--accent)] hover:underline"
                        >
                            {{ fu.job_number }}
                        </Link>
                        <span v-else class="font-mono">{{ fu.job_number }}</span>
                        <span class="text-[var(--muted)]"> · {{ fu.customer_name }}</span>
                    </div>
                    <span class="text-[12px] text-[var(--muted)]">{{ fu.due_date }}</span>
                </li>
            </ul>
        </section>

        <!-- Recent jobs by division -->
        <section v-if="divisionCodesOrdered.length">
            <h3 class="mb-3 text-[11px] font-bold uppercase tracking-wide text-[var(--muted)]">{{ C.sectionRecentByDivision }}</h3>
            <div class="flowos-dash-recent-stack space-y-6">
                <div v-for="code in divisionCodesOrdered" :key="code" class="flowos-dash-recent-block">
                    <div
                        class="flowos-dash-recent-head mb-2 flex min-h-[2.25rem] items-center gap-2 border-b border-solid pb-2"
                        :style="{ borderColor: accent(code).border }"
                    >
                        <span class="text-sm font-bold leading-none" :style="{ color: accent(code).head }">
                            {{ p.recentByDivision[code]?.name || code.toUpperCase() }}
                        </span>
                    </div>
                    <div class="flowos-dash-table-panel overflow-x-auto rounded-xl border border-[var(--border)]/40 bg-[var(--surface)]">
                        <table class="w-full min-w-[640px] border-collapse text-[13px]">
                            <thead class="bg-[var(--surface2)] text-[11px] uppercase text-[var(--muted)]">
                                <tr>
                                    <th class="px-3 py-2 text-left">{{ C.tableJob }}</th>
                                    <th class="px-3 py-2 text-left">{{ C.tableCustomer }}</th>
                                    <th class="px-3 py-2 text-left">{{ C.tableStatus }}</th>
                                    <th class="px-3 py-2 text-right">{{ C.tableDate }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="job in p.recentByDivision[code]?.jobs || []"
                                    :key="job.id"
                                    class="border-t border-[var(--border)]/40"
                                >
                                    <td class="px-3 py-2">
                                        <Link :href="jobShow(job.id)" class="font-mono font-semibold text-[var(--accent)] hover:underline">
                                            {{ job.job_number }}
                                        </Link>
                                    </td>
                                    <td class="px-3 py-2">
                                        <Link
                                            v-if="job.customer_id"
                                            :href="customerShow(job.customer_id)"
                                            class="hover:underline"
                                        >
                                            {{ job.customer_name || '—' }}
                                        </Link>
                                        <span v-else>{{ job.customer_name || '—' }}</span>
                                    </td>
                                    <td class="px-3 py-2">
                                        <StatusBadge :status="job.status" :label="job.status" />
                                    </td>
                                    <td class="px-3 py-2 text-right tabular-nums text-[var(--muted)]">
                                        {{ formatJobDateShort(job) }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </section>
    </div>
</template>
