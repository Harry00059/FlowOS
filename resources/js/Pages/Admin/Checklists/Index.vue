<script setup>
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import AppShell from '../../../Layouts/AppShell.vue';

const page = usePage();
const p = computed(() => page.props);

const breadcrumbs = computed(() => [
    { label: 'Dashboard', href: p.value.flowos?.homeUrl || '/admin' },
    { label: 'Job checklists' },
]);

function buildTemplateForm() {
    const e = p.value.edit;
    const divs = p.value.divisions || [];
    if (e) {
        return {
            form_action: 'save',
            id: e.id,
            division_id: String(e.division_id),
            service_type: e.service_type,
            title: e.title,
            items_text: e.items_text,
            is_active: e.is_active,
        };
    }

    return {
        form_action: 'save',
        id: 0,
        division_id: divs[0] ? String(divs[0].id) : '',
        service_type: '',
        title: '',
        items_text: '',
        is_active: true,
    };
}

const tplForm = useForm(buildTemplateForm());

watch(
    () => page.url,
    () => {
        tplForm.defaults(buildTemplateForm());
        tplForm.reset();
    },
    { immediate: true },
);

const lineCount = computed(() => {
    const lines = String(tplForm.items_text || '')
        .split(/\r?\n/)
        .map((l) => l.trim())
        .filter(Boolean);

    return lines.length;
});

const lineCountLabel = computed(() => `${lineCount.value} task${lineCount.value !== 1 ? 's' : ''}`);

const filterQLocal = ref('');
const filterDivLocal = ref('');
const filterStatusLocal = ref('all');

watch(
    () => p.value.filterQ,
    (v) => {
        filterQLocal.value = v || '';
    },
    { immediate: true },
);
watch(
    () => p.value.filterDivision,
    (v) => {
        filterDivLocal.value = v || '';
    },
    { immediate: true },
);
watch(
    () => p.value.filterStatus,
    (v) => {
        filterStatusLocal.value = v || 'all';
    },
    { immediate: true },
);

function applyFilters() {
    const path = p.value.checklistsIndexPath || '/admin/checklists';
    const params = {};
    if (filterQLocal.value.trim()) {
        params.q = filterQLocal.value.trim();
    }
    if (filterDivLocal.value) {
        params.division = filterDivLocal.value;
    }
    if (filterStatusLocal.value && filterStatusLocal.value !== 'all') {
        params.status = filterStatusLocal.value;
    }
    router.get(path, params, { preserveScroll: true, replace: true });
}

function clearFilters() {
    router.get(p.value.checklistsIndexPath || '/admin/checklists', {}, { preserveScroll: true, replace: true });
}

function editHref(id) {
    const path = p.value.checklistsIndexPath || '/admin/checklists';
    const params = new URLSearchParams();
    if (p.value.filterQ) {
        params.set('q', p.value.filterQ);
    }
    if (p.value.filterDivision) {
        params.set('division', p.value.filterDivision);
    }
    if (p.value.filterStatus && p.value.filterStatus !== 'all') {
        params.set('status', p.value.filterStatus);
    }
    params.set('edit', String(id));
    const qs = params.toString();

    return qs ? `${path}?${qs}` : `${path}?edit=${id}`;
}

function cancelEditHref() {
    const path = p.value.checklistsIndexPath || '/admin/checklists';
    const params = new URLSearchParams();
    if (p.value.filterQ) {
        params.set('q', p.value.filterQ);
    }
    if (p.value.filterDivision) {
        params.set('division', p.value.filterDivision);
    }
    if (p.value.filterStatus && p.value.filterStatus !== 'all') {
        params.set('status', p.value.filterStatus);
    }
    const qs = params.toString();

    return qs ? `${path}?${qs}` : path;
}

function divChipStyle(code) {
    const map = {
        GC: { bg: 'rgba(255,238,50,0.14)', fg: '#FFEE32', bd: 'rgba(255,238,50,0.35)' },
        CP: { bg: 'rgba(124,58,237,0.14)', fg: '#a78bfa', bd: 'rgba(124,58,237,0.4)' },
        DC: { bg: 'rgba(5,150,105,0.14)', fg: '#34d399', bd: 'rgba(5,150,105,0.35)' },
        AU: { bg: 'rgba(217,119,6,0.14)', fg: '#fbbf24', bd: 'rgba(217,119,6,0.4)' },
    };

    return map[code] || { bg: 'rgba(148,163,184,0.12)', fg: 'var(--text)', bd: 'var(--border)' };
}

function submitTemplate() {
    tplForm.transform((data) => ({
        ...data,
        id: Number(data.id) || 0,
        division_id: Number(data.division_id),
        is_active: data.is_active ? 1 : 0,
    }));
    tplForm.post(p.value.storeUrl, { preserveScroll: true });
}

function duplicateTemplate(t) {
    if (!confirm('Duplicate this template? The copy starts inactive.')) {
        return;
    }
    router.post(p.value.duplicateUrl, {
        id: t.id,
        ret_q: p.value.filterQ || '',
        ret_division: p.value.filterDivision || '',
        ret_status: p.value.filterStatus || 'all',
    });
}
</script>

<template>
    <AppShell title="Job checklists" :breadcrumbs="breadcrumbs">
        <div class="cl-admin-page inv-list-page inv-shell-body">
            <div class="mb-6">
                <h2 class="text-2xl font-bold tracking-tight text-[var(--text)]">Job checklist templates</h2>
                <p class="mt-1 text-sm text-[var(--muted)]">
                    <template v-if="p.hasTable">
                        FlowChat field checklists, matched by division and service type.
                        <template v-if="p.filterActive">
                            Showing <strong>{{ p.filteredCount }}</strong> of <strong>{{ p.templatesTotal }}</strong> templates.
                        </template>
                        <template v-else>
                            <strong>{{ p.templatesTotal }}</strong> template{{ p.templatesTotal !== 1 ? 's' : '' }} total.
                        </template>
                    </template>
                    <template v-else> Configure templates after migrations are applied. </template>
                </p>
            </div>

            <template v-if="!p.hasTable">
                <div class="data-surface rounded-[var(--radius-lg)] p-4 text-[0.8125rem] leading-relaxed text-amber-100" role="status">
                    The <code class="rounded bg-black/20 px-1.5">job_checklist_templates</code> table is missing. Run
                    <code class="rounded bg-black/15 px-1.5">php artisan migrate</code> (or apply your legacy migration).
                </div>
            </template>

            <template v-else>
                <div class="cl-stat-grid mb-6 grid gap-3 sm:grid-cols-3">
                    <div class="inv-stat-card inv-stat-card--s1 data-surface rounded-xl p-4">
                        <div class="text-2xl font-extrabold tracking-tight text-[var(--text)]">{{ p.tplCount }}</div>
                        <div class="mt-1 text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Templates</div>
                    </div>
                    <div class="inv-stat-card inv-stat-card--s2 data-surface rounded-xl p-4">
                        <div class="text-2xl font-extrabold tracking-tight text-[var(--text)]">{{ p.activeTpl }}</div>
                        <div class="mt-1 text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Active</div>
                    </div>
                    <div class="inv-stat-card inv-stat-card--s3 data-surface rounded-xl p-4">
                        <div class="text-2xl font-extrabold tracking-tight text-[var(--text)]">{{ p.inactiveTpl }}</div>
                        <div class="mt-1 text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Inactive</div>
                    </div>
                </div>

                <div class="data-surface mb-6 overflow-hidden rounded-[var(--radius-lg)]">
                    <div class="cl-card-header flex gap-4 border-b border-[var(--border)] px-6 py-5">
                        <div
                            class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl border border-[var(--border)] bg-[var(--surface2)] text-[var(--accent)]"
                        >
                            <svg v-if="p.isEditing" class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"
                                />
                            </svg>
                            <svg v-else class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4" />
                            </svg>
                        </div>
                        <div>
                            <p class="text-[10px] font-bold uppercase tracking-wider text-[var(--muted)]">Template</p>
                            <h3 class="text-lg font-bold text-[var(--text)]">{{ p.isEditing ? 'Edit template' : 'New template' }}</h3>
                            <p class="mt-1 text-[13px] text-[var(--muted)]">
                                Service type must match
                                <code class="rounded bg-black/15 px-1.5 py-0.5 font-mono text-[0.7rem]">jobs.service_type</code>
                                exactly so new jobs receive this checklist automatically.
                            </p>
                        </div>
                    </div>

                    <div class="px-6 py-6">
                        <template v-if="!p.divisions?.length">
                            <div class="rounded-xl border border-dashed border-[var(--border)] bg-[var(--surface2)]/40 px-4 py-8 text-center text-sm text-[var(--muted)]">
                                <strong class="mb-1 block text-[var(--text)]">No active divisions</strong>
                                Add divisions first, then return here to create checklist templates.
                            </div>
                        </template>
                        <form v-else class="space-y-6" @submit.prevent="submitTemplate">
                            <div class="grid grid-cols-1 gap-5 md:grid-cols-2">
                                <div class="flex flex-col gap-1.5">
                                    <label class="text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Division *</label>
                                    <select
                                        v-model="tplForm.division_id"
                                        required
                                        class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)]"
                                    >
                                        <option v-for="d in p.divisions" :key="d.id" :value="String(d.id)">{{ d.short_code }} — {{ d.name }}</option>
                                    </select>
                                    <p v-if="tplForm.errors.division_id" class="text-[12px] text-red-300">{{ tplForm.errors.division_id }}</p>
                                </div>
                                <div class="flex flex-col gap-1.5">
                                    <label class="text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Service type *</label>
                                    <input
                                        v-model="tplForm.service_type"
                                        type="text"
                                        required
                                        class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px]"
                                        placeholder="e.g. CCTV Installation"
                                        autocomplete="off"
                                    />
                                    <p v-if="tplForm.errors.service_type" class="text-[12px] text-red-300">{{ tplForm.errors.service_type }}</p>
                                </div>
                                <div class="md:col-span-2 flex flex-col gap-1.5">
                                    <label class="text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Title *</label>
                                    <input
                                        v-model="tplForm.title"
                                        type="text"
                                        required
                                        class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px]"
                                        placeholder="Shown in FlowChat header"
                                    />
                                    <p v-if="tplForm.errors.title" class="text-[12px] text-red-300">{{ tplForm.errors.title }}</p>
                                </div>
                                <div class="md:col-span-2 flex flex-col gap-1.5">
                                    <label class="text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Checklist lines *</label>
                                    <textarea
                                        id="cl_items"
                                        v-model="tplForm.items_text"
                                        required
                                        rows="10"
                                        class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 font-mono text-[12px] leading-relaxed text-[var(--text)]"
                                        placeholder="One task per line"
                                    />
                                    <p class="mt-2 flex flex-wrap items-baseline gap-x-2 gap-y-1 text-[12px] text-[var(--muted)]" aria-live="polite">
                                        <span class="font-semibold text-[var(--text)]">{{ lineCountLabel }}</span>
                                        <span class="text-[var(--border)]" aria-hidden="true">·</span>
                                        <span>One line per task.</span>
                                    </p>
                                    <p v-if="tplForm.errors.items_text" class="text-[12px] text-red-300">{{ tplForm.errors.items_text }}</p>
                                </div>
                            </div>

                            <div class="flex flex-wrap items-center justify-between gap-4 rounded-xl border border-[var(--border)] bg-[var(--surface2)]/50 px-4 py-3">
                                <div>
                                    <span class="block text-sm font-semibold text-[var(--text)]">Active template</span>
                                    <span class="text-[12px] text-[var(--muted)]">When off, this template is not applied to new jobs.</span>
                                </div>
                                <label class="inline-flex cursor-pointer items-center gap-2">
                                    <input v-model="tplForm.is_active" type="checkbox" class="h-4 w-4 rounded border-[var(--border)]" />
                                    <span class="text-sm text-[var(--text)]">Active</span>
                                </label>
                            </div>

                            <div class="flex flex-wrap gap-3">
                                <button
                                    type="submit"
                                    class="rounded-xl bg-[var(--accent)] px-5 py-2.5 text-[13px] font-bold text-[var(--on-accent)] disabled:opacity-50"
                                    :disabled="tplForm.processing"
                                >
                                    {{ p.isEditing ? 'Save changes' : 'Save template' }}
                                </button>
                                <Link
                                    v-if="p.isEditing"
                                    :href="cancelEditHref()"
                                    class="inline-flex items-center rounded-xl border border-[var(--border)] px-5 py-2.5 text-[13px] font-semibold text-[var(--text)]"
                                >
                                    Cancel
                                </Link>
                            </div>
                        </form>
                    </div>
                </div>

                <div class="flowos-data-table data-surface overflow-hidden rounded-[var(--radius-lg)]">
                    <div class="flowos-data-table__toolbar flex flex-col gap-4 border-b border-[var(--border)] p-4 sm:flex-row sm:items-end sm:justify-between">
                        <div>
                            <p class="text-[10px] font-bold uppercase tracking-wider text-[var(--muted)]">Library</p>
                            <h3 class="text-lg font-bold text-[var(--text)]">All templates</h3>
                        </div>
                        <form class="flex w-full min-w-0 flex-col flex-wrap gap-3 sm:flex-row sm:items-end" @submit.prevent="applyFilters">
                            <div class="min-w-0 flex-1">
                                <label class="mb-1 block text-[11px] font-semibold text-[var(--muted)]" for="cl_filter_q">Search</label>
                                <input
                                    id="cl_filter_q"
                                    v-model="filterQLocal"
                                    type="search"
                                    class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2 text-[13px]"
                                    placeholder="Title, service type, division code…"
                                    autocomplete="off"
                                />
                            </div>
                            <div>
                                <label class="mb-1 block text-[11px] font-semibold text-[var(--muted)]" for="cl_filter_div">Division</label>
                                <select id="cl_filter_div" v-model="filterDivLocal" class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2 text-[13px] sm:w-40">
                                    <option value="">All divisions</option>
                                    <option v-for="d in p.divisions" :key="'f-' + d.id" :value="String(d.id)">{{ d.short_code }}</option>
                                </select>
                            </div>
                            <div>
                                <label class="mb-1 block text-[11px] font-semibold text-[var(--muted)]" for="cl_filter_status">Status</label>
                                <select id="cl_filter_status" v-model="filterStatusLocal" class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2 text-[13px] sm:w-36">
                                    <option value="all">All</option>
                                    <option value="active">Active</option>
                                    <option value="inactive">Inactive</option>
                                </select>
                            </div>
                            <div class="flex gap-2">
                                <button type="submit" class="rounded-lg bg-[var(--accent)] px-4 py-2 text-[13px] font-bold text-[var(--on-accent)]">Apply</button>
                                <button v-if="p.filterActive" type="button" class="rounded-lg border border-[var(--border)] px-4 py-2 text-[13px]" @click="clearFilters">
                                    Clear
                                </button>
                            </div>
                        </form>
                    </div>

                    <template v-if="!p.templates?.length">
                        <div class="px-4 py-12 text-center text-[var(--muted)]">
                            <template v-if="p.templatesTotal === 0">
                                <strong class="mb-2 block text-[var(--text)]">No templates yet</strong>
                                <p class="mx-auto max-w-md text-[0.8125rem]">Create a template in the section above.</p>
                            </template>
                            <template v-else>
                                <strong class="mb-2 block text-[var(--text)]">No matching templates</strong>
                                <p class="mx-auto max-w-md text-[0.8125rem]">Adjust search or filters.</p>
                                <button type="button" class="mt-5 rounded-lg border border-[var(--border)] px-4 py-2 text-[13px]" @click="clearFilters">Clear filters</button>
                            </template>
                        </div>
                    </template>
                    <div v-else class="flowos-data-table__scroll overflow-x-auto">
                        <table class="min-w-[920px] w-full border-collapse">
                            <thead>
                                <tr class="border-b border-[var(--border)] bg-[var(--surface2)] text-left text-[10px] font-bold uppercase tracking-wider text-[var(--muted)]">
                                    <th class="px-4 py-2.5">Division</th>
                                    <th class="px-4 py-2.5">Service type</th>
                                    <th class="px-4 py-2.5">Title</th>
                                    <th class="px-4 py-2.5">Items</th>
                                    <th class="px-4 py-2.5">Status</th>
                                    <th class="px-4 py-2.5 text-right">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="t in p.templates" :key="t.id" class="border-b border-[var(--border)]/50">
                                    <td class="px-4 py-3">
                                        <span
                                            class="cl-div-chip inline-flex rounded-md border px-2 py-0.5 text-[11px] font-bold"
                                            :style="{
                                                background: divChipStyle(t.div_code).bg,
                                                color: divChipStyle(t.div_code).fg,
                                                borderColor: divChipStyle(t.div_code).bd,
                                            }"
                                        >
                                            {{ t.div_code }}
                                        </span>
                                    </td>
                                    <td class="px-4 py-3 text-[0.8125rem] text-[var(--text)]">{{ t.service_type }}</td>
                                    <td class="max-w-[220px] px-4 py-3 text-[0.8125rem] text-[var(--text)] sm:max-w-xs">
                                        <span class="line-clamp-2" :title="t.title">{{ t.title }}</span>
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3">
                                        <span class="inline-flex rounded-md border border-[var(--border)] bg-[var(--surface2)] px-2 py-0.5 font-mono text-[11px] font-bold text-[var(--muted)]">
                                            {{ Number(t.item_count || 0) }}
                                        </span>
                                    </td>
                                    <td class="px-4 py-3">
                                        <span
                                            v-if="t.is_active"
                                            class="inline-flex rounded-full border border-emerald-500/35 bg-emerald-500/15 px-2.5 py-0.5 text-[11px] font-bold text-emerald-300"
                                        >
                                            Active
                                        </span>
                                        <span
                                            v-else
                                            class="inline-flex rounded-full border border-[var(--border)] bg-[var(--surface2)] px-2.5 py-0.5 text-[11px] font-bold text-[var(--muted)]"
                                        >
                                            Inactive
                                        </span>
                                    </td>
                                    <td class="px-4 py-3 text-right">
                                        <div class="flex flex-wrap items-center justify-end gap-1">
                                            <Link :href="editHref(t.id)" class="text-[13px] font-semibold text-[var(--accent)] hover:underline"> Edit </Link>
                                            <span class="px-0.5 text-[var(--border)]" aria-hidden="true">·</span>
                                            <button type="button" class="text-[13px] font-medium text-[var(--muted)] hover:text-[var(--text)]" @click="duplicateTemplate(t)">
                                                Duplicate
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </template>
        </div>
    </AppShell>
</template>
