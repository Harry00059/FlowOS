<script setup>
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppShell from '../../Layouts/AppShell.vue';

const page = usePage();

const props = defineProps({
    q: { type: Object, required: true },
    items: { type: Array, default: () => [] },
    shareUrl: { type: String, default: '' },
    companyNameForWa: { type: String, default: '' },
    invoiceCreateUrl: { type: String, default: '' },
    isNew: { type: Boolean, default: false },
    breadcrumbRoot: { type: String, default: '/' },
    routes: { type: Object, default: () => ({}) },
});

function money(n) {
    return `₹${Number(n || 0).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
}

const statusCfg = {
    pending: { color: '#F59E0B', bg: '#FEF3C7', label: '⏳ Pending', tw: 'border-amber-500/40 bg-amber-500/15 text-amber-300' },
    approved: { color: '#10B981', bg: '#D1FAE5', label: '✅ Approved', tw: 'border-emerald-500/40 bg-emerald-500/15 text-emerald-300' },
    cancelled: { color: '#EF4444', bg: '#FEE2E2', label: '❌ Cancelled', tw: 'border-red-500/40 bg-red-500/15 text-red-300' },
    converted: { color: '#7C3AED', bg: '#EDE9FE', label: '🔄 Converted', tw: 'border-violet-500/40 bg-violet-500/15 text-violet-200' },
};

const sc = computed(() => statusCfg[String(props.q.status || 'pending').toLowerCase()] || statusCfg.pending);

const waHref = computed(() => {
    let d = String(props.q.customer_mobile || '').replace(/\D/g, '');
    if (d.length === 10) {
        d = `91${d}`;
    }
    if (d.length < 10) {
        return null;
    }
    const msg = `Your CCTV quotation ${props.q.estimate_no || ''} from ${props.companyNameForWa}. Total ${money(props.q.total_selling)} · Margin ${Number(props.q.margin_pct || 0).toFixed(1)}%\n\nView / Download: ${props.shareUrl}`;
    return `https://wa.me/${d}?text=${encodeURIComponent(msg)}`;
});

const breadcrumbs = computed(() => [
    { label: 'Home', href: props.breadcrumbRoot },
    { label: 'CCTV quotations', href: props.routes.index },
    { label: props.q.estimate_no || 'Quotation' },
]);

const flashStatus = computed(() => page.props.flash?.status || '');

function printDoc() {
    window.print();
}

function copyShare() {
    if (navigator.clipboard?.writeText) {
        navigator.clipboard.writeText(props.shareUrl);
    }
}
</script>

<template>
    <div>
        <Head :title="`${q.estimate_no || 'Quotation'} — SST Ventures OS`" />

        <AppShell :title="q.estimate_no || 'Quotation'" :breadcrumbs="breadcrumbs">
            <div class="space-y-6 print:space-y-4">
                <div class="flex flex-wrap items-center gap-2 print:hidden">
                    <Link
                        :href="routes.index"
                        class="inline-flex items-center gap-2 rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-4 py-2 text-[12px] font-bold text-[var(--text)] no-underline hover:border-[var(--accent-border)]"
                    >
                        ← All quotations
                    </Link>
                    <button
                        type="button"
                        class="inline-flex items-center gap-2 rounded-lg bg-gradient-to-r from-[#FFEE32] to-amber-600 px-4 py-2 text-[12px] font-bold text-neutral-900 shadow-sm hover:brightness-105"
                        @click="printDoc"
                    >
                        Print
                    </button>
                    <a
                        v-if="waHref"
                        :href="waHref"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="inline-flex items-center gap-2 rounded-lg bg-[#25D366] px-4 py-2 text-[12px] font-bold text-white no-underline hover:bg-[#1ebe5d]"
                    >
                        Send PDF via WhatsApp
                    </a>
                    <a
                        :href="invoiceCreateUrl"
                        class="inline-flex items-center gap-2 rounded-lg border border-emerald-500/40 bg-emerald-500/10 px-4 py-2 text-[12px] font-bold text-emerald-200 no-underline hover:bg-emerald-500/20"
                    >
                        Create invoice
                    </a>
                    <span
                        v-if="isNew"
                        class="inline-flex items-center rounded-full bg-emerald-500/90 px-3 py-1 text-[11px] font-bold text-white print:hidden"
                        >Saved!</span
                    >
                </div>

                <div v-if="flashStatus" class="rounded-xl border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-[13px] text-emerald-100 print:hidden" role="status">
                    {{ flashStatus }}
                </div>

                <div class="rounded-2xl border border-emerald-500/25 bg-emerald-500/5 p-5 print:hidden">
                    <h2 class="text-[11px] font-bold uppercase tracking-wider text-emerald-200/90">Customer share link</h2>
                    <p class="mt-1 text-[12px] text-[var(--muted)]">No login required — send for print or PDF.</p>
                    <div class="mt-3 flex flex-col gap-2 sm:flex-row sm:items-center">
                        <input
                            type="text"
                            readonly
                            :value="shareUrl"
                            class="min-w-0 flex-1 rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2 font-mono text-[12px] text-[var(--text)]"
                        />
                        <div class="flex flex-wrap gap-2">
                            <button
                                type="button"
                                class="rounded-lg border border-emerald-500/40 bg-emerald-500/15 px-4 py-2 text-[12px] font-semibold text-emerald-100 hover:bg-emerald-500/25"
                                @click="copyShare"
                            >
                                Copy
                            </button>
                            <a
                                :href="shareUrl"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-4 py-2 text-[12px] font-semibold text-[var(--accent)] no-underline hover:border-[var(--accent-border)]"
                            >
                                Open
                            </a>
                        </div>
                    </div>
                </div>

                <div class="overflow-hidden rounded-2xl border border-[var(--border)] border-t-[3px] border-t-[#FFEE32] bg-[var(--surface)]">
                    <div class="border-b border-[var(--border)] px-6 py-6 sm:px-8">
                        <div class="text-[18px] font-extrabold text-[var(--text)]">{{ companyNameForWa }}</div>
                        <div class="mt-1 text-[11px] font-bold uppercase tracking-wide text-[#FFEE32]">CCTV · IT Service · GC Division</div>
                        <div class="mt-1 text-[12px] text-[var(--muted)]">Quotation · {{ q.estimate_no }}</div>
                        <p v-if="q.created_by_name" class="mt-2 text-[12px] text-[var(--muted)]">Prepared by {{ q.created_by_name }}</p>
                        <span
                            class="mt-3 inline-block rounded-full border px-3 py-1 text-[11px] font-bold"
                            :class="sc.tw"
                            >{{ sc.label }}</span
                        >
                    </div>

                    <div class="border-b border-[var(--border)] px-6 py-5 sm:px-8">
                        <div class="text-[10px] font-bold uppercase tracking-wider text-[var(--muted)]">Customer</div>
                        <div class="mt-2 text-[15px] font-semibold text-[var(--text)]">
                            <Link
                                v-if="q.customer_id && routes.crmCustomer"
                                :href="routes.crmCustomer"
                                class="text-inherit no-underline hover:text-violet-300"
                            >
                                {{ q.customer_name || '—' }}
                            </Link>
                            <template v-else>{{ q.customer_name || '—' }}</template>
                        </div>
                        <div class="mt-1 text-[13px] text-[var(--muted)]">
                            {{ q.customer_mobile || '' }}
                            <template v-if="q.customer_area">
                                <template v-if="q.customer_mobile"> · </template>
                                {{ q.customer_area }}
                            </template>
                        </div>
                        <p v-if="q.job_number" class="mt-3 text-[12px] text-[var(--muted)]">
                            Job: {{ q.job_number }}
                            <template v-if="q.service_type"> — {{ q.service_type }}</template>
                        </p>
                    </div>

                    <div class="px-6 py-5 sm:px-8">
                        <div class="text-[10px] font-bold uppercase tracking-wider text-[var(--muted)]">Items</div>
                        <div class="mt-3 flowos-data-table__scroll">
                            <table class="min-w-full text-left text-[13px]">
                                <thead class="border-b border-[var(--border)] text-[10px] font-bold uppercase tracking-wider text-[var(--muted)]">
                                    <tr>
                                        <th class="py-2 pr-3">Description</th>
                                        <th class="py-2 pr-3">Type</th>
                                        <th class="py-2 pr-3 text-right">Qty</th>
                                        <th class="py-2 pr-3 text-right">Cost</th>
                                        <th class="py-2 pr-3 text-right">Selling</th>
                                        <th class="py-2 text-right">Total</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="(line, idx) in items" :key="idx" class="border-b border-[var(--border)]/60">
                                        <td class="py-2.5 pr-3 align-top">{{ line.description }}</td>
                                        <td class="py-2.5 pr-3 align-top">{{ (line.item_type || 'equipment').toString().replace(/^\w/, (c) => c.toUpperCase()) }}</td>
                                        <td class="py-2.5 pr-3 text-right align-top">{{ line.qty }}</td>
                                        <td class="py-2.5 pr-3 text-right align-top">{{ money(line.cost) }}</td>
                                        <td class="py-2.5 pr-3 text-right align-top">{{ money(line.selling_price) }}</td>
                                        <td class="py-2.5 text-right font-semibold align-top">{{ money(Number(line.qty) * Number(line.selling_price)) }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div class="flex justify-end border-t border-[var(--border)] px-6 py-5 sm:px-8">
                        <table class="w-full max-w-[260px] text-[13px]">
                            <tr>
                                <td class="py-1 text-[var(--muted)]">Total cost</td>
                                <td class="py-1 text-right font-semibold">{{ money(q.total_cost) }}</td>
                            </tr>
                            <tr>
                                <td class="py-1 text-[var(--muted)]">Total selling</td>
                                <td class="py-1 text-right font-semibold">{{ money(q.total_selling) }}</td>
                            </tr>
                            <tr>
                                <td class="py-1 text-[var(--muted)]">Margin ({{ q.margin_pct }}%)</td>
                                <td class="py-1 text-right font-semibold text-emerald-400">{{ money(q.margin_amount) }}</td>
                            </tr>
                            <tr>
                                <td class="border-t border-[var(--border)] py-2 pt-3 text-[16px] font-extrabold text-[#FFEE32]">Grand total</td>
                                <td class="border-t border-[var(--border)] py-2 pt-3 text-right text-[16px] font-extrabold text-[#FFEE32]">{{ money(q.total_selling) }}</td>
                            </tr>
                            <tr>
                                <td class="py-1 text-[var(--muted)]">Advance</td>
                                <td class="py-1 text-right font-semibold text-emerald-400">{{ money(q.advance) }}</td>
                            </tr>
                            <tr>
                                <td class="py-1 text-[var(--muted)]">Balance due</td>
                                <td class="py-1 text-right font-bold text-amber-400">{{ money(q.balance) }}</td>
                            </tr>
                        </table>
                    </div>

                    <p v-if="q.valid_until" class="border-t border-[var(--border)] px-6 py-3 text-[12px] text-[var(--muted)] sm:px-8">
                        Valid until
                        <strong class="text-[var(--text)]">{{
                            new Date(q.valid_until).toLocaleDateString('en-IN', { month: 'short', day: 'numeric', year: 'numeric' })
                        }}</strong>
                    </p>

                    <div v-if="q.notes" class="border-t border-[var(--border)] px-6 py-5 sm:px-8">
                        <div class="text-[10px] font-bold uppercase tracking-wider text-[var(--muted)]">Notes</div>
                        <p class="mt-2 whitespace-pre-wrap text-[14px] text-[var(--text)]">{{ q.notes }}</p>
                    </div>
                </div>
            </div>
        </AppShell>
    </div>
</template>
