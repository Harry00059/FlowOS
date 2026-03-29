<script setup>
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';
import AppShell from '../../Layouts/AppShell.vue';
import { paginationLabel } from '../../lib/paginationLabel';

const page = usePage();

const p = computed(() => page.props);

const hasTable = computed(() => !!p.value.hasTable);
const invoices = computed(() => p.value.invoices);
const rows = computed(() => (invoices.value?.data ? invoices.value.data : []));
const stats = computed(() => p.value.stats || {});
const filters = computed(() => p.value.filters || {});
const filterUrls = computed(() => p.value.filterUrls || {});
const sortTh = computed(() => p.value.sortTh || {});
const ui = computed(() => p.value.ui || {});
const listMeta = computed(() => p.value.listMeta || {});
const internalUrls = computed(() => p.value.internalUrls || {});
const filterParams = computed(() => p.value.filterParams || {});
const summaryMoney = computed(() => p.value.summaryMoney || {});
const divCodes = computed(() => p.value.divCodes || []);
const trendPct = computed(() => p.value.trendPct);
const collectionPct = computed(() => Number(p.value.collectionPct ?? 0));
const trendMetaClass = computed(() => p.value.trendMetaClass || '');
const trendPctSigned = computed(() => p.value.trendPctSigned || '');
const flashOk = computed(() => p.value.flashOk);
const filterInvoiceId = computed(() => Number(p.value.filterInvoiceId ?? 0));
const sort = computed(() => p.value.sort || 'newest');
const perPage = computed(() => Number(p.value.perPage ?? 25));
const exportCsvUrl = computed(() => p.value.exportCsvUrl || '');
const exportExcelUrl = computed(() => p.value.exportExcelUrl || '');
const breadcrumbRootUrl = computed(() => p.value.breadcrumbRootUrl || '/');
const breadcrumbRootLabel = computed(() => p.value.breadcrumbRootLabel || 'Dashboard');
const csrf = computed(() => page.props.csrf_token || '');
const flashSuccess = computed(() => page.props.flash?.success || '');
const flashError = computed(() => page.props.flash?.error || '');

const searchQ = ref('');
const dateFrom = ref('');
const dateTo = ref('');
const rootEl = ref(null);
const searchInput = ref(null);
const payDialog = ref(null);
const keysDialog = ref(null);
const paySubmitting = ref(false);
const payForm = ref({
    invoice_id: '',
    amount: '',
    payment_mode: 'cash',
    payment_type: 'partial',
    notes: '',
});
const payInvoiceLabel = ref('');

const selectedIds = ref([]);
const bulkAllMatching = ref(false);
const openMenuRowId = ref(null);

const LS_DENSITY = 'flowos.invoiceListDensity';
const LS_VIEWS = 'flowos.invoiceSavedViews';

const savedViews = ref([]);

const isCompact = ref(false);

function loadSavedViews() {
    try {
        savedViews.value = JSON.parse(localStorage.getItem(LS_VIEWS) || '[]');
    } catch {
        savedViews.value = [];
    }
}

function saveViewsToStorage(list) {
    try {
        localStorage.setItem(LS_VIEWS, JSON.stringify(list));
    } catch {
        //
    }
    savedViews.value = list;
}

function visitWithQuery(merge, { replace = false } = {}) {
    const base = { ...filterParams.value, ...merge };
    const pageNum = merge.page !== undefined && merge.page !== null ? merge.page : 1;
    const clean = Object.fromEntries(
        Object.entries(base).filter(([, v]) => v !== '' && v !== null && v !== undefined),
    );
    clean.page = pageNum;
    router.get(internalUrls.value.invoicesIndex, clean, {
        preserveScroll: true,
        replace,
    });
}

function applySearch(e) {
    e?.preventDefault?.();
    visitWithQuery({ q: searchQ.value, page: 1 });
}

function onDivChange(e) {
    visitWithQuery({ div: e.target.value, page: 1 });
}

function onSortChange(e) {
    visitWithQuery({ sort: e.target.value, page: 1 });
}

function onPerChange(e) {
    visitWithQuery({ per: e.target.value, page: 1 });
}

function applyDateRange(e) {
    e?.preventDefault?.();
    visitWithQuery({
        from: dateFrom.value,
        to: dateTo.value,
        date: '',
        page: 1,
    });
}

function toggleSort(key) {
    const cur = sort.value;
    const map = {
        date: { asc: 'newest', desc: 'oldest' },
        amount: { asc: 'amount', desc: 'amount_asc' },
        balance: { asc: 'balance', desc: 'balance_asc' },
        customer: { asc: 'customer_asc', desc: 'customer_desc' },
    };
    const opts = map[key];
    if (!opts) {
        return;
    }
    const next = cur === opts.asc ? opts.desc : opts.asc;
    visitWithQuery({ sort: next, page: 1 });
}

function applyDensity(mode) {
    isCompact.value = mode === 'compact';
    if (rootEl.value) {
        rootEl.value.classList.toggle('inv-list-page--compact', isCompact.value);
    }
    try {
        localStorage.setItem(LS_DENSITY, mode);
    } catch {
        //
    }
}

function saveCurrentView() {
    const name = window.prompt('Name this view (e.g. CP overdue)');
    if (!name || !String(name).trim()) {
        return;
    }
    const list = [...savedViews.value, { name: String(name).trim(), url: `${window.location.pathname}${window.location.search}` }];
    saveViewsToStorage(list);
}

function removeSavedView(i) {
    const list = savedViews.value.filter((_, j) => j !== i);
    saveViewsToStorage(list);
}

const invTotal = computed(() => Number(invoices.value?.total ?? 0));

const hasPagination = computed(() => Number(invoices.value?.last_page ?? 1) > 1);

const rowIdsOnPage = computed(() => rows.value.map((r) => r.id));

const headerCheckIndeterminate = computed(() => {
    if (bulkAllMatching.value) {
        return true;
    }
    const n = selectedIds.value.length;
    return n > 0 && n < rowIdsOnPage.value.length;
});

const headerCheckChecked = computed(() => {
    if (bulkAllMatching.value) {
        return false;
    }
    return rowIdsOnPage.value.length > 0 && selectedIds.value.length === rowIdsOnPage.value.length;
});

const headerCheckboxRef = ref(null);

watch([headerCheckIndeterminate, headerCheckChecked, rows], () => {
    nextTick(() => {
        const el = headerCheckboxRef.value;
        if (el) {
            el.indeterminate = headerCheckIndeterminate.value;
        }
    });
});

function syncSelectionFromBulkState() {
    if (bulkAllMatching.value) {
        selectedIds.value = [];
    }
}

function toggleSelectAll(checked) {
    bulkAllMatching.value = false;
    if (checked) {
        selectedIds.value = [...rowIdsOnPage.value];
    } else {
        selectedIds.value = [];
    }
}

function toggleRow(id, checked) {
    bulkAllMatching.value = false;
    if (checked) {
        if (!selectedIds.value.includes(id)) {
            selectedIds.value = [...selectedIds.value, id];
        }
    } else {
        selectedIds.value = selectedIds.value.filter((x) => x !== id);
    }
}

function rowSelected(id) {
    return selectedIds.value.includes(id);
}

function selectAllMatching() {
    bulkAllMatching.value = true;
    selectedIds.value = [];
}

function clearBulk() {
    bulkAllMatching.value = false;
    selectedIds.value = [];
}

const bulkBarVisible = computed(() => bulkAllMatching.value || selectedIds.value.length > 0);

const bulkCountLabel = computed(() => {
    if (bulkAllMatching.value) {
        return `All ${invTotal.value} matching (filtered)`;
    }
    return `${selectedIds.value.length} selected`;
});

function jsonHeaders() {
    return {
        'Content-Type': 'application/json',
        Accept: 'application/json',
        'X-CSRF-TOKEN': csrf.value,
        'X-Requested-With': 'XMLHttpRequest',
    };
}

async function postPayment(payload) {
    const r = await fetch(internalUrls.value.paymentActions, {
        method: 'POST',
        headers: jsonHeaders(),
        credentials: 'same-origin',
        body: JSON.stringify(payload),
    });
    return r.json();
}

function openPayModal(row) {
    payForm.value.invoice_id = String(row.id);
    payInvoiceLabel.value = row.invoice_number || '';
    payForm.value.amount = Number(row.balance || 0).toFixed(2);
    payForm.value.payment_mode = 'cash';
    payForm.value.payment_type = 'partial';
    payForm.value.notes = '';
    payDialog.value?.showModal?.();
}

function closePayModal() {
    payDialog.value?.close?.();
}

async function submitPayment(e) {
    e.preventDefault();
    paySubmitting.value = true;
    const payload = {
        action: 'record_payment',
        invoice_id: parseInt(payForm.value.invoice_id, 10),
        amount: parseFloat(payForm.value.amount),
        payment_mode: payForm.value.payment_mode,
        payment_type: payForm.value.payment_type,
        notes: payForm.value.notes || '',
    };
    try {
        const d = await postPayment(payload);
        if (d.success) {
            closePayModal();
            router.reload({ preserveScroll: true });
        } else {
            window.alert(d.message || 'Could not save payment.');
        }
    } catch {
        window.alert('Could not save payment.');
    } finally {
        paySubmitting.value = false;
    }
}

let kbdRow = -1;

function rowEls() {
    if (!rootEl.value) {
        return [];
    }
    return [...rootEl.value.querySelectorAll('tbody tr[data-inv-href]')];
}

function setKbdFocus(i) {
    const rowsDom = rowEls();
    rowsDom.forEach((r) => r.classList.remove('inv-row--kbd-focus'));
    if (i >= 0 && i < rowsDom.length) {
        kbdRow = i;
        rowsDom[i].classList.add('inv-row--kbd-focus');
        rowsDom[i].scrollIntoView({ block: 'nearest', behavior: 'smooth' });
    } else {
        kbdRow = -1;
    }
}

function isTypingContext(el) {
    return (
        el &&
        (el.closest('input, textarea, select, [contenteditable], dialog') || el.closest('.inv-row-popover'))
    );
}

function onDocClick(e) {
    const el = e.target;
    if (!(el instanceof Element)) {
        return;
    }
    if (el.closest('.inv-row-more-btn') || el.closest('.inv-row-popover')) {
        return;
    }
    openMenuRowId.value = null;
}

function onKeydown(e) {
    if ((e.ctrlKey || e.metaKey) && e.key === 'k') {
        e.preventDefault();
        searchInput.value?.focus?.();
        return;
    }
    if ((e.ctrlKey || e.metaKey) && e.key === 'n' && ui.value.show_fab) {
        e.preventDefault();
        router.visit(internalUrls.value.create);
        return;
    }
    const t = e.target;
    if (t instanceof Element && isTypingContext(t)) {
        if (e.key === '?' && !t.closest('input, textarea')) {
            //
        } else if (e.key !== 'Escape') {
            return;
        }
    }
    if (e.key === '/' && !e.ctrlKey && !e.metaKey) {
        const tag = (t && t instanceof HTMLElement && t.tagName) || '';
        if (tag !== 'INPUT' && tag !== 'TEXTAREA' && tag !== 'SELECT') {
            e.preventDefault();
            searchInput.value?.focus?.();
        }
        return;
    }
    if (e.key === '?' && !e.ctrlKey && !e.metaKey) {
        const tag = (t && t instanceof HTMLElement && t.tagName) || '';
        if (tag !== 'INPUT' && tag !== 'TEXTAREA') {
            e.preventDefault();
            keysDialog.value?.showModal?.();
        }
        return;
    }
    if (keysDialog.value?.open && e.key === 'Escape') {
        keysDialog.value.close();
        return;
    }
    const r = rowEls();
    if (!r.length) {
        return;
    }
    if (document.querySelector('dialog[open]')) {
        return;
    }
    if (e.key === 'j' || e.key === 'J') {
        if (isTypingContext(t instanceof Element ? t : null)) {
            return;
        }
        e.preventDefault();
        setKbdFocus(kbdRow < 0 ? 0 : Math.min(kbdRow + 1, r.length - 1));
    }
    if (e.key === 'k' || e.key === 'K') {
        if (isTypingContext(t instanceof Element ? t : null)) {
            return;
        }
        e.preventDefault();
        setKbdFocus(kbdRow <= 0 ? 0 : Math.max(0, kbdRow - 1));
    }
    if (e.key === 'Enter' && kbdRow >= 0 && r[kbdRow]) {
        if (isTypingContext(t instanceof Element ? t : null)) {
            return;
        }
        const href = r[kbdRow].getAttribute('data-inv-href');
        if (href) {
            router.visit(href);
        }
    }
}

async function bulkMarkPaid() {
    let payload;
    if (bulkAllMatching.value) {
        if (
            !window.confirm(
                `Mark ALL ${invTotal.value} filtered invoice(s) as fully paid? Max 500 per operation. This cannot be undone.`,
            )
        ) {
            return;
        }
        payload = { action: 'bulk_mark_paid', all_matching: true, filters: filterParams.value };
    } else {
        const ids = selectedIds.value.map(String);
        if (!ids.length) {
            return;
        }
        if (!window.confirm(`Mark ${ids.length} invoice(s) as fully paid? This cannot be undone.`)) {
            return;
        }
        payload = { action: 'bulk_mark_paid', ids: ids.join(',') };
    }
    try {
        const d = await postPayment(payload);
        if (d.success) {
            router.reload({ preserveScroll: true });
        } else {
            window.alert(d.message || 'Failed');
        }
    } catch {
        //
    }
}

function bulkRemind() {
    if (bulkAllMatching.value) {
        window.alert('WhatsApp reminders open from rows on this page only. Clear “select all matching” and select specific rows.');
        return;
    }
    let opened = 0;
    selectedIds.value.forEach((id) => {
        const row = rows.value.find((r) => r.id === id);
        const url = row?.wa_url || '';
        if (url.includes('wa.me')) {
            window.open(url, '_blank');
            opened += 1;
        }
    });
    if (!opened) {
        window.alert('No WhatsApp numbers found for selected invoices.');
    }
}

function bulkExportCsv() {
    if (bulkAllMatching.value) {
        const u = new URL(exportCsvUrl.value, window.location.origin);
        u.searchParams.set('format', 'csv');
        window.location.href = u.pathname + u.search;
        return;
    }
    const ids = selectedIds.value.join(',');
    if (!ids) {
        return;
    }
    const sep = exportCsvUrl.value.includes('?') ? '&' : '?';
    window.location.href = `${exportCsvUrl.value}${sep}ids=${encodeURIComponent(ids)}`;
}

function onRowClick(e, showUrl) {
    if (window.getSelection()?.toString()) {
        return;
    }
    const el = e.target;
    if (!(el instanceof Element)) {
        return;
    }
    if (el.closest('[data-inv-stop], a, button, input, label, select, [popover]')) {
        return;
    }
    if (showUrl) {
        router.visit(showUrl);
    }
}

function toggleRowMenu(id) {
    openMenuRowId.value = openMenuRowId.value === id ? null : id;
}

function confirmSoftDelete(e) {
    if (!window.confirm('Delete this invoice? It will be hidden from the list (soft-delete).')) {
        return;
    }
    e.target.submit();
}

watch(
    () => page.url,
    () => {
        bulkAllMatching.value = false;
        selectedIds.value = [];
        openMenuRowId.value = null;
        kbdRow = -1;
        searchQ.value = filters.value.search || '';
        dateFrom.value = filters.value.from || '';
        dateTo.value = filters.value.to || '';
    },
);

watch(
    filters,
    (f) => {
        searchQ.value = f.search || '';
        dateFrom.value = f.from || '';
        dateTo.value = f.to || '';
    },
    { immediate: true },
);

onMounted(() => {
    loadSavedViews();
    try {
        const d = localStorage.getItem(LS_DENSITY);
        if (d === 'compact') {
            applyDensity('compact');
        } else {
            applyDensity('comfortable');
        }
    } catch {
        applyDensity('comfortable');
    }
    nextTick(() => {
        if (rootEl.value) {
            rootEl.value.classList.toggle('inv-list-page--compact', isCompact.value);
        }
    });
    document.addEventListener('click', onDocClick);
    document.addEventListener('keydown', onKeydown);
});

onUnmounted(() => {
    document.removeEventListener('click', onDocClick);
    document.removeEventListener('keydown', onKeydown);
});
</script>

<template>
    <AppShell title="Invoices">
        <div v-if="!hasTable" class="data-surface mx-auto max-w-lg rounded-xl p-6 text-sm text-amber-100">
            The <code class="rounded bg-black/20 px-1.5 py-0.5 text-[12px]">invoices</code> table is missing. Import your
            legacy schema or run migrations.
        </div>

        <div
            v-else
            id="inv-list-root"
            ref="rootEl"
            class="inv-list-page inv-shell-body"
        >
            <header class="inv-shell-topbar inv-reveal" aria-label="Invoices">
                <Link :href="breadcrumbRootUrl" class="inv-topbar-back" :title="`Back to ${breadcrumbRootLabel}`"
                    >←</Link
                >
                <div class="inv-shell-topbar-text">
                    <div class="inv-shell-topbar-title">Invoices</div>
                    <div class="inv-shell-topbar-sub">
                        {{ invTotal }} invoice{{ invTotal !== 1 ? 's' : '' }}
                    </div>
                </div>
                <div class="inv-shell-topbar-right">
                    <Link
                        v-if="ui.show_quick_bill"
                        :href="internalUrls.quickBill"
                        class="inv-shell-topbar-btn inv-shell-topbar-btn--outline"
                        >⚡ Quick bill</Link
                    >
                    <Link
                        v-if="ui.show_new_invoice_button"
                        :href="internalUrls.create"
                        class="inv-shell-topbar-btn inv-shell-topbar-btn--primary"
                        >+ New invoice</Link
                    >
                </div>
            </header>

            <div v-if="flashOk" class="inv-flash-ok inv-reveal" role="status">✓ {{ flashOk }}</div>
            <div v-if="flashSuccess" class="inv-flash-ok inv-reveal" role="status">✓ {{ flashSuccess }}</div>
            <div v-if="flashError" class="inv-flash-err inv-reveal" role="alert">{{ flashError }}</div>

            <div v-if="filterInvoiceId > 0" class="inv-flash-warn inv-reveal" role="status">
                <strong>Single-invoice view:</strong> the address bar has
                <code class="rounded bg-[var(--surface2)] px-1.5 py-0.5 text-[12px]">?id={{ filterInvoiceId }}</code
                >, so only that invoice is listed.
                <Link :href="filterUrls.index" class="inv-flash-link">View all invoices</Link>
            </div>

            <section class="inv-list-summary inv-reveal" aria-label="Summary">
                <div class="inv-stat-grid">
                    <div class="inv-stat-card inv-stat-card--s1">
                        <div class="inv-stat-num">{{ summaryMoney.total_billed }}</div>
                        <div class="inv-stat-lbl">Total billed</div>
                        <div v-if="trendPct !== null && trendPct !== undefined" class="inv-stat-meta" :class="trendMetaClass">
                            {{ trendPctSigned }}% vs last month
                        </div>
                    </div>
                    <div class="inv-stat-card inv-stat-card--s2">
                        <div class="inv-stat-num">{{ summaryMoney.total_collected }}</div>
                        <div class="inv-stat-lbl">Collected</div>
                        <div class="inv-stat-rate-bar" aria-hidden="true">
                            <div class="inv-stat-rate-bar-fill" :style="{ width: `${Math.min(100, collectionPct)}%` }" />
                        </div>
                        <div class="inv-stat-meta">{{ collectionPct }}% collection rate</div>
                    </div>
                    <div class="inv-stat-card inv-stat-card--s3">
                        <div class="inv-stat-num" style="color: var(--red, #f87171)">{{ summaryMoney.total_balance }}</div>
                        <div class="inv-stat-lbl">Outstanding</div>
                    </div>
                    <div class="inv-stat-card inv-stat-card--s4">
                        <div class="inv-stat-num" style="color: var(--red, #f87171)">{{ summaryMoney.overdue }}</div>
                        <div class="inv-stat-lbl">Overdue &gt;30d</div>
                    </div>
                    <div class="inv-stat-card inv-stat-card--s5">
                        <div class="inv-stat-num" style="color: #c4b5fd">{{ summaryMoney.month_revenue }}</div>
                        <div class="inv-stat-lbl">This month</div>
                    </div>
                    <div class="inv-stat-card inv-stat-card--s6">
                        <div class="inv-stat-num" style="color: var(--amber, #fbbf24)">{{ Number(stats.pending ?? 0) }}</div>
                        <div class="inv-stat-lbl">Pending</div>
                    </div>
                </div>
            </section>

            <section class="inv-filter-panel inv-reveal" aria-label="Filters">
                <form @submit="applySearch">
                    <input v-if="filterInvoiceId > 0" type="hidden" name="id" :value="filterInvoiceId" />
                    <input v-if="filters.filter_job_id > 0" type="hidden" name="job_id" :value="filters.filter_job_id" />
                    <input
                        v-if="filters.filter_customer_id > 0"
                        type="hidden"
                        name="customer_id"
                        :value="filters.filter_customer_id"
                    />

                    <div class="inv-filter-row-search">
                        <div class="inv-search-wrap">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="16" height="16" aria-hidden="true">
                                <circle cx="11" cy="11" r="8" />
                                <path d="M21 21l-4.35-4.35" />
                            </svg>
                            <input
                                id="inv-q"
                                ref="searchInput"
                                v-model="searchQ"
                                type="search"
                                name="q"
                                placeholder="Invoice no, job no (e.g. CP-013), customer, mobile… (Ctrl+K)"
                                autocomplete="off"
                                aria-label="Search invoices"
                            />
                        </div>
                        <button type="submit" class="inv-filter-apply-btn">Apply</button>
                    </div>

                    <div class="inv-filter-row-chips">
                        <Link
                            :href="filterUrls.chip_all"
                            class="inv-chip"
                            :class="{ 'inv-chip--active': filters.pstatus === '' && !filters.overdue }"
                            preserve-scroll
                            >All</Link
                        >
                        <Link
                            :href="filterUrls.chip_pending"
                            class="inv-chip inv-chip--pending"
                            :class="{ 'inv-chip--active': filters.pstatus === 'pending' }"
                            preserve-scroll
                            >Pending</Link
                        >
                        <Link
                            :href="filterUrls.chip_partial"
                            class="inv-chip inv-chip--partial"
                            :class="{ 'inv-chip--active': filters.pstatus === 'partial' }"
                            preserve-scroll
                            >Partial</Link
                        >
                        <Link
                            :href="filterUrls.chip_paid"
                            class="inv-chip inv-chip--paid"
                            :class="{ 'inv-chip--active': filters.pstatus === 'paid' }"
                            preserve-scroll
                            >Paid</Link
                        >
                        <Link
                            :href="filterUrls.chip_overdue"
                            class="inv-chip inv-chip--overdue"
                            :class="{ 'inv-chip--active': filters.overdue }"
                            preserve-scroll
                            ><span class="inv-chip-status-dot" aria-hidden="true" />Overdue</Link
                        >

                        <select
                            class="inv-filter-select inv-filter-select--div"
                            :value="filters.div_sel"
                            @change="onDivChange"
                        >
                            <option value="">All Divisions</option>
                            <option v-for="code in divCodes" :key="code" :value="code">{{ code }}</option>
                        </select>

                        <select class="inv-filter-select inv-filter-select--sort" :value="sort" @change="onSortChange">
                            <option value="newest">Newest first</option>
                            <option value="oldest">Oldest first</option>
                            <option value="amount">Highest amount</option>
                            <option value="amount_asc">Lowest amount</option>
                            <option value="balance">Highest balance</option>
                            <option value="balance_asc">Lowest balance</option>
                            <option value="customer_asc">Customer A–Z</option>
                            <option value="customer_desc">Customer Z–A</option>
                        </select>

                        <Link v-if="filters.has_active_filters" :href="filterUrls.index" class="inv-ra-btn inv-ra-btn--clear" preserve-scroll
                            >✕ Clear all</Link
                        >
                    </div>

                    <div class="inv-date-bar">
                        <span class="inv-date-bar-label">Date</span>
                        <Link
                            :href="filterUrls.date_today"
                            class="inv-date-chip"
                            :class="{ 'inv-date-chip--active': filters.date_preset === 'today' }"
                            preserve-scroll
                            >Today</Link
                        >
                        <Link
                            :href="filterUrls.date_week"
                            class="inv-date-chip"
                            :class="{ 'inv-date-chip--active': filters.date_preset === 'week' }"
                            preserve-scroll
                            >This week</Link
                        >
                        <Link
                            :href="filterUrls.date_month"
                            class="inv-date-chip"
                            :class="{ 'inv-date-chip--active': filters.date_preset === 'month' }"
                            preserve-scroll
                            >This month</Link
                        >
                        <span class="inv-date-bar-muted">or</span>
                        <input v-model="dateFrom" type="date" class="inv-date-input" aria-label="From date" />
                        <span class="inv-date-bar-muted">–</span>
                        <input v-model="dateTo" type="date" class="inv-date-input" aria-label="To date" />
                        <button type="button" class="inv-date-chip inv-date-chip--apply" @click="applyDateRange">Apply range</button>
                        <Link
                            v-if="filters.date_preset || filters.from || filters.to"
                            :href="filterUrls.date_clear"
                            class="inv-date-chip inv-date-chip--danger"
                            preserve-scroll
                            >✕ Date</Link
                        >
                    </div>

                    <div class="inv-saved-views-wrap" aria-label="Saved views">
                        <span class="inv-saved-label">Saved views</span>
                        <button type="button" class="inv-save-view-btn" title="Save current filters" @click="saveCurrentView">
                            + Save view
                        </button>
                        <div class="inv-saved-chips">
                            <span v-for="(v, i) in savedViews" :key="i" class="inv-view-chip">
                                <Link :href="v.url" preserve-scroll>{{ v.name }}</Link>
                                <button type="button" class="inv-view-chip-remove" aria-label="Remove saved view" @click.prevent="removeSavedView(i)">
                                    ×
                                </button>
                            </span>
                        </div>
                    </div>
                </form>
            </section>

            <div class="inv-sticky-context inv-reveal" role="status">
                <span>Filtered <strong>{{ listMeta.sticky_count_label }}</strong></span>
                <span aria-hidden="true">·</span>
                <span>Outstanding <strong>{{ summaryMoney.total_balance }}</strong></span>
                <span aria-hidden="true">·</span>
                <span>Billed <strong>{{ summaryMoney.total_billed }}</strong></span>
                <span aria-hidden="true">·</span>
                <span>Pending <strong>{{ Number(stats.pending ?? 0) }}</strong></span>
            </div>

            <section class="inv-table-section inv-reveal" aria-label="Invoice list">
                <div class="flowos-data-table inv-table-wrap">
                    <div class="flowos-data-table__toolbar inv-table-toolbar inv-table-toolbar--stack">
                        <div class="inv-table-toolbar-extras">
                            <p class="inv-table-toolbar-summary">
                                <template v-if="filters.is_table_toolbar_filtered">
                                    Showing {{ invTotal }} result{{ invTotal !== 1 ? 's' : '' }}
                                </template>
                                <template v-else> All {{ invTotal }} invoice{{ invTotal !== 1 ? 's' : '' }} </template>
                                <template v-if="listMeta.show_select_all_matching">
                                    <span class="inv-toolbar-sep" aria-hidden="true">—</span>
                                    <button type="button" class="inv-select-all-matching" @click="selectAllMatching">
                                        Select all {{ invTotal }} matching
                                    </button>
                                </template>
                            </p>
                            <div class="inv-density-toggle" role="group" aria-label="Table density">
                                <button
                                    type="button"
                                    :aria-pressed="!isCompact"
                                    @click="applyDensity('comfortable')"
                                >
                                    Comfortable
                                </button>
                                <button
                                    type="button"
                                    :aria-pressed="isCompact"
                                    @click="applyDensity('compact')"
                                >
                                    Compact
                                </button>
                            </div>
                        </div>
                        <div class="inv-table-toolbar-row2">
                            <div class="inv-per-page">
                                <span>Show:</span>
                                <select class="inv-filter-select inv-filter-select--per" :value="String(perPage)" @change="onPerChange">
                                    <option value="25">25</option>
                                    <option value="50">50</option>
                                    <option value="100">100</option>
                                </select>
                            </div>
                            <a :href="exportCsvUrl" class="inv-ra-btn inv-ra-btn--toolbar">↓ CSV</a>
                            <a :href="exportExcelUrl" class="inv-ra-btn inv-ra-btn--toolbar">↓ Excel</a>
                        </div>
                    </div>

                    <div class="flowos-data-table__scroll inv-table-scroll">
                        <table class="inv-table">
                            <thead>
                                <tr>
                                    <th class="inv-th-check" scope="col">
                                        <input
                                            ref="headerCheckboxRef"
                                            type="checkbox"
                                            title="Select all on this page"
                                            class="inv-row-check inv-row-check--header"
                                            :checked="headerCheckChecked"
                                            @change="toggleSelectAll($event.target.checked)"
                                        />
                                    </th>
                                    <th class="inv-th-caps">Invoice no</th>
                                    <th
                                        class="inv-th-sort inv-th-caps"
                                        :class="sortTh.customer"
                                        data-inv-sort="customer"
                                        scope="col"
                                        @click="toggleSort('customer')"
                                    >
                                        Customer <span class="inv-sort-arrow" />
                                    </th>
                                    <th class="inv-th-caps">Job</th>
                                    <th class="inv-th-caps">Div</th>
                                    <th
                                        class="inv-th-sort inv-th-caps"
                                        :class="sortTh.amount"
                                        data-inv-sort="amount"
                                        scope="col"
                                        @click="toggleSort('amount')"
                                    >
                                        Amount <span class="inv-sort-arrow" />
                                    </th>
                                    <th class="inv-th-caps">Paid</th>
                                    <th
                                        class="inv-th-sort inv-th-caps"
                                        :class="sortTh.balance"
                                        data-inv-sort="balance"
                                        scope="col"
                                        @click="toggleSort('balance')"
                                    >
                                        Balance <span class="inv-sort-arrow" />
                                    </th>
                                    <th class="inv-th-caps">Status</th>
                                    <th
                                        class="inv-th-sort inv-th-caps"
                                        :class="sortTh.date"
                                        data-inv-sort="date"
                                        scope="col"
                                        @click="toggleSort('date')"
                                    >
                                        Date <span class="inv-sort-arrow" />
                                    </th>
                                    <th class="inv-th-caps inv-th-actions">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="row in rows" :key="row.id" :class="row.row_class" :data-inv-href="row.show_url" :data-inv-wa="row.wa_url || ''" @click="(e) => onRowClick(e, row.show_url)">
                                    <td class="inv-td-check" data-inv-stop="1">
                                        <input
                                            type="checkbox"
                                            class="inv-row-check"
                                            :value="row.id"
                                            :checked="bulkAllMatching || rowSelected(row.id)"
                                            :disabled="bulkAllMatching"
                                            @change="toggleRow(row.id, $event.target.checked)"
                                            @click.stop
                                        />
                                    </td>
                                    <td>
                                        <Link :href="row.show_url" class="inv-num inv-num--link inv-legacy-gold" data-inv-stop="1" @click.stop>{{
                                            row.invoice_number_display
                                        }}</Link>
                                    </td>
                                    <td data-inv-stop="1">
                                        <Link v-if="row.customer_id > 0" :href="row.customer_crm_url" class="inv-table-link inv-legacy-gold" @click.stop>{{
                                            row.customer_name
                                        }}</Link>
                                        <span v-else class="inv-table-strong inv-legacy-gold">{{ row.customer_name }}</span>
                                        <div v-if="row.mobile" class="inv-table-muted">{{ row.mobile }}</div>
                                    </td>
                                    <td class="inv-td-job" data-inv-stop="1">
                                        <Link v-if="row.job_id > 0" :href="row.job_href" class="inv-table-link inv-legacy-gold" @click.stop>{{
                                            row.job_number_display
                                        }}</Link>
                                        <span v-else class="inv-td-empty" title="No job linked">—</span>
                                    </td>
                                    <td>
                                        <span
                                            class="inv-badge"
                                            :style="{
                                                background: row.div_badge.bg,
                                                color: row.div_badge.fg,
                                                border: `1px solid ${row.div_badge.bd}`,
                                            }"
                                            >{{ row.div_code }}</span
                                        >
                                    </td>
                                    <td class="inv-td-num">{{ row.final_total_money }}</td>
                                    <td class="inv-td-paid">
                                        <span class="inv-paid-amount-line">
                                            {{ row.amount_paid_money }}
                                            <span v-if="row.row_paid" class="inv-paid-inline-check" aria-hidden="true">✓</span>
                                        </span>
                                        <div class="inv-pay-bar">
                                            <div class="inv-pay-bar-fill" :style="{ width: `${row.paid_percent}%` }" />
                                        </div>
                                    </td>
                                    <td class="inv-td-balance" :class="row.balance_td_class">
                                        <template v-if="row.balance_is_due">{{ row.balance_money }}</template>
                                        <template v-else>✓</template>
                                    </td>
                                    <td>
                                        <span class="inv-badge" :class="row.payment_status_tone">{{ row.payment_status_label }}</span>
                                        <span v-if="row.aging_dot === 'red'" class="inv-aging-dot inv-aging-dot--red" :title="`${row.days_old} days old`" />
                                        <span
                                            v-else-if="row.aging_dot === 'orange'"
                                            class="inv-aging-dot inv-aging-dot--orange"
                                            :title="`${row.days_old} days old`"
                                        />
                                    </td>
                                    <td class="inv-td-date">
                                        <template v-if="row.has_created_at">
                                            {{ row.date_label }}
                                            <div class="inv-date-age">{{ row.date_age_label }}</div>
                                        </template>
                                        <template v-else>—</template>
                                    </td>
                                    <td class="inv-td-actions" data-inv-stop="1" @click.stop>
                                        <div class="inv-row-actions inv-row-actions--legacy">
                                            <a :href="row.pdf_url" target="_blank" rel="noopener noreferrer" class="inv-ra-btn inv-ra-btn--print">Print</a>
                                            <a
                                                v-if="row.wa_url"
                                                :href="row.wa_url"
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                class="inv-ra-btn inv-ra-btn--wa"
                                                >WhatsApp</a
                                            >
                                            <span v-else class="inv-ra-btn inv-ra-btn--disabled" title="No mobile number on file">WhatsApp</span>
                                            <button
                                                v-if="row.can_pay"
                                                type="button"
                                                class="inv-ra-btn inv-ra-btn--pay inv-open-pay"
                                                @click="openPayModal(row)"
                                            >
                                                Update payment
                                            </button>
                                            <span v-else class="inv-ra-btn inv-ra-btn--disabled" title="No balance due">Paid</span>
                                            <template v-if="row.can_edit || row.can_delete">
                                                <button type="button" class="inv-row-more-btn" aria-label="More actions" @click="toggleRowMenu(row.id)">
                                                    ⋯
                                                </button>
                                                <div
                                                    v-show="openMenuRowId === row.id"
                                                    class="inv-row-popover inv-row-popover--vue"
                                                    role="menu"
                                                    @click.stop
                                                >
                                                    <Link v-if="row.can_edit" :href="row.edit_url">Edit invoice</Link>
                                                    <form
                                                        v-if="row.can_delete"
                                                        method="post"
                                                        :action="row.soft_delete_url"
                                                        class="inv-popover-form"
                                                        @submit.prevent="confirmSoftDelete"
                                                    >
                                                        <input type="hidden" name="_token" :value="csrf" />
                                                        <button type="submit" class="inv-popover-danger">Delete</button>
                                                    </form>
                                                </div>
                                            </template>
                                        </div>
                                    </td>
                                </tr>
                                <tr v-if="!rows.length">
                                    <td colspan="11" class="p-0">
                                        <div class="inv-empty-panel">
                                            <div class="text-4xl opacity-30" aria-hidden="true">🧾</div>
                                            <template v-if="filters.has_active_filters">
                                                <p class="inv-empty-title">No invoices match these filters</p>
                                                <p class="inv-empty-hint">Try widening the date range, clearing the search box, or switching payment status.</p>
                                                <div class="inv-empty-actions">
                                                    <Link :href="filterUrls.empty_clear_dates" class="inv-chip" preserve-scroll>Clear dates</Link>
                                                    <Link :href="filterUrls.empty_pending_only" class="inv-chip" preserve-scroll>Show pending only</Link>
                                                    <Link :href="filterUrls.index" class="inv-chip inv-chip--ghost" preserve-scroll>Reset all filters</Link>
                                                </div>
                                            </template>
                                            <template v-else>
                                                <p class="inv-empty-sub">No invoices yet.</p>
                                                <div v-if="ui.show_empty_create_cta" class="inv-empty-actions">
                                                    <Link :href="internalUrls.create" class="inv-shell-topbar-btn inv-shell-topbar-btn--primary inv-empty-cta"
                                                        >+ Create first invoice</Link
                                                    >
                                                </div>
                                            </template>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <div v-if="hasPagination && invoices?.links?.length" class="flowos-data-table__footer inv-list-pagination">
                        <div class="flowos-pagination-wrap flex flex-wrap gap-2 text-[12px]">
                            <Link
                                v-for="(l, idx) in invoices.links"
                                v-show="l.url"
                                :key="idx"
                                :href="l.url"
                                class="rounded-lg border border-[var(--border)] px-2 py-1 text-[var(--text)]"
                                :class="{ 'bg-[var(--accent-bg)]': l.active }"
                                preserve-scroll
                            >
                                {{ paginationLabel(l.label) }}
                            </Link>
                        </div>
                    </div>
                </div>
            </section>

            <Link v-if="ui.show_fab" :href="internalUrls.create" class="inv-fab" title="New invoice (Ctrl+N)" aria-label="New invoice">+</Link>

            <dialog ref="payDialog" class="inv-pay-modal" aria-labelledby="inv-pay-modal-title" @click.self="closePayModal">
                <div id="inv-pay-modal-title" class="inv-pay-modal-title">
                    💳 Record payment — <span class="inv-pay-modal-inv">{{ payInvoiceLabel }}</span>
                </div>
                <form @submit="submitPayment">
                    <input v-model="payForm.invoice_id" type="hidden" name="invoice_id" />
                    <div class="inv-pay-row">
                        <div class="inv-pay-field">
                            <label for="inv-pay-amt">Amount (₹)</label>
                            <input id="inv-pay-amt" v-model="payForm.amount" type="number" name="amount" min="0.01" step="0.01" required placeholder="0.00" />
                        </div>
                        <div class="inv-pay-field">
                            <label for="inv-pay-mode">Payment mode</label>
                            <select id="inv-pay-mode" v-model="payForm.payment_mode" name="payment_mode">
                                <option value="cash">Cash</option>
                                <option value="gpay">GPay</option>
                                <option value="gpay_sir">GPay (Sir)</option>
                                <option value="neft">NEFT</option>
                                <option value="credit">Credit</option>
                                <option value="n_a">N/A</option>
                            </select>
                        </div>
                    </div>
                    <div class="inv-pay-row">
                        <div class="inv-pay-field">
                            <label for="inv-pay-type">Type</label>
                            <select id="inv-pay-type" v-model="payForm.payment_type" name="payment_type">
                                <option value="partial">Partial</option>
                                <option value="full">Full</option>
                                <option value="advance">Advance</option>
                            </select>
                        </div>
                        <div class="inv-pay-field">
                            <label for="inv-pay-notes">Reference / notes</label>
                            <input id="inv-pay-notes" v-model="payForm.notes" type="text" name="notes" placeholder="Optional" />
                        </div>
                    </div>
                    <div class="inv-pay-actions">
                        <button type="button" class="inv-ra-btn inv-ra-btn--modal-secondary" @click="closePayModal">Cancel</button>
                        <button type="submit" class="inv-ra-btn inv-ra-btn--modal-primary" :disabled="paySubmitting">
                            {{ paySubmitting ? 'Saving…' : 'Save payment' }}
                        </button>
                    </div>
                </form>
            </dialog>

            <dialog ref="keysDialog" class="inv-keys-dialog" aria-labelledby="inv-keys-title">
                <div class="inv-keys-dialog-inner">
                    <h2 id="inv-keys-title">Keyboard shortcuts</h2>
                    <table class="inv-keys-table">
                        <tbody>
                            <tr>
                                <td>Ctrl / ⌘ K</td>
                                <td>Focus search</td>
                            </tr>
                            <tr>
                                <td>/</td>
                                <td>Focus search</td>
                            </tr>
                            <tr>
                                <td>Ctrl / ⌘ N</td>
                                <td>New invoice (when available)</td>
                            </tr>
                            <tr>
                                <td>J / K</td>
                                <td>Move focus between rows</td>
                            </tr>
                            <tr>
                                <td>Enter</td>
                                <td>Open focused invoice</td>
                            </tr>
                            <tr>
                                <td>?</td>
                                <td>Show this panel</td>
                            </tr>
                        </tbody>
                    </table>
                    <button type="button" class="inv-keys-dialog-close" @click="keysDialog?.close()">Close</button>
                </div>
            </dialog>

            <div class="inv-bulk-bar" :class="{ 'inv-bulk-bar--visible': bulkBarVisible }" aria-live="polite">
                <span class="inv-bulk-count">{{ bulkCountLabel }}</span>
                <button v-if="ui.show_bulk_mark_paid" type="button" class="inv-ra-btn inv-ra-btn--bulk-paid" @click="bulkMarkPaid">✓ Mark paid</button>
                <button type="button" class="inv-ra-btn inv-ra-btn--bulk" @click="bulkRemind">📲 Remind</button>
                <button type="button" class="inv-ra-btn inv-ra-btn--bulk" @click="bulkExportCsv">↓ Export CSV</button>
                <button type="button" class="inv-ra-btn inv-ra-btn--bulk" title="Clear selection" @click="clearBulk">✕</button>
            </div>
        </div>
    </AppShell>
</template>
