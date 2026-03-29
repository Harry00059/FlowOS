<script setup>
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import AppShell from '../../Layouts/AppShell.vue';
import { paginationLabel } from '../../lib/paginationLabel';

const DENSITY_KEY = 'customers-directory-density';

const page = usePage();
const p = computed(() => page.props);

const searchInputRef = ref(null);
const isNavigating = ref(false);
const liveTick = ref(0);

const density = ref('comfortable');

const divOrder = ['GC', 'CP', 'DC', 'AU'];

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

function chipAriaCurrent(code) {
    const div = p.value.division || '';
    if (code === '') {
        return div === '' ? 'page' : undefined;
    }
    return div === code ? 'page' : undefined;
}

const clearSearchOnlyHref = computed(() => {
    const base = p.value.directoryIndexUrl || '';
    const params = new URLSearchParams();
    params.set('sort', p.value.sort || 'name');
    if (p.value.focus) {
        params.set('focus', String(p.value.focus));
    }
    if (p.value.division) {
        params.set('div', String(p.value.division));
    }
    const qs = params.toString();
    return qs ? `${base}?${qs}` : base;
});

const sortedByLabel = computed(() => {
    const sort = p.value.sort || 'name';
    const labels = p.value.sortLabels || {};
    return labels[sort] || (sort === 'name' ? 'Name A–Z' : sort === 'jobs' ? 'Most jobs' : 'Newest first');
});

const paginationRangeText = computed(() => {
    const c = p.value.customers;
    if (!c || typeof c.total !== 'number') {
        return '';
    }
    if (c.total === 0) {
        return 'No customers on this page';
    }
    const from = c.from ?? 0;
    const to = c.to ?? 0;
    return `Showing ${from}–${to} of ${c.total} customers`;
});

const liveRegionMessage = computed(() => {
    liveTick.value;
    return paginationRangeText.value || 'Customers list';
});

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

function onGlobalKeydown(e) {
    if (e.key !== '/' || e.ctrlKey || e.metaKey || e.altKey) {
        return;
    }
    const t = e.target;
    const tag = t?.tagName?.toLowerCase();
    if (tag === 'input' || tag === 'textarea' || tag === 'select' || t?.isContentEditable) {
        return;
    }
    e.preventDefault();
    searchInputRef.value?.focus?.();
}

function copyPhone(mobile, e) {
    e?.stopPropagation?.();
    const text = String(mobile || '').trim();
    if (!text || typeof navigator === 'undefined' || !navigator.clipboard) {
        return;
    }
    navigator.clipboard.writeText(text).catch(() => {});
}

function setDensity(next) {
    density.value = next;
    try {
        localStorage.setItem(DENSITY_KEY, next);
    } catch {
        //
    }
}

let removeStart;
let removeFinish;

onMounted(() => {
    try {
        const stored = localStorage.getItem(DENSITY_KEY);
        if (stored === 'compact' || stored === 'comfortable') {
            density.value = stored;
        }
    } catch {
        //
    }

    if (typeof document !== 'undefined') {
        const onStart = () => {
            isNavigating.value = true;
        };
        const onFinish = () => {
            isNavigating.value = false;
            liveTick.value += 1;
        };
        document.addEventListener('inertia:start', onStart);
        document.addEventListener('inertia:finish', onFinish);
        removeStart = () => document.removeEventListener('inertia:start', onStart);
        removeFinish = () => document.removeEventListener('inertia:finish', onFinish);
    }

    window.addEventListener('keydown', onGlobalKeydown);
});

onUnmounted(() => {
    window.removeEventListener('keydown', onGlobalKeydown);
    removeStart?.();
    removeFinish?.();
});

watch(
    () => [p.value.search, p.value.division, p.value.focus, p.value.sort, p.value.customers?.current_page],
    () => {
        liveTick.value += 1;
    },
    { deep: true },
);

const rowPadClass = computed(() =>
    density.value === 'compact' ? 'cd-pad-row-compact' : 'cd-pad-row-comfortable',
);
</script>

<template>
    <AppShell title="Customers">
        <div
            class="cd-directory-root mb-5 flex flex-col gap-3 min-[500px]:flex-row min-[500px]:items-start min-[500px]:justify-between"
            data-directory-page
        >
            <div>
                <p id="cd-search-hint" class="text-[13px] text-[var(--muted)]">
                    {{ p.directoryHeaderSubtitle || 'Directory' }}
                </p>
                <p class="mt-1 text-[11px] text-[var(--muted)] opacity-80">Press <kbd class="cd-kbd">/</kbd> to focus search</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <div
                    v-if="p.hasTable"
                    class="inline-flex rounded-lg border border-[var(--border)] bg-[var(--surface2)] p-0.5 text-[11px] font-semibold"
                    role="group"
                    aria-label="Table row density"
                >
                    <button
                        type="button"
                        class="rounded-md px-2.5 py-1.5 transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-[var(--accent)]"
                        :class="density === 'comfortable' ? 'bg-[var(--surface)] text-[var(--text)] shadow-sm' : 'text-[var(--muted)]'"
                        @click="setDensity('comfortable')"
                    >
                        Comfortable
                    </button>
                    <button
                        type="button"
                        class="rounded-md px-2.5 py-1.5 transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-[var(--accent)]"
                        :class="density === 'compact' ? 'bg-[var(--surface)] text-[var(--text)] shadow-sm' : 'text-[var(--muted)]'"
                        @click="setDensity('compact')"
                    >
                        Compact
                    </button>
                </div>
                <Link
                    v-if="p.showEmployeeAddCustomerButton && p.employeeCustomersCreateUrl"
                    :href="p.employeeCustomersCreateUrl"
                    class="shrink-0 rounded-lg bg-[var(--accent-secondary)] px-4 py-2 text-[13px] font-semibold text-[var(--bg)] transition-colors hover:bg-[var(--accent)] focus:outline-none focus-visible:ring-2 focus-visible:ring-[var(--accent)] focus-visible:ring-offset-2 focus-visible:ring-offset-[var(--bg)]"
                >
                    + Add customer
                </Link>
            </div>
        </div>

        <div
            class="sr-only"
            aria-live="polite"
            aria-atomic="true"
        >
            {{ liveRegionMessage }}
        </div>

        <div v-if="!p.hasTable" class="rounded-xl border border-[var(--border)] bg-[var(--surface)] p-6 text-sm text-amber-100" role="status">
            The <code class="rounded bg-black/20 px-1.5 py-0.5 text-[12px]">customers</code> table is missing. Import the legacy schema or run migrations.
        </div>

        <template v-else>
            <form :action="p.directoryIndexUrl" method="get" class="cd-filter-form mb-4 flex flex-col gap-3">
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
                            id="cd-search-q"
                            ref="searchInputRef"
                            type="search"
                            name="q"
                            :value="p.search || ''"
                            placeholder="Search name, phone, email…"
                            autocomplete="off"
                            aria-label="Search customers"
                            aria-describedby="cd-search-hint"
                            class="cd-search-input min-w-0 flex-1 rounded-lg border border-[var(--border)] bg-[var(--surface)] px-3.5 py-2 text-[13px] text-[var(--text)] placeholder:text-[var(--muted)] focus:border-[var(--accent)] focus:outline-none focus:ring-2 focus:ring-[var(--accent-bg)]"
                        />
                        <Link
                            v-if="(p.search || '').trim() !== ''"
                            :href="clearSearchOnlyHref"
                            class="shrink-0 rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2 text-[12px] font-semibold text-[var(--muted)] transition-colors hover:border-[var(--accent-border)] hover:text-[var(--accent)] focus:outline-none focus-visible:ring-2 focus-visible:ring-[var(--accent)]"
                            preserve-scroll
                        >
                            Clear
                        </Link>
                        <button
                            type="submit"
                            class="shrink-0 rounded-lg border border-[var(--border)] bg-transparent px-4 py-2 text-[13px] font-semibold text-[var(--text)] transition-colors hover:bg-[var(--surface2)] focus:outline-none focus-visible:ring-2 focus-visible:ring-[var(--accent)]"
                        >
                            Search
                        </button>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <Link
                        :href="(p.divChipUrls && p.divChipUrls['']) || p.directoryIndexUrl"
                        class="cd-chip rounded-full border px-3.5 py-1.5 text-[12px] font-semibold transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-[var(--accent)] focus-visible:ring-offset-2 focus-visible:ring-offset-[var(--bg)]"
                        :class="chipClasses('')"
                        :aria-current="chipAriaCurrent('')"
                    >
                        All
                    </Link>
                    <Link
                        v-for="code in divisionCodes"
                        :key="code"
                        :href="p.divChipUrls[code]"
                        class="cd-chip rounded-full border px-3.5 py-1.5 text-[12px] font-semibold transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-[var(--accent)] focus-visible:ring-offset-2 focus-visible:ring-offset-[var(--bg)]"
                        :class="chipClasses(code)"
                        :aria-current="chipAriaCurrent(code)"
                    >
                        {{ code }}
                    </Link>
                    <label class="sr-only" for="cd-sort">Sort list</label>
                    <select
                        id="cd-sort"
                        name="sort"
                        class="cd-sort-select ml-auto rounded-lg border border-[var(--border)] bg-[var(--surface)] px-3 py-2 pr-9 text-[13px] text-[var(--text)] focus:border-[var(--accent)] focus:outline-none focus:ring-2 focus:ring-[var(--accent-bg)]"
                        :value="p.sort || 'name'"
                        @change="($event.target).form.requestSubmit()"
                    >
                        <option value="name">Sort: {{ (p.sortLabels && p.sortLabels.name) || 'Name A–Z' }}</option>
                        <option value="jobs">Sort: {{ (p.sortLabels && p.sortLabels.jobs) || 'Most jobs' }}</option>
                        <option value="created">Sort: {{ (p.sortLabels && p.sortLabels.created) || 'Newest first' }}</option>
                    </select>
                </div>
                <p class="text-[11px] text-[var(--muted)]">Sorted by {{ sortedByLabel }}.</p>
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
                <Link
                    :href="p.directoryIndexUrl"
                    class="text-[12px] font-semibold text-[var(--accent)] underline-offset-2 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-[var(--accent)] focus-visible:ring-offset-2 focus-visible:ring-offset-[var(--bg)]"
                >
                    Clear all
                </Link>
            </div>

            <div class="mb-5 grid grid-cols-1 gap-3 sm:grid-cols-3">
                <Link
                    :href="(p.directoryStatUrls && p.directoryStatUrls.all) || p.directoryIndexUrl"
                    class="cd-stat-card relative block overflow-hidden rounded-[14px] border p-4 transition-all hover:-translate-y-0.5 hover:border-white/[0.12] focus:outline-none focus-visible:ring-2 focus-visible:ring-[var(--accent)] focus-visible:ring-offset-2 focus-visible:ring-offset-[var(--bg)]"
                    :class="
                        (p.focus || '') === ''
                            ? 'border-[var(--accent)] shadow-[0_0_0_1px_var(--accent-border)]'
                            : 'border-[var(--border)] bg-[var(--surface)]'
                    "
                    aria-label="Show full customer directory"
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
                    <div class="mt-1.5 text-[10px] font-medium text-[var(--accent)] underline-offset-2 opacity-90">Open full directory →</div>
                </Link>

                <Link
                    :href="(p.directoryStatUrls && p.directoryStatUrls.active) || p.directoryIndexUrl"
                    class="cd-stat-card relative block overflow-hidden rounded-[14px] border p-4 transition-all hover:-translate-y-0.5 hover:border-white/[0.12] focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 focus-visible:ring-offset-2 focus-visible:ring-offset-[var(--bg)]"
                    :class="
                        p.focus === 'active'
                            ? 'border-[var(--accent)] shadow-[0_0_0_1px_var(--accent-border)]'
                            : 'border-[var(--border)] bg-[var(--surface)]'
                    "
                    aria-label="Filter customers with active jobs"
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
                    <div class="mt-1.5 text-[10px] font-medium text-emerald-400 underline-offset-2 opacity-90">Apply filter →</div>
                </Link>

                <Link
                    :href="(p.directoryStatUrls && p.directoryStatUrls.new_month) || p.directoryIndexUrl"
                    class="cd-stat-card relative block overflow-hidden rounded-[14px] border p-4 transition-all hover:-translate-y-0.5 hover:border-white/[0.12] focus:outline-none focus-visible:ring-2 focus-visible:ring-amber-500 focus-visible:ring-offset-2 focus-visible:ring-offset-[var(--bg)]"
                    :class="
                        p.focus === 'new_month'
                            ? 'border-[var(--accent)] shadow-[0_0_0_1px_var(--accent-border)]'
                            : 'border-[var(--border)] bg-[var(--surface)]'
                    "
                    aria-label="Filter new customer activity this month"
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
                    <div class="mt-1.5 text-[10px] font-medium text-amber-500 underline-offset-2 opacity-90">Apply filter →</div>
                </Link>
            </div>

            <div class="cd-table-shell overflow-hidden rounded-[14px] border border-[var(--border)] bg-[var(--surface)] print:border-neutral-400">
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-[var(--border)] px-5 py-3.5">
                    <div>
                        <h2 class="text-[13px] font-semibold text-[var(--text)]">{{ p.directoryTableHeadline || 'All customers' }}</h2>
                        <p v-if="paginationRangeText" class="mt-0.5 text-[11px] text-[var(--muted)]">{{ paginationRangeText }}</p>
                    </div>
                    <Link
                        v-if="p.showDirectoryTableClear"
                        :href="p.directoryIndexUrl"
                        class="rounded-lg border border-[var(--border)] px-3.5 py-1.5 text-[12px] font-semibold text-[var(--text)] transition-colors hover:bg-[var(--surface2)] focus:outline-none focus-visible:ring-2 focus-visible:ring-[var(--accent)]"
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
                        <template v-if="p.showDirectoryTableClear">
                            <p class="mx-auto max-w-[340px] text-[15px] font-semibold text-[var(--text)]">No matches</p>
                            <p class="mx-auto mt-2 max-w-[340px] text-[13px] text-[var(--muted)]">
                                No customers match your current search or filters. Try clearing the search box or choosing a different overview card.
                            </p>
                            <div class="mt-5 flex flex-wrap justify-center gap-2">
                                <Link
                                    :href="clearSearchOnlyHref"
                                    v-if="(p.search || '').trim() !== ''"
                                    class="inline-flex rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-4 py-2 text-[13px] font-semibold text-[var(--text)] hover:border-[var(--accent-border)]"
                                    preserve-scroll
                                >
                                    Clear search only
                                </Link>
                                <Link
                                    :href="p.directoryIndexUrl"
                                    class="inline-flex rounded-lg bg-[var(--accent-secondary)] px-4 py-2 text-[13px] font-semibold text-[var(--bg)] hover:bg-[var(--accent)]"
                                >
                                    Clear all filters
                                </Link>
                            </div>
                        </template>
                        <template v-else>
                            <p class="mx-auto max-w-[320px] text-[15px] font-semibold text-[var(--text)]">No customers yet</p>
                            <p class="mx-auto mt-2 max-w-[320px] text-[13px] text-[var(--muted)]">When customers are added they will appear in this directory.</p>
                            <Link
                                v-if="p.showEmployeeEmptyStateAddCustomer && p.employeeCustomersCreateUrl"
                                :href="p.employeeCustomersCreateUrl"
                                class="mt-4 inline-flex rounded-lg bg-[var(--accent-secondary)] px-4 py-2 text-[13px] font-semibold text-[var(--bg)] hover:bg-[var(--accent)]"
                            >
                                + Add customer
                            </Link>
                        </template>
                    </div>
                </template>

                <div v-else class="relative">
                    <div
                        v-if="isNavigating"
                        class="cd-loading-overlay absolute inset-0 z-20 flex items-start justify-center bg-[var(--bg)]/40 pt-16 backdrop-blur-[1px] motion-reduce:backdrop-blur-none"
                        aria-hidden="true"
                    >
                        <div class="flex items-center gap-2 rounded-lg border border-[var(--border)] bg-[var(--surface)] px-4 py-2 text-[12px] font-semibold text-[var(--muted)] shadow-lg motion-reduce:animate-none">
                            <span class="cd-spinner h-4 w-4 rounded-full border-2 border-[var(--border)] border-t-[var(--accent)] motion-reduce:animate-none" />
                            Updating…
                        </div>
                    </div>

                    <!-- Desktop table -->
                    <div class="cd-table-scroll hidden max-h-[min(65vh,720px)] overflow-auto md:block">
                        <table class="w-full border-collapse text-left text-[13px]">
                            <caption class="sr-only">
                                Customer directory, sorted by {{ sortedByLabel }}. {{ paginationRangeText }}
                            </caption>
                            <thead class="cd-thead sticky top-0 z-10 border-b border-[var(--border)] bg-[var(--surface2)] text-[11px] font-bold uppercase tracking-wider text-[var(--muted)] shadow-sm backdrop-blur-sm motion-reduce:backdrop-blur-none">
                                <tr>
                                    <th scope="col" class="px-4 py-3">Customer</th>
                                    <th scope="col" class="px-4 py-3">Phone</th>
                                    <th scope="col" class="px-4 py-3">Division</th>
                                    <th scope="col" class="px-4 py-3">Jobs</th>
                                    <th scope="col" class="px-4 py-3">Last job</th>
                                    <th scope="col" class="px-4 py-3">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="(row, rowIdx) in tableRows"
                                    :key="row.id"
                                    class="cd-row cursor-pointer border-b border-[var(--border)] transition-colors last:border-0 hover:bg-white/[0.06] motion-reduce:transition-none focus-within:bg-white/[0.04] focus:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-[var(--accent)]"
                                    :class="rowIdx % 2 === 1 ? 'cd-row-alt' : ''"
                                    :tabindex="0"
                                    role="button"
                                    :aria-label="'Open customer ' + row.name"
                                    @click="onRowNavigate($event, row.row_nav_url)"
                                    @keydown="onRowKeydown($event, row.row_nav_url)"
                                >
                                    <td class="px-4 align-middle" :class="rowPadClass">
                                        <div class="max-w-[220px] truncate font-bold text-[var(--text)] md:max-w-[260px]" :title="row.name">{{ row.name }}</div>
                                        <div v-if="row.email" class="mt-0.5 truncate text-[12px] text-[var(--muted)]" :title="row.email">{{ row.email }}</div>
                                        <div v-if="row.area" class="mt-0.5 truncate text-[12px] text-[var(--muted)]" :title="row.area">{{ row.area }}</div>
                                    </td>
                                    <td class="px-4 align-middle" :class="rowPadClass">
                                        <template v-if="row.tel_href">
                                            <div class="flex flex-wrap items-center gap-1.5">
                                                <a
                                                    :href="row.tel_href"
                                                    class="text-[var(--text)] no-underline hover:underline"
                                                    data-stop-row-nav
                                                    @click.stop
                                                >
                                                    {{ row.mobile }}
                                                </a>
                                                <button
                                                    type="button"
                                                    class="rounded border border-[var(--border)] bg-[var(--surface2)] px-1.5 py-0.5 text-[10px] font-semibold text-[var(--muted)] hover:border-[var(--accent-border)] hover:text-[var(--accent)] focus:outline-none focus-visible:ring-2 focus-visible:ring-[var(--accent)]"
                                                    data-stop-row-nav
                                                    title="Copy phone number"
                                                    @click="copyPhone(row.mobile, $event)"
                                                >
                                                    Copy
                                                </button>
                                            </div>
                                            <div v-if="row.mobile2" class="mt-0.5 text-[12px] text-[var(--muted)]">{{ row.mobile2 }}</div>
                                        </template>
                                        <span v-else class="text-[var(--muted)]">—</span>
                                    </td>
                                    <td class="px-4 align-middle" :class="rowPadClass">
                                        <span
                                            v-if="row.div_pill_style && row.div_code"
                                            class="inline-block rounded-full border px-2 py-0.5 text-[11px] font-semibold tracking-wide"
                                            :style="row.div_pill_style"
                                        >
                                            {{ row.div_code }}
                                        </span>
                                        <span v-else class="text-[12px] text-[var(--muted)]">—</span>
                                    </td>
                                    <td class="px-4 align-middle" :class="rowPadClass">
                                        <span
                                            class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-[12px] font-semibold"
                                            :class="
                                                row.has_active
                                                    ? 'bg-[var(--accent-bg)] text-[var(--accent)] ring-1 ring-[var(--accent-border)]'
                                                    : 'bg-[var(--surface2)] text-[var(--muted)]'
                                            "
                                        >
                                            <span
                                                v-if="row.has_active"
                                                class="motion-safe:animate-pulse h-2 w-2 shrink-0 rounded-full bg-[var(--accent)] motion-reduce:animate-none"
                                                aria-hidden="true"
                                            />
                                            <span class="cd-sr-only-if-needed">{{ row.has_active ? 'Has active jobs. ' : '' }}</span>
                                            {{ row.job_count }} job{{ row.job_plural ? 's' : '' }}
                                            <template v-if="row.has_active">&nbsp;({{ row.active_jobs }} active)</template>
                                        </span>
                                    </td>
                                    <td class="px-4 align-middle text-[12px] text-[var(--muted)]" :class="rowPadClass">{{ row.last_job_label }}</td>
                                    <td class="px-4 align-middle" :class="rowPadClass">
                                        <div class="flex flex-wrap gap-1.5">
                                            <Link
                                                v-if="row.view_url"
                                                :href="row.view_url"
                                                class="cd-btn-view min-h-[36px] min-w-[36px] rounded-md border border-[var(--accent-border)] bg-[var(--accent-bg)] px-3 py-1.5 text-[12px] font-semibold text-[var(--accent)] transition-colors hover:brightness-110 focus:outline-none focus-visible:ring-2 focus-visible:ring-[var(--accent)]"
                                                data-stop-row-nav
                                                @click.stop
                                            >
                                                View
                                            </Link>
                                            <a
                                                v-if="row.wa_path"
                                                :href="'https://wa.me/' + row.wa_path"
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                class="cd-btn-wa min-h-[36px] min-w-[36px] rounded-md border border-[rgba(37,211,102,0.35)] bg-[rgba(37,211,102,0.12)] px-3 py-1.5 text-[12px] font-semibold text-[#25D366] transition-colors hover:bg-[rgba(37,211,102,0.22)] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#25D366]"
                                                data-stop-row-nav
                                                :aria-label="'WhatsApp ' + row.name"
                                                @click.stop
                                            >
                                                WA
                                            </a>
                                            <span
                                                v-else
                                                class="min-h-[36px] cursor-not-allowed rounded-md border border-[var(--border)] px-3 py-1.5 text-[12px] font-semibold text-[var(--muted)] opacity-40"
                                                aria-disabled="true"
                                            >
                                                WA
                                            </span>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <!-- Mobile cards -->
                    <div class="divide-y divide-[var(--border)] md:hidden">
                        <div
                            v-for="row in tableRows"
                            :key="'m-' + row.id"
                            class="cd-mobile-card px-4 py-4 transition-colors hover:bg-white/[0.04]"
                            :tabindex="0"
                            role="button"
                            :aria-label="'Open customer ' + row.name"
                            @click="onRowNavigate($event, row.row_nav_url)"
                            @keydown="onRowKeydown($event, row.row_nav_url)"
                        >
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0 flex-1">
                                    <div class="font-bold text-[var(--text)]" :title="row.name">{{ row.name }}</div>
                                    <div v-if="row.email" class="mt-0.5 truncate text-[12px] text-[var(--muted)]">{{ row.email }}</div>
                                    <div class="mt-2 flex flex-wrap items-center gap-2 text-[11px] text-[var(--muted)]">
                                        <span
                                            v-if="row.div_pill_style && row.div_code"
                                            class="inline-block rounded-full border px-2 py-0.5 font-semibold"
                                            :style="row.div_pill_style"
                                        >
                                            {{ row.div_code }}
                                        </span>
                                        <span>{{ row.job_count }} job{{ row.job_plural ? 's' : '' }}</span>
                                        <span v-if="row.has_active" class="font-semibold text-[var(--accent)]">{{ row.active_jobs }} active</span>
                                        <span>Last: {{ row.last_job_label }}</span>
                                    </div>
                                </div>
                                <div class="flex shrink-0 flex-col gap-1.5" @click.stop>
                                    <Link
                                        v-if="row.view_url"
                                        :href="row.view_url"
                                        class="rounded-md border border-[var(--accent-border)] bg-[var(--accent-bg)] px-3 py-1.5 text-center text-[12px] font-semibold text-[var(--accent)]"
                                        data-stop-row-nav
                                    >
                                        View
                                    </Link>
                                    <a
                                        v-if="row.wa_path"
                                        :href="'https://wa.me/' + row.wa_path"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="rounded-md border border-[rgba(37,211,102,0.35)] bg-[rgba(37,211,102,0.12)] px-3 py-1.5 text-center text-[12px] font-semibold text-[#25D366]"
                                        data-stop-row-nav
                                        :aria-label="'WhatsApp ' + row.name"
                                    >
                                        WA
                                    </a>
                                </div>
                            </div>
                            <div v-if="row.tel_href" class="mt-3 flex flex-wrap items-center gap-2 border-t border-[var(--border)] pt-3">
                                <a :href="row.tel_href" class="text-[13px] font-semibold text-[var(--text)]" data-stop-row-nav @click.stop>{{ row.mobile }}</a>
                                <button
                                    type="button"
                                    class="rounded border border-[var(--border)] px-2 py-0.5 text-[11px] font-semibold text-[var(--muted)]"
                                    data-stop-row-nav
                                    @click="copyPhone(row.mobile, $event)"
                                >
                                    Copy
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <div
                    v-if="p.customers?.last_page > 1"
                    class="flex flex-wrap items-center justify-between gap-2 border-t border-[var(--border)] px-5 py-4"
                >
                    <div class="text-[12px] text-[var(--muted)]">
                        <span class="font-medium text-[var(--text)]">{{ paginationRangeText }}</span>
                        <span class="mx-1 text-[var(--muted)]">·</span>
                        Page {{ p.customers.current_page }} of {{ p.customers.last_page }}
                    </div>
                    <nav class="flex flex-wrap gap-1.5 text-[12px]" aria-label="Pagination">
                        <template v-for="l in p.customers.links" :key="String(l.label) + (l.url || 'x')">
                            <Link
                                v-if="l.url"
                                :href="l.url"
                                class="rounded-lg border border-[var(--border)] px-2.5 py-1.5 transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-[var(--accent)]"
                                :class="{ 'bg-[var(--accent-bg)] font-semibold text-[var(--accent)]': l.active }"
                                preserve-scroll
                            >
                                {{ paginationLabel(l.label) }}
                            </Link>
                            <span
                                v-else
                                class="rounded-lg border border-[var(--border)] px-2.5 py-1.5 text-[var(--muted)] opacity-45"
                                aria-disabled="true"
                            >
                                {{ paginationLabel(l.label) }}
                            </span>
                        </template>
                    </nav>
                </div>
            </div>
        </template>
    </AppShell>
</template>

<style scoped>
.cd-kbd {
    display: inline-block;
    min-width: 1.25rem;
    padding: 0.1rem 0.35rem;
    border-radius: 4px;
    border: 1px solid var(--border);
    font-size: 10px;
    font-family: inherit;
    background: var(--surface2);
}

.cd-sort-select {
    appearance: none;
    background-image: linear-gradient(45deg, transparent 50%, var(--muted) 50%),
        linear-gradient(135deg, var(--muted) 50%, transparent 50%);
    background-position:
        calc(100% - 14px) calc(50% + 3px),
        calc(100% - 9px) calc(50% + 3px);
    background-size:
        5px 5px,
        5px 5px;
    background-repeat: no-repeat;
}

.cd-row-alt {
    background: color-mix(in srgb, var(--surface2) 35%, transparent);
}

.cd-pad-row-comfortable td {
    padding-top: 0.875rem;
    padding-bottom: 0.875rem;
}

.cd-pad-row-compact td {
    padding-top: 0.45rem;
    padding-bottom: 0.45rem;
}

.cd-spinner {
    animation: cd-spin 0.7s linear infinite;
}

@keyframes cd-spin {
    to {
        transform: rotate(360deg);
    }
}

.cd-sr-only-if-needed {
    position: absolute;
    width: 1px;
    height: 1px;
    padding: 0;
    margin: -1px;
    overflow: hidden;
    clip: rect(0, 0, 0, 0);
    white-space: nowrap;
    border: 0;
}

@media (prefers-reduced-motion: reduce) {
    .cd-spinner {
        animation: none;
        border-top-color: var(--muted);
    }

    .cd-stat-card {
        transition: none;
    }

    .cd-stat-card:hover {
        transform: none;
    }
}

@media print {
    .cd-filter-form,
    .cd-loading-overlay,
    .cd-directory-root .inline-flex.rounded-lg.border {
        display: none !important;
    }

    .cd-table-scroll {
        display: block !important;
        max-height: none !important;
        overflow: visible !important;
    }

    .cd-mobile-card {
        display: none !important;
    }

    .cd-thead {
        position: static !important;
    }
}
</style>
