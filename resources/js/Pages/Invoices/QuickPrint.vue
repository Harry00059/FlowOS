<script setup>
import { Link, usePage } from '@inertiajs/vue3';
import { computed, onMounted } from 'vue';
import AppShell from '../../Layouts/AppShell.vue';
import { formatInvoiceMoney } from '../../lib/formatInvoiceMoney';

const page = usePage();
const p = computed(() => page.props);

const inv = computed(() => p.value.inv || {});
const items = computed(() => p.value.items || []);
const cs = computed(() => p.value.cs || {});

const internalUrls = computed(() => p.value.internalUrls || {});

const title = computed(() => inv.value.invoice_number || 'Receipt');

function money(v) {
    return formatInvoiceMoney(v);
}

const createdDateOnly = computed(() => {
    const raw = inv.value.created_at ?? p.value.createdAt;
    if (!raw) {
        return '';
    }
    try {
        return new Date(raw).toLocaleDateString('en-IN', { day: '2-digit', month: 'short', year: 'numeric' });
    } catch {
        return '';
    }
});

const createdTimeOnly = computed(() => {
    const raw = inv.value.created_at ?? p.value.createdAt;
    if (!raw) {
        return '';
    }
    try {
        return new Date(raw).toLocaleTimeString('en-IN', { hour: 'numeric', minute: '2-digit', hour12: true });
    } catch {
        return '';
    }
});

const gstPositive = computed(() => Number(inv.value.gst_amount ?? 0) > 0);

onMounted(() => {
    if (p.value.autoPrint) {
        setTimeout(() => window.print(), 600);
    }
});
</script>

<template>
    <AppShell :title="title">
        <Head :title="title" />
        <div class="mx-auto max-w-lg space-y-4 pb-8">
            <div v-if="page.props.flash?.success" class="rounded-lg border border-emerald-500/40 bg-emerald-500/10 px-4 py-3 text-[13px] text-emerald-100 print:hidden" role="status">
                ✓ {{ page.props.flash.success }}
            </div>

            <div class="flex flex-wrap items-center gap-2 print:hidden">
                <Link
                    :href="internalUrls.quickBill || '/invoices/quick-bill'"
                    class="inline-flex items-center gap-2 rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-[12px] font-bold text-slate-700 shadow-sm transition hover:bg-slate-50 dark:border-[var(--border)] dark:bg-[var(--surface2)] dark:text-[var(--text)] dark:hover:bg-[var(--bg)]"
                >
                    ← Back
                </Link>
                <button
                    type="button"
                    class="inline-flex items-center gap-2 rounded-xl bg-gradient-to-r from-[#FFEE32] to-amber-400 px-4 py-2.5 text-[12px] font-bold text-neutral-900 shadow-sm transition hover:brightness-105"
                    @click="window.print()"
                >
                    Print
                </button>
                <a
                    v-if="p.waUrl"
                    :href="p.waUrl"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="inline-flex items-center gap-2 rounded-xl bg-[#25D366] px-4 py-2.5 text-[12px] font-bold text-white no-underline hover:bg-[#1ebe5d]"
                >
                    Send PDF via WhatsApp
                </a>
                <a
                    :href="p.pdfUrl"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="inline-flex items-center gap-2 rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-[12px] font-bold text-slate-700 no-underline shadow-sm hover:bg-slate-50 dark:border-[var(--border)] dark:bg-[var(--surface2)] dark:text-[var(--text)]"
                >
                    Open PDF
                </a>
                <Link
                    :href="internalUrls.quickBill || '/invoices/quick-bill'"
                    class="inline-flex items-center gap-2 rounded-xl bg-slate-900 px-4 py-2.5 text-[12px] font-bold text-white no-underline shadow-sm hover:bg-slate-800"
                >
                    New bill
                </Link>
                <span
                    v-if="p.autoPrint"
                    class="inline-flex items-center rounded-full bg-emerald-500 px-3 py-1 text-[11px] font-bold text-white"
                >
                    Saved
                </span>
            </div>

            <article
                class="overflow-hidden rounded-2xl bg-white shadow-[0_4px_24px_rgba(0,0,0,0.12)] ring-1 ring-black/5 print:shadow-none print:ring-0 dark:bg-[var(--surface)] dark:ring-[var(--border)]"
            >
                <header class="bg-gradient-to-br from-[#FFEE32] to-amber-400 px-6 py-6 text-center text-neutral-900">
                    <img
                        v-if="p.brandLogoUrl"
                        :src="p.brandLogoUrl"
                        alt=""
                        class="mx-auto mb-2 h-[52px] w-auto max-w-full object-contain brightness-0 invert"
                    />
                    <h1 class="text-[17px] font-extrabold leading-tight">{{ cs.company_name || 'Company' }}</h1>
                    <p class="mt-1 text-[11px] font-semibold uppercase tracking-wide opacity-90">{{ p.tagline }}</p>
                    <p class="mt-2 text-[11px] opacity-80">
                        {{ cs.address || '' }}
                        <template v-if="cs.phone">
                            <span class="opacity-70"> · </span>{{ cs.phone }}
                        </template>
                    </p>
                </header>

                <div class="flex items-start justify-between gap-4 border-b border-sky-200 bg-sky-50 px-6 py-4 dark:border-[var(--border)] dark:bg-sky-950/30">
                    <p class="font-mono text-[13px] font-extrabold text-sky-900 dark:text-sky-200">{{ inv.invoice_number || '' }}</p>
                    <div class="text-right text-[11px] text-sky-800 dark:text-sky-300">
                        <span class="block font-semibold">{{ createdDateOnly }}</span>
                        <span class="block font-semibold">{{ createdTimeOnly }}</span>
                    </div>
                </div>

                <div class="border-b border-dashed border-slate-200 px-6 py-4 dark:border-[var(--border)]">
                    <p class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Bill To</p>
                    <p class="mt-1 text-[15px] font-bold text-slate-900 dark:text-[var(--text)]">{{ inv.customer_name || 'Walk-in Customer' }}</p>
                    <p v-if="inv.mobile" class="mt-1 text-[12px] text-slate-500 dark:text-[var(--muted)]">{{ inv.mobile }}</p>
                </div>

                <div class="px-6 py-4">
                    <div class="mb-2 flex justify-between border-b border-slate-100 pb-2 text-[10px] font-bold uppercase tracking-wider text-slate-400 dark:border-[var(--border)]">
                        <span>Item / Service</span>
                        <span>Amount</span>
                    </div>
                    <div class="space-y-0 divide-y divide-slate-100 dark:divide-[var(--border)]">
                        <template v-if="items.length">
                            <div v-for="(item, idx) in items" :key="idx" class="flex justify-between gap-3 py-3 first:pt-0">
                                <div class="min-w-0 flex-1">
                                    <p class="text-[13px] font-semibold text-slate-900 dark:text-[var(--text)]">{{ item.item_name || '' }}</p>
                                    <p class="mt-0.5 text-[11px] text-slate-500 dark:text-[var(--muted)]">
                                        Qty: {{ Number(item.qty ?? 0) }} × {{ money(item.selling_price ?? 0) }}
                                    </p>
                                </div>
                                <p class="shrink-0 text-[13px] font-bold tabular-nums text-slate-900 dark:text-[var(--text)]">
                                    {{ money(item.total ?? 0) }}
                                </p>
                            </div>
                        </template>
                        <p v-else class="py-6 text-center text-[13px] text-slate-400">No line items.</p>
                    </div>
                </div>

                <div class="space-y-1 px-6 pb-4">
                    <div class="flex justify-between text-[12px] text-slate-500 dark:text-[var(--muted)]">
                        <span>Subtotal</span>
                        <span class="tabular-nums">{{ money(inv.subtotal ?? 0) }}</span>
                    </div>
                    <div v-if="gstPositive" class="flex justify-between text-[12px] text-amber-700 dark:text-amber-400">
                        <span>GST (CGST 9% + SGST 9%)</span>
                        <span class="tabular-nums font-semibold">{{ money(inv.gst_amount ?? 0) }}</span>
                    </div>
                    <div
                        class="mt-2 flex justify-between border-t-2 border-slate-900 pt-3 text-[17px] font-extrabold text-slate-900 dark:border-[var(--text)] dark:text-[var(--text)]"
                    >
                        <span>Total</span>
                        <span class="tabular-nums">{{ money(inv.final_total ?? 0) }}</span>
                    </div>
                </div>

                <div class="mx-6 border-t-2 border-dashed border-slate-200 dark:border-[var(--border)]" />

                <div
                    class="flex items-center justify-between gap-4 border-b border-dashed border-slate-200 bg-emerald-50 px-6 py-3 dark:border-[var(--border)] dark:bg-emerald-950/20"
                >
                    <div>
                        <p class="text-[11px] font-semibold uppercase tracking-wide text-emerald-800 dark:text-emerald-300">Payment</p>
                        <p class="text-[13px] font-bold text-emerald-900 dark:text-emerald-200">{{ p.paymentModeLbl }}</p>
                    </div>
                    <p class="text-[12px] font-extrabold" :class="p.receiptStatusClass">{{ p.receiptStatusLabel }}</p>
                </div>

                <footer class="px-6 py-5 text-center">
                    <p class="text-[13px] font-bold text-slate-900 dark:text-[var(--text)]">{{ cs.invoice_footer || '' }}</p>
                    <p v-if="cs.phone" class="mt-1 text-[11px] text-slate-400 dark:text-[var(--muted)]">For support: {{ cs.phone }}</p>
                    <p class="mt-3 text-[10px] text-slate-300 dark:text-[var(--muted)]">
                        {{ cs.company_name || '' }} · Your Business. One System.
                    </p>
                </footer>
            </article>
        </div>
    </AppShell>
</template>

<style scoped>
@media print {
    :deep(.admin-sidebar),
    :deep(.admin-topbar),
    :deep(.mobile-bottom-nav) {
        display: none !important;
    }
    :deep(.admin-main) {
        margin-left: 0 !important;
    }
    :deep(.admin-page) {
        padding: 0 !important;
    }
}
</style>
