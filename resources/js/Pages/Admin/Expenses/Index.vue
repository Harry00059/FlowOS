<script setup>
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppShell from '../../../Layouts/AppShell.vue';

const page = usePage();
const p = computed(() => page.props);

const breadcrumbs = computed(() => [
    { label: 'Dashboard', href: p.value.flowos?.homeUrl || '/admin' },
    { label: 'Expenses' },
]);

function formatInr(n) {
    const v = Number(n) || 0;

    return `₹${v.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
}

function formatRowDate(iso) {
    if (!iso) {
        return '—';
    }
    try {
        return new Date(iso).toLocaleDateString(undefined, { day: '2-digit', month: 'short', year: 'numeric' });
    } catch {
        return '—';
    }
}

function typeMeta(type) {
    const icons = p.value.expenseTypeIcons || {};
    const key = type && icons[type] ? type : 'Other';

    return icons[key] || icons.Other || { icon: '📋', tw: 'border-gray-600 bg-gray-800 text-gray-400' };
}

function tabUrl(tab) {
    const path = p.value.expensesIndexPath || '/admin/expenses';
    const qs = new URLSearchParams({ month: p.value.filterMonth || '', tab }).toString();

    return `${path}?${qs}`;
}

function jobSearchUrl(jobNumber) {
    const path = p.value.jobsIndexPath || '/admin/jobs';
    const q = jobNumber || '';

    return `${path}?${new URLSearchParams({ q }).toString()}`;
}

function billHref(je) {
    const billPath = je.bill_path;
    if (!billPath) {
        return null;
    }
    const s = String(billPath);
    if (s.startsWith('http')) {
        return s;
    }

    return `${window.location.origin}/${s.replace(/^\//, '')}`;
}

function jobItemLabel(je) {
    return je.actual_item_name || je.vendor_name_on_bill || '—';
}

function infraCategoryLabel(row) {
    const sub = row.sub_category ? ` / ${row.sub_category}` : '';

    return `${row.category || ''}${sub}`;
}

const infraForm = useForm({
    category: (p.value.infraCategories && p.value.infraCategories[0]) || 'Rent',
    sub_category: '',
    description: '',
    amount: '',
    expense_date: p.value.defaultExpenseDate || '',
    division_id: '',
});

function submitInfra() {
    infraForm.post(p.value.infraStoreUrl, {
        preserveScroll: true,
        transform: (data) => ({
            ...data,
            division_id: data.division_id === '' || data.division_id === null ? null : data.division_id,
        }),
        onSuccess: () => {
            infraForm.reset(
                'sub_category',
                'description',
                'amount',
                'division_id',
            );
            infraForm.category = (p.value.infraCategories && p.value.infraCategories[0]) || 'Rent';
            infraForm.expense_date = page.props.defaultExpenseDate || '';
        },
    });
}

function onMonthInput(e) {
    const v = e.target.value;
    if (!v) {
        return;
    }
    const path = p.value.expensesIndexPath || '/admin/expenses';
    router.get(path, { month: v, tab: p.value.filterTab || 'employee' }, { preserveScroll: true, replace: true });
}
</script>

<template>
    <AppShell title="Expenses" :breadcrumbs="breadcrumbs">
        <div class="admin-page-standard admin-page-stack admin-expenses-page [&_input]:font-[inherit] [&_select]:font-[inherit]">
            <div class="mb-6">
                <h2 class="text-2xl font-bold tracking-tight text-[var(--text)]">Expenses</h2>
                <p class="mt-1 text-sm text-[var(--muted)]">{{ p.monthLabel }} · Total {{ formatInr(p.grandTotal) }}</p>
            </div>

            <div class="admin-expenses-summary">
                <div
                    class="relative overflow-hidden rounded-[var(--radius,12px)] border border-[var(--border)] bg-[var(--surface)] p-4 before:absolute before:inset-x-0 before:top-0 before:h-[3px] before:bg-gradient-to-r before:from-amber-500 before:to-orange-600"
                >
                    <div class="text-2xl font-extrabold text-[var(--text)]">{{ formatInr(p.empTotal) }}</div>
                    <div class="mt-1 text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Employee expenses</div>
                </div>
                <div
                    class="relative overflow-hidden rounded-[var(--radius,12px)] border border-[var(--border)] bg-[var(--surface)] p-4 before:absolute before:inset-x-0 before:top-0 before:h-[3px] before:bg-gradient-to-r before:from-violet-600 before:to-pink-600"
                >
                    <div class="text-2xl font-extrabold text-[var(--text)]">{{ formatInr(p.infraTotal) }}</div>
                    <div class="mt-1 text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Infrastructure</div>
                </div>
                <div
                    class="relative overflow-hidden rounded-[var(--radius,12px)] border border-[var(--border)] bg-[var(--surface)] p-4 before:absolute before:inset-x-0 before:top-0 before:h-[3px] before:bg-gradient-to-r before:from-[var(--accent)] before:to-[var(--accent-secondary)]"
                >
                    <div class="text-2xl font-extrabold text-[var(--text)]">{{ formatInr(p.jobTotal) }}</div>
                    <div class="mt-1 text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Job expenses</div>
                </div>
                <div
                    class="relative overflow-hidden rounded-[var(--radius,12px)] border border-[var(--border)] bg-[var(--surface)] p-4 before:absolute before:inset-x-0 before:top-0 before:h-[3px] before:bg-gradient-to-r before:from-emerald-500 before:to-emerald-700"
                >
                    <div class="text-2xl font-extrabold text-[var(--text)]">{{ formatInr(p.grandTotal) }}</div>
                    <div class="mt-1 text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Total this month</div>
                </div>
            </div>

            <div class="admin-expenses-toolbar">
                <form class="flex flex-wrap items-center gap-2" @submit.prevent>
                    <label for="expense-month" class="text-[12px] font-medium text-[var(--text)]">Month</label>
                    <input
                        id="expense-month"
                        type="month"
                        name="month"
                        :value="p.filterMonth"
                        class="w-44 rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2 text-[13px] text-[var(--text)] outline-none focus:border-[var(--accent)] focus:ring-2 focus:ring-[var(--accent-bg)]"
                        @change="onMonthInput"
                    />
                </form>
                <div class="admin-tab-row" role="tablist" aria-label="Expense category">
                    <Link
                        :href="tabUrl('employee')"
                        class="admin-tab-row__a"
                        :class="{ 'admin-tab-row__a--active': p.filterTab === 'employee' }"
                        :aria-current="p.filterTab === 'employee' ? 'page' : undefined"
                    >
                        Employee
                    </Link>
                    <Link
                        :href="tabUrl('infra')"
                        class="admin-tab-row__a"
                        :class="{ 'admin-tab-row__a--active': p.filterTab === 'infra' }"
                        :aria-current="p.filterTab === 'infra' ? 'page' : undefined"
                    >
                        Infrastructure
                    </Link>
                    <Link
                        :href="tabUrl('job')"
                        class="admin-tab-row__a"
                        :class="{ 'admin-tab-row__a--active': p.filterTab === 'job' }"
                        :aria-current="p.filterTab === 'job' ? 'page' : undefined"
                    >
                        Job
                    </Link>
                </div>
            </div>

            <section
                v-if="p.filterTab === 'infra' && p.hasInfrastructureExpensesTable"
                class="mb-6 overflow-hidden rounded-[var(--radius,12px)] border border-[var(--border)] bg-[var(--surface)] p-5"
            >
                <h2 class="mb-4 text-[14px] font-bold text-[var(--text)]">Add infrastructure expense</h2>
                <form class="space-y-3.5" @submit.prevent="submitInfra">
                    <div class="grid gap-3.5 sm:grid-cols-2">
                        <div class="flex flex-col gap-1.5">
                            <label class="text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">
                                Category <span class="text-red-400">*</span>
                            </label>
                            <select
                                v-model="infraForm.category"
                                required
                                class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)] outline-none focus:border-[var(--accent)] focus:ring-2 focus:ring-[var(--accent-bg)]"
                            >
                                <option v-for="cat in p.infraCategories || []" :key="cat" :value="cat">{{ cat }}</option>
                            </select>
                            <p v-if="infraForm.errors.category" class="text-[12px] text-red-300">{{ infraForm.errors.category }}</p>
                        </div>
                        <div class="flex flex-col gap-1.5">
                            <label class="text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Sub-category</label>
                            <input
                                v-model="infraForm.sub_category"
                                type="text"
                                placeholder="Optional"
                                class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)] outline-none focus:border-[var(--accent)] focus:ring-2 focus:ring-[var(--accent-bg)]"
                            />
                        </div>
                    </div>
                    <div class="flex flex-col gap-1.5">
                        <label class="text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">
                            Description <span class="text-red-400">*</span>
                        </label>
                        <input
                            v-model="infraForm.description"
                            type="text"
                            required
                            placeholder="e.g. Monthly rent payment"
                            class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)] outline-none focus:border-[var(--accent)] focus:ring-2 focus:ring-[var(--accent-bg)]"
                        />
                        <p v-if="infraForm.errors.description" class="text-[12px] text-red-300">{{ infraForm.errors.description }}</p>
                    </div>
                    <div class="grid gap-3.5 sm:grid-cols-2">
                        <div class="flex flex-col gap-1.5">
                            <label class="text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">
                                Amount (₹) <span class="text-red-400">*</span>
                            </label>
                            <input
                                v-model="infraForm.amount"
                                type="number"
                                step="0.01"
                                min="0.01"
                                required
                                placeholder="0.00"
                                class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)] outline-none focus:border-[var(--accent)] focus:ring-2 focus:ring-[var(--accent-bg)]"
                            />
                            <p v-if="infraForm.errors.amount" class="text-[12px] text-red-300">{{ infraForm.errors.amount }}</p>
                        </div>
                        <div class="flex flex-col gap-1.5">
                            <label class="text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Date</label>
                            <input
                                v-model="infraForm.expense_date"
                                type="date"
                                class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)] outline-none focus:border-[var(--accent)] focus:ring-2 focus:ring-[var(--accent-bg)]"
                            />
                            <p v-if="infraForm.errors.expense_date" class="text-[12px] text-red-300">{{ infraForm.errors.expense_date }}</p>
                        </div>
                    </div>
                    <div class="flex flex-col gap-1.5">
                        <label class="text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Division</label>
                        <select
                            v-model="infraForm.division_id"
                            class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)] outline-none focus:border-[var(--accent)] focus:ring-2 focus:ring-[var(--accent-bg)]"
                        >
                            <option value="">— All / General —</option>
                            <option v-for="(code, id) in p.divisionsForSelect || {}" :key="id" :value="id">{{ code }}</option>
                        </select>
                        <p v-if="infraForm.errors.division_id" class="text-[12px] text-red-300">{{ infraForm.errors.division_id }}</p>
                    </div>
                    <button
                        type="submit"
                        class="rounded-lg bg-[var(--accent-secondary)] px-5 py-2.5 text-[13px] font-bold text-[var(--on-accent)] transition hover:bg-[var(--accent)]"
                        :disabled="infraForm.processing"
                    >
                        Add expense
                    </button>
                </form>
            </section>

            <section v-if="p.filterTab === 'employee'" class="flowos-data-table">
                <div class="flowos-data-table__toolbar text-[13px] font-semibold text-[var(--text)]">
                    <template v-if="p.employeeExpenses"> Employee expenses ({{ p.employeeExpenses.total }} entries) </template>
                    <template v-else> Employee expenses </template>
                </div>
                <template v-if="!p.hasEmployeeExpensesTable || !p.employeeExpenses">
                    <p class="px-4 py-16 text-center text-[15px] leading-relaxed text-[var(--muted)]">
                        The employee_expenses table is not available.
                    </p>
                </template>
                <template v-else-if="!p.employeeExpenses.data?.length">
                    <p class="px-4 py-16 text-center text-[15px] leading-relaxed text-[var(--muted)]">
                        No employee expenses for {{ p.monthLabel }}.
                    </p>
                </template>
                <template v-else>
                    <div class="flowos-data-table__scroll">
                        <table class="w-full min-w-[720px] border-collapse text-left text-[13px]">
                            <thead>
                                <tr
                                    class="border-b border-[var(--border)] bg-[var(--surface2)] text-[10px] font-bold uppercase tracking-wider text-[var(--muted)]"
                                >
                                    <th class="px-3 py-2.5">Date</th>
                                    <th class="px-3 py-2.5">Employee</th>
                                    <th class="px-3 py-2.5">Type</th>
                                    <th class="px-3 py-2.5">Job</th>
                                    <th class="px-3 py-2.5">Amount</th>
                                    <th class="px-3 py-2.5">Notes</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="e in p.employeeExpenses.data"
                                    :key="e.id"
                                    class="border-b border-[var(--border)] last:border-0 hover:bg-[var(--surface2)]/50"
                                >
                                    <td class="whitespace-nowrap px-3 py-3">{{ formatRowDate(e.created_at) }}</td>
                                    <td class="px-3 py-3">{{ e.employee_name || 'N/A' }}</td>
                                    <td class="px-3 py-3">
                                        <span
                                            class="inline-flex rounded-full border px-2.5 py-0.5 text-[10px] font-bold"
                                            :class="typeMeta(e.expense_type).tw"
                                        >
                                            {{ typeMeta(e.expense_type).icon }} {{ e.expense_type || '—' }}
                                        </span>
                                    </td>
                                    <td class="px-3 py-3">{{ e.job_number || '—' }}</td>
                                    <td class="px-3 py-3 font-bold">{{ formatInr(e.amount) }}</td>
                                    <td class="px-3 py-3 text-[12px] text-[var(--muted)]">{{ e.notes || '' }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div v-if="p.employeeExpenses.last_page > 1" class="flowos-data-table__footer flex justify-end">
                        <div class="flowos-pagination-wrap flex items-center gap-2 text-[13px]">
                            <Link
                                v-if="p.employeeExpenses.prev_page_url"
                                :href="p.employeeExpenses.prev_page_url"
                                class="text-[var(--accent)] hover:underline"
                                preserve-scroll
                            >
                                Previous
                            </Link>
                            <span class="text-[var(--muted)]">Page {{ p.employeeExpenses.current_page }} / {{ p.employeeExpenses.last_page }}</span>
                            <Link
                                v-if="p.employeeExpenses.next_page_url"
                                :href="p.employeeExpenses.next_page_url"
                                class="text-[var(--accent)] hover:underline"
                                preserve-scroll
                            >
                                Next
                            </Link>
                        </div>
                    </div>
                </template>
            </section>

            <section v-if="p.filterTab === 'infra'" class="flowos-data-table">
                <div class="flowos-data-table__toolbar text-[13px] font-semibold text-[var(--text)]">
                    <template v-if="p.infraExpenses"> Infrastructure expenses ({{ p.infraExpenses.total }} entries) </template>
                    <template v-else> Infrastructure expenses </template>
                </div>
                <template v-if="!p.hasInfrastructureExpensesTable || !p.infraExpenses">
                    <p class="px-4 py-12 text-center text-[13px] text-[var(--muted)]">The infrastructure_expenses table is not available.</p>
                </template>
                <template v-else-if="!p.infraExpenses.data?.length">
                    <p class="px-4 py-12 text-center text-[13px] text-[var(--muted)]">No infrastructure expenses for {{ p.monthLabel }}.</p>
                </template>
                <template v-else>
                    <div class="flowos-data-table__scroll">
                        <table class="w-full min-w-[760px] border-collapse text-left text-[13px]">
                            <thead>
                                <tr
                                    class="border-b border-[var(--border)] bg-[var(--surface2)] text-[10px] font-bold uppercase tracking-wider text-[var(--muted)]"
                                >
                                    <th class="px-3 py-2.5">Date</th>
                                    <th class="px-3 py-2.5">Category</th>
                                    <th class="px-3 py-2.5">Description</th>
                                    <th class="px-3 py-2.5">Division</th>
                                    <th class="px-3 py-2.5">Amount</th>
                                    <th class="px-3 py-2.5">Entered by</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="ie in p.infraExpenses.data"
                                    :key="ie.id"
                                    class="border-b border-[var(--border)] last:border-0 hover:bg-[var(--surface2)]/50"
                                >
                                    <td class="whitespace-nowrap px-3 py-3">{{ formatRowDate(ie.expense_date) }}</td>
                                    <td class="px-3 py-3">{{ infraCategoryLabel(ie) }}</td>
                                    <td class="px-3 py-3">{{ ie.description }}</td>
                                    <td class="px-3 py-3">
                                        <span
                                            class="inline-flex rounded-full bg-[var(--accent-bg)] px-2.5 py-0.5 text-[10px] font-bold text-[var(--accent)]"
                                        >
                                            {{ ie.short_code || '—' }}
                                        </span>
                                    </td>
                                    <td class="px-3 py-3 font-bold">{{ formatInr(ie.amount) }}</td>
                                    <td class="px-3 py-3 text-[var(--muted)]">{{ ie.entered_by_name || '—' }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div v-if="p.infraExpenses.last_page > 1" class="flowos-data-table__footer flex justify-end">
                        <div class="flowos-pagination-wrap flex items-center gap-2 text-[13px]">
                            <Link
                                v-if="p.infraExpenses.prev_page_url"
                                :href="p.infraExpenses.prev_page_url"
                                class="text-[var(--accent)] hover:underline"
                                preserve-scroll
                            >
                                Previous
                            </Link>
                            <span class="text-[var(--muted)]">Page {{ p.infraExpenses.current_page }} / {{ p.infraExpenses.last_page }}</span>
                            <Link
                                v-if="p.infraExpenses.next_page_url"
                                :href="p.infraExpenses.next_page_url"
                                class="text-[var(--accent)] hover:underline"
                                preserve-scroll
                            >
                                Next
                            </Link>
                        </div>
                    </div>
                </template>
            </section>

            <section v-if="p.filterTab === 'job'" class="flowos-data-table">
                <div class="flowos-data-table__toolbar text-[13px] font-semibold text-[var(--text)]">
                    <template v-if="p.jobExpenses"> Job expenses ({{ p.jobExpenses.total }} entries) </template>
                    <template v-else> Job expenses </template>
                </div>
                <template v-if="!p.hasJobExpensesTable || !p.jobExpenses">
                    <p class="px-4 py-12 text-center text-[13px] text-[var(--muted)]">The job_expenses table is not available.</p>
                </template>
                <template v-else-if="!p.jobExpenses.data?.length">
                    <p class="px-4 py-12 text-center text-[13px] text-[var(--muted)]">No job expenses for {{ p.monthLabel }}.</p>
                </template>
                <template v-else>
                    <div class="flowos-data-table__scroll">
                        <table class="w-full min-w-[800px] border-collapse text-left text-[13px]">
                            <thead>
                                <tr
                                    class="border-b border-[var(--border)] bg-[var(--surface2)] text-[10px] font-bold uppercase tracking-wider text-[var(--muted)]"
                                >
                                    <th class="px-3 py-2.5">Date</th>
                                    <th class="px-3 py-2.5">Job</th>
                                    <th class="px-3 py-2.5">Division</th>
                                    <th class="px-3 py-2.5">Item</th>
                                    <th class="px-3 py-2.5">Bill</th>
                                    <th class="px-3 py-2.5">Amount</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="je in p.jobExpenses.data"
                                    :key="je.id"
                                    class="border-b border-[var(--border)] last:border-0 hover:bg-[var(--surface2)]/50"
                                >
                                    <td class="whitespace-nowrap px-3 py-3">{{ formatRowDate(je.created_at) }}</td>
                                    <td class="px-3 py-3">
                                        <Link
                                            :href="jobSearchUrl(je.job_number)"
                                            class="font-semibold text-[var(--accent)] no-underline hover:underline"
                                        >
                                            {{ je.job_number || '—' }}
                                        </Link>
                                    </td>
                                    <td class="px-3 py-3">
                                        <span
                                            class="inline-flex rounded-full bg-[var(--accent-bg)] px-2.5 py-0.5 text-[10px] font-bold text-[var(--accent)]"
                                        >
                                            {{ je.short_code || '—' }}
                                        </span>
                                    </td>
                                    <td class="px-3 py-3">{{ jobItemLabel(je) }}</td>
                                    <td class="px-3 py-3">
                                        <a
                                            v-if="billHref(je)"
                                            :href="billHref(je)"
                                            target="_blank"
                                            rel="noopener"
                                            class="text-[12px] font-semibold text-[var(--accent)] no-underline hover:underline"
                                        >
                                            Open
                                        </a>
                                        <span v-else class="text-[var(--muted)]">—</span>
                                    </td>
                                    <td class="px-3 py-3 font-bold">{{ formatInr(je.amount) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div v-if="p.jobExpenses.last_page > 1" class="flowos-data-table__footer flex justify-end">
                        <div class="flowos-pagination-wrap flex items-center gap-2 text-[13px]">
                            <Link
                                v-if="p.jobExpenses.prev_page_url"
                                :href="p.jobExpenses.prev_page_url"
                                class="text-[var(--accent)] hover:underline"
                                preserve-scroll
                            >
                                Previous
                            </Link>
                            <span class="text-[var(--muted)]">Page {{ p.jobExpenses.current_page }} / {{ p.jobExpenses.last_page }}</span>
                            <Link
                                v-if="p.jobExpenses.next_page_url"
                                :href="p.jobExpenses.next_page_url"
                                class="text-[var(--accent)] hover:underline"
                                preserve-scroll
                            >
                                Next
                            </Link>
                        </div>
                    </div>
                </template>
            </section>
        </div>
    </AppShell>
</template>
