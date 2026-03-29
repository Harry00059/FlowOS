<script setup>
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppShell from '../../Layouts/AppShell.vue';
import { paginationLabel } from '../../lib/paginationLabel';

const page = usePage();
const p = computed(() => page.props);

const divOrder = ['GC', 'CP', 'DC', 'AU'];

const breadcrumbs = computed(() => {
    if (!p.value.showAdminCustomersBreadcrumb) {
        return [];
    }
    return [
        { label: p.value.breadcrumbRootLabel || 'Dashboard', href: p.value.breadcrumbRootUrl },
        { label: 'Customers' },
    ];
});

const divisionCodes = computed(() => {
    const urls = p.value.divChipUrls || {};
    return divOrder.filter((code) => Object.prototype.hasOwnProperty.call(urls, code));
});

function chipClasses(code) {
    const div = p.value.division || '';
    const pres = p.value.divPresentation || {};
    const inactive = p.value.chipInactive || '';
    if (code === '') {
        return div === ''
            ? 'border-[var(--accent-border)] bg-[var(--accent-bg)] text-[var(--accent)]'
            : inactive;
    }
    if (div === code && pres[code]?.chip) {
        return pres[code].chip;
    }
    return inactive;
}

const tableRows = computed(() => {
    if (!p.value.hasTable || !p.value.customers?.data) {
        return [];
    }
    return p.value.customers.data.map((row) => {
        const c = row.customer || row;
        const id = c.id;
        const admin = !!p.value.showAdminCustomerTableActions;
        return {
            id,
            name: c.name || '—',
            email: c.email || '',
            area: c.area || '',
            mobile: c.mobile || '',
            mobile2: c.mobile2 || '',
            tel_href: row.tel_href || null,
            div_code: row.div_code || '',
            div_pill_style: row.div_pill_style || '',
            job_count: row.job_count ?? 0,
            job_plural: row.job_plural !== false,
            has_active: !!row.has_active,
            active_jobs: row.active_jobs ?? 0,
            last_job_label: row.last_job_label || '—',
            row_nav_url: row.row_nav_url || '',
            admin_profile_url: row.admin_profile_url || '',
            wa_path: row.wa_path || '',
            view_url: admin ? row.admin_profile_url : row.crm_url,
        };
    });
});

function onRowNavigate(e, url) {
    if (!url) {
        return;
    }
    if (e.target.closest?.('[data-stop-row-nav]')) {
        return;
    }
    router.visit(url);
}

function onRowKeydown(e, url) {
    if (e.key !== 'Enter' && e.key !== ' ') {
        return;
    }
    e.preventDefault();
    if (!e.target.closest?.('[data-stop-row-nav]')) {
        router.visit(url);
    }
}
</script>

<template>
    <AppShell title="Customers" :breadcrumbs="breadcrumbs">
        <div class="mb-5 flex flex-col gap-1 min-[500px]:flex-row min-[500px]:items-start min-[500px]:justify-between">
            <p class="text-[13px] text-[var(--muted)]">{{ p.directoryHeaderSubtitle || 'Directory' }}</p>
            <Link
                v-if="p.showEmployeeAddCustomerButton && p.employeeCustomersCreateUrl"
                :href="p.employeeCustomersCreateUrl"
                class="shrink-0 rounded-lg bg-[var(--accent-secondary)] px-4 py-2 text-[13px] font-semibold text-[var(--bg)] hover:bg-[var(--accent)]"
            >
                + Add customer
            </Link>
        </div>

        <div v-if="!p.hasTable" class="rounded-xl border border-[var(--border)] bg-[var(--surface)] p-6 text-sm text-amber-100" role="status">
            The <code class="rounded bg-black/20 px-1.5 py-0.5 text-[12px]">customers</code> table is missing. Import the legacy schema or run migrations.
        </div>

        <template v-else>
            <form :action="p.directoryIndexUrl" method="get" class="mb-4 flex flex-col gap-3">
                <input type="hidden" name="focus" :value="p.focus || ''" />
                <div class="flex flex-wrap items-center gap-2">
                    <div class="relative flex min-w-[200px] flex-1 items-center gap-2">
                        <svg
                            class="h-[18px] w-[18px] shrink-0 text-[var(--muted)]"
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="2"
                            aria-hidden="true"
                        >
                            <circle cx="11" cy="11" r="8" />
                            <path d="M21 21l-4.35-4.35" />
                        </svg>
                        <input
                            type="text"
                            name="q"
                            :value="p.search || ''"
                            placeholder="Search name, phone, email…"
                            autocomplete="off"
                            aria-label="Search customers"
                            class="min-w-0 flex-1 rounded-lg border border-[var(--border)] bg-[var(--surface)] px-3.5 py-2 text-[13px] text-[var(--text)] placeholder:text-[var(--muted)] focus:border-[var(--accent)] focus:outline-none focus:ring-2 focus:ring-[var(--accent-bg)]"
                        />
                        <button
                            type="submit"
                            class="shrink-0 rounded-lg border border-[var(--border)] bg-transparent px-4 py-2 text-[13px] font-semibold text-[var(--text)] hover:bg-[var(--surface2)]"
                        >
                            Search
                        </button>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <Link
                        :href="(p.divChipUrls && p.divChipUrls['']) || p.directoryIndexUrl"
                        class="rounded-full border px-3.5 py-1.5 text-[12px] font-semibold transition-colors"
                        :class="chipClasses('')"
                    >
                        All
                    </Link>
                    <Link
                        v-for="code in divisionCodes"
                        :key="code"
                        :href="p.divChipUrls[code]"
                        class="rounded-full border px-3.5 py-1.5 text-[12px] font-semibold transition-colors"
                        :class="chipClasses(code)"
                    >
                        {{ code }}
                    </Link>
                    <label class="sr-only" for="cd-sort">Sort list</label>
                    <select
                        id="cd-sort"
                        name="sort"
                        class="ml-auto rounded-lg border border-[var(--border)] bg-[var(--surface)] px-3 py-2 text-[13px] text-[var(--text)] focus:border-[var(--accent)] focus:outline-none"
                        :value="p.sort || 'name'"
                        @change="($event.target).form.requestSubmit()"
                    >
                        <option value="name">Sort: {{ (p.sortLabels && p.sortLabels.name) || 'Name A–Z' }}</option>
                        <option value="jobs">Sort: {{ (p.sortLabels && p.sortLabels.jobs) || 'Most jobs' }}</option>
                        <option value="created">Sort: {{ (p.sortLabels && p.sortLabels.created) || 'Newest first' }}</option>
                    </select>
                </div>
                <input type="hidden" name="div" :value="p.division || ''" />
                <input type="hidden" name="page" value="1" />
            </form>

            <div v-if="p.hasFilters" class="mb-4 flex flex-wrap items-center gap-2 text-[12px] text-[var(--muted)]" role="status">
                <span>Active filters:</span>
                <span v-if="p.directorySearchPillText" class="inline-flex items-center gap-1.5 rounded-full border border-[var(--border)] bg-[var(--surface2)] px-2.5 py-1 text-[11px] font-semibold text-[var(--text)]">
                    Search: “{{ p.directorySearchPillText }}”
                </span>
                <span v-if="p.division" class="inline-flex items-center gap-1.5 rounded-full border border-[var(--border)] bg-[var(--surface2)] px-2.5 py-1 text-[11px] font-semibold text-[var(--text)]">
                    Division: {{ p.division }}
                </span>
                <span v-if="p.focus === 'active'" class="inline-flex items-center gap-1.5 rounded-full border border-[var(--border)] bg-[var(--surface2)] px-2.5 py-1 text-[11px] font-semibold text-[var(--text)]">
                    With active jobs
                </span>
                <span v-else-if="p.focus === 'new_month'" class="inline-flex items-center gap-1.5 rounded-full border border-[var(--border)] bg-[var(--surface2)] px-2.5 py-1 text-[11px] font-semibold text-[var(--text)]">
                    New activity this month
                </span>
                <span
                    v-if="p.sort && p.sort !== 'name' && p.sortLabels && p.sortLabels[p.sort]"
                    class="inline-flex items-center gap-1.5 rounded-full border border-[var(--border)] bg-[var(--surface2)] px-2.5 py-1 text-[11px] font-semibold text-[var(--text)]"
                >
                    {{ p.sortLabels[p.sort] }}
                </span>
                <Link :href="p.directoryIndexUrl" class="text-[12px] font-semibold text-[var(--accent)] underline-offset-2 hover:underline">Clear all</Link>
            </div>

            <div class="mb-5 grid grid-cols-1 gap-3 sm:grid-cols-3">
                <Link
                    :href="(p.directoryStatUrls && p.directoryStatUrls.all) || p.directoryIndexUrl"
                    class="relative block overflow-hidden rounded-[14px] border p-4 transition-all hover:-translate-y-0.5 hover:border-white/[0.12]"
                    :class="
                        (p.focus || '') === ''
                            ? 'border-[var(--accent)] shadow-[0_0_0_1px_var(--accent-border)]'
                            : 'border-[var(--border)] bg-[var(--surface)]'
                    "
                >
                    <div class="absolute left-0 right-0 top-0 h-[3px] rounded-t-[14px] bg-gradient-to-r from-[var(--accent-secondary)] to-[var(--accent)]" />
                    <div class="mb-3 flex justify-between pt-1">
                        <div class="flex h-[38px] w-[38px] items-center justify-center rounded-lg bg-[var(--accent-bg)] text-[var(--accent)]">
                            <svg class="h-[17px] w-[17px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2" />
                                <circle cx="9" cy="7" r="4" />
                                <path d="M23 21v-2a4 4 0 00-3-3.87" />
                                <path d="M16 3.13a4 4 0 010 7.75" />
                            </svg>
                        </div>
                    </div>
                    <div class="text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Total customers</div>
                    <div class="text-[26px] font-extrabold tracking-tight text-[var(--text)]">{{ (p.statsFormatted && p.statsFormatted.all_total) || '0' }}</div>
                    <div class="mt-1.5 text-[10px] text-[var(--muted)] opacity-85">Full directory</div>
                </Link>

                <Link
                    :href="(p.directoryStatUrls && p.directoryStatUrls.active) || p.directoryIndexUrl"
                    class="relative block overflow-hidden rounded-[14px] border p-4 transition-all hover:-translate-y-0.5 hover:border-white/[0.12]"
                    :class="
                        p.focus === 'active'
                            ? 'border-[var(--accent)] shadow-[0_0_0_1px_var(--accent-border)]'
                            : 'border-[var(--border)] bg-[var(--surface)]'
                    "
                >
                    <div class="absolute left-0 right-0 top-0 h-[3px] rounded-t-[14px] bg-gradient-to-r from-emerald-600 to-[var(--accent)]" />
                    <div class="mb-3 flex justify-between pt-1">
                        <div class="flex h-[38px] w-[38px] items-center justify-center rounded-lg bg-emerald-500/12 text-emerald-500">
                            <svg class="h-[17px] w-[17px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <path d="M9 11l3 3L22 4" />
                                <path d="M21 12v7a2 2 0 01-2 2H5a2 2 0 01-2-2V5a2 2 0 012-2h11" />
                            </svg>
                        </div>
                    </div>
                    <div class="text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">With active jobs</div>
                    <div class="text-[26px] font-extrabold tracking-tight text-[var(--text)]">{{ (p.statsFormatted && p.statsFormatted.active_cust) || '0' }}</div>
                    <div class="mt-1.5 text-[10px] text-[var(--muted)] opacity-85">Tap to filter list</div>
                </Link>

                <Link
                    :href="(p.directoryStatUrls && p.directoryStatUrls.new_month) || p.directoryIndexUrl"
                    class="relative block overflow-hidden rounded-[14px] border p-4 transition-all hover:-translate-y-0.5 hover:border-white/[0.12]"
                    :class="
                        p.focus === 'new_month'
                            ? 'border-[var(--accent)] shadow-[0_0_0_1px_var(--accent-border)]'
                            : 'border-[var(--border)] bg-[var(--surface)]'
                    "
                >
                    <div class="absolute left-0 right-0 top-0 h-[3px] rounded-t-[14px] bg-gradient-to-r from-amber-600 to-pink-600" />
                    <div class="mb-3 flex justify-between pt-1">
                        <div class="flex h-[38px] w-[38px] items-center justify-center rounded-lg bg-amber-500/12 text-amber-600">
                            <svg class="h-[17px] w-[17px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <rect x="3" y="4" width="18" height="18" rx="2" ry="2" />
                                <line x1="16" y1="2" x2="16" y2="6" />
                                <line x1="8" y1="2" x2="8" y2="6" />
                                <line x1="3" y1="10" x2="21" y2="10" />
                            </svg>
                        </div>
                    </div>
                    <div class="text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">New this month</div>
                    <div class="text-[26px] font-extrabold tracking-tight text-[var(--text)]">{{ (p.statsFormatted && p.statsFormatted.new_this_month) || '0' }}</div>
                    <div class="mt-1.5 text-[10px] text-[var(--muted)] opacity-85">Customers with jobs (this month)</div>
                </Link>
            </div>

            <div class="overflow-hidden rounded-[14px] border border-[var(--border)] bg-[var(--surface)]">
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-[var(--border)] px-5 py-3.5">
                    <span class="text-[13px] font-semibold text-[var(--muted)]">{{ p.directoryTableHeadline || 'All customers' }}</span>
                    <Link
                        v-if="p.showDirectoryTableClear"
                        :href="p.directoryIndexUrl"
                        class="rounded-lg border border-[var(--border)] px-3.5 py-1.5 text-[12px] font-semibold text-[var(--text)] hover:bg-[var(--surface2)]"
                    >
                        Clear filters
                    </Link>
                </div>

                <template v-if="tableRows.length === 0">
                    <div class="px-6 py-12 text-center">
                        <svg
                            class="mx-auto mb-3 h-12 w-12 text-[var(--muted)] opacity-45"
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="1.5"
                            aria-hidden="true"
                        >
                            <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2" />
                            <circle cx="9" cy="7" r="4" />
                            <path d="M22 21v-2a4 4 0 0 0-3-3.87" />
                            <path d="M16 3.13a4 4 0 0 1 0 7.75" />
                        </svg>
                        <p class="mx-auto max-w-[320px] text-[15px] text-[var(--muted)]">
                            {{
                                p.showDirectoryTableClear
                                    ? 'No customers match your filters. Try clearing search or switching the overview card.'
                                    : 'No customers yet.'
                            }}
                        </p>
                        <Link
                            v-if="p.showEmployeeEmptyStateAddCustomer && !p.showDirectoryTableClear && p.employeeCustomersCreateUrl"
                            :href="p.employeeCustomersCreateUrl"
                            class="mt-4 inline-flex rounded-lg bg-[var(--accent-secondary)] px-4 py-2 text-[13px] font-semibold text-[var(--bg)] hover:bg-[var(--accent)]"
                        >
                            + Add customer
                        </Link>
                    </div>
                </template>

                <div v-else class="max-h-[min(65vh,720px)] overflow-auto">
                    <table class="w-full border-collapse text-left text-[13px]">
                        <thead class="sticky top-0 z-10 bg-[var(--surface2)] shadow-sm">
                            <tr class="border-b border-[var(--border)] text-[11px] font-bold uppercase tracking-wider text-[var(--muted)]">
                                <th class="px-4 py-3">Customer</th>
                                <th class="px-4 py-3">Phone</th>
                                <th class="px-4 py-3">Division</th>
                                <th class="px-4 py-3">Jobs</th>
                                <th class="px-4 py-3">Last job</th>
                                <th class="px-4 py-3">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="row in tableRows"
                                :key="row.id"
                                class="cursor-pointer border-b border-[var(--border)] transition-colors last:border-0 hover:bg-white/[0.04]"
                                :tabindex="0"
                                role="button"
                                :aria-label="'Open ' + row.name"
                                @click="onRowNavigate($event, row.row_nav_url)"
                                @keydown="onRowKeydown($event, row.row_nav_url)"
                            >
                                <td class="px-4 py-3.5 align-middle">
                                    <div class="font-bold text-[var(--text)]">{{ row.name }}</div>
                                    <div v-if="row.email" class="mt-0.5 text-[12px] text-[var(--muted)]">{{ row.email }}</div>
                                    <div v-if="row.area" class="mt-0.5 text-[12px] text-[var(--muted)]">{{ row.area }}</div>
                                </td>
                                <td class="px-4 py-3.5 align-middle">
                                    <template v-if="row.tel_href">
                                        <a
                                            :href="row.tel_href"
                                            class="text-[var(--text)] no-underline hover:underline"
                                            data-stop-row-nav
                                            @click.stop
                                        >
                                            {{ row.mobile }}
                                        </a>
                                        <div v-if="row.mobile2" class="mt-0.5 text-[12px] text-[var(--muted)]">{{ row.mobile2 }}</div>
                                    </template>
                                    <span v-else class="text-[var(--muted)]">—</span>
                                </td>
                                <td class="px-4 py-3.5 align-middle">
                                    <span
                                        v-if="row.div_pill_style && row.div_code"
                                        class="inline-block rounded-full border px-2 py-0.5 text-[11px] font-semibold tracking-wide"
                                        :style="row.div_pill_style"
                                    >
                                        {{ row.div_code }}
                                    </span>
                                    <span v-else class="text-[12px] text-[var(--muted)]">—</span>
                                </td>
                                <td class="px-4 py-3.5 align-middle">
                                    <span
                                        class="inline-flex items-center gap-1 rounded-full px-2.5 py-1 text-[12px] font-semibold"
                                        :class="
                                            row.has_active
                                                ? 'bg-[var(--accent-bg)] text-[var(--accent)]'
                                                : 'bg-[var(--surface2)] text-[var(--muted)]'
                                        "
                                    >
                                        <span v-if="row.has_active" class="h-1.5 w-1.5 shrink-0 animate-pulse rounded-full bg-[var(--accent)]" aria-hidden="true" />
                                        {{ row.job_count }} job{{ row.job_plural ? 's' : '' }}
                                        <template v-if="row.has_active">&nbsp;({{ row.active_jobs }} active)</template>
                                    </span>
                                </td>
                                <td class="px-4 py-3.5 align-middle text-[12px] text-[var(--muted)]">{{ row.last_job_label }}</td>
                                <td class="px-4 py-3.5 align-middle">
                                    <div class="flex flex-wrap gap-1.5">
                                        <Link
                                            v-if="row.view_url"
                                            :href="row.view_url"
                                            class="rounded-md border border-[var(--accent-border)] bg-[var(--accent-bg)] px-3 py-1 text-[12px] font-semibold text-[var(--accent)] hover:brightness-110"
                                            data-stop-row-nav
                                            @click.stop
                                        >
                                            View
                                        </Link>
                                        <a
                                            v-if="row.wa_path"
                                            :href="'https://wa.me/' + row.wa_path"
                                            target="_blank"
                                            rel="noopener"
                                            class="rounded-md border border-[rgba(37,211,102,0.35)] bg-[rgba(37,211,102,0.1)] px-3 py-1 text-[12px] font-semibold text-[#25D366] hover:bg-[rgba(37,211,102,0.2)]"
                                            data-stop-row-nav
                                            @click.stop
                                        >
                                            WA
                                        </a>
                                        <span
                                            v-else
                                            class="cursor-default rounded-md border border-[var(--border)] px-3 py-1 text-[12px] font-semibold text-[var(--muted)] opacity-40"
                                        >
                                            WA
                                        </span>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div
                    v-if="p.customers?.last_page > 1"
                    class="flex flex-wrap items-center justify-between gap-2 border-t border-[var(--border)] px-5 py-4"
                >
                    <div class="text-[12px] text-[var(--muted)]">
                        Page {{ p.customers.current_page }} of {{ p.customers.last_page }} · {{ p.customers.total }} customers
                    </div>
                    <div class="flex flex-wrap gap-1.5 text-[12px]">
                        <Link
                            v-for="l in p.customers.links"
                            v-show="l.url"
                            :key="String(l.label) + l.url"
                            :href="l.url"
                            class="rounded-lg border border-[var(--border)] px-2 py-1"
                            :class="{ 'bg-[var(--accent-bg)] text-[var(--accent)]': l.active }"
                            preserve-scroll
                        >
                            {{ paginationLabel(l.label) }}
                        </Link>
                    </div>
                </div>
            </div>
        </template>
    </AppShell>
</template>
