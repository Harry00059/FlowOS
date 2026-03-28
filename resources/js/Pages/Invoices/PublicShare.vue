<script setup>
import { Head, usePage } from '@inertiajs/vue3';
import { computed, onMounted } from 'vue';
import { formatInvoiceMoney } from '../../lib/formatInvoiceMoney';
import { paymentModeLabel } from '../../lib/invoiceLabels';

const page = usePage();
const p = computed(() => page.props);

const inv = computed(() => p.value.inv || {});
const items = computed(() => p.value.items || []);
const payments = computed(() => p.value.payments || []);
const cs = computed(() => p.value.cs || {});

const title = computed(() => `${inv.value.invoice_number || 'Invoice'} — ${cs.value.company_name || 'SST Ventures'}`);

function money(v) {
    return formatInvoiceMoney(v);
}

function payDate(d) {
    if (!d) {
        return '—';
    }
    try {
        return new Date(d).toLocaleDateString('en-IN', { day: '2-digit', month: 'short', year: 'numeric' });
    } catch {
        return String(d);
    }
}

function addrHtml(s) {
    const t = String(s || '');
    if (!t) {
        return '';
    }

    return t
        .split('\n')
        .map((line) => line.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;'))
        .join('<br>');
}

const gstPositive = computed(() => Number(inv.value.gst_amount ?? 0) > 0);

onMounted(() => {
    if (p.value.autoPrint) {
        setTimeout(() => window.print(), 400);
    }
});
</script>

<template>
    <div>
        <Head :title="title" />
        <div class="mx-auto max-w-3xl px-4 py-6 sm:px-6">
            <div
                class="mb-5 flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-[var(--border)] bg-[var(--surface)] px-5 py-4 shadow-[var(--shadow-1)] print:hidden"
            >
                <p class="text-[14px] font-bold text-[var(--text)]">
                    {{ cs.company_name || 'Company' }} — Invoice {{ inv.invoice_number || '' }}
                </p>
                <div class="flex flex-wrap items-center gap-2">
                    <a
                        :href="p.pdfUrl"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="inline-flex items-center gap-2 rounded-xl bg-[#25D366] px-4 py-2.5 text-[13px] font-bold text-white no-underline shadow-sm transition hover:bg-[#1ebe5d]"
                    >
                        Download PDF
                    </a>
                    <button
                        type="button"
                        class="inline-flex items-center gap-2 rounded-xl border border-[var(--border)] bg-[var(--surface2)] px-4 py-2.5 text-[13px] font-bold text-[var(--text)] transition hover:bg-[var(--surface)]"
                        @click="window.print()"
                    >
                        Print
                    </button>
                </div>
            </div>

            <article
                class="overflow-hidden rounded-2xl border border-[var(--border)] bg-white shadow-[var(--shadow-2)] print:rounded-none print:border-0 print:shadow-none"
            >
                <div class="grid gap-6 border-b border-slate-100 p-6 sm:grid-cols-2 sm:p-8">
                    <div class="min-w-0">
                        <img
                            v-if="p.brandLogoUrl"
                            :src="p.brandLogoUrl"
                            alt=""
                            class="mb-3 h-11 w-auto max-w-[180px] object-contain object-left"
                        />
                        <h1 class="text-xl font-extrabold tracking-tight text-slate-900">{{ cs.company_name || '' }}</h1>
                        <p class="mt-1 text-[11px] font-bold uppercase tracking-[0.1em]" :class="p.divTw">
                            {{ inv.division_name || '' }}
                        </p>
                        <div class="mt-3 text-[13px] leading-relaxed text-slate-600">
                            <span v-html="addrHtml(cs.address)" /><br>
                            <span class="text-slate-800">{{ cs.email || '' }}</span>
                            <span class="text-slate-400"> · </span>
                            <span class="text-slate-800">{{ cs.phone || '' }}</span>
                            <template v-if="gstPositive">
                                <br>
                                <strong class="text-slate-800">GSTIN: {{ cs.gstin || '' }}</strong>
                            </template>
                        </div>
                    </div>
                    <div class="text-left sm:text-right">
                        <p class="text-[10px] font-bold uppercase tracking-[0.14em] text-slate-400">
                            {{ gstPositive ? 'Tax Invoice' : 'Invoice' }}
                        </p>
                        <p class="mt-1 break-words font-mono text-2xl font-extrabold text-slate-900">{{ inv.invoice_number || '' }}</p>
                        <p class="mt-2 text-[13px] text-slate-500">Date: {{ p.createdAtLabel }}</p>
                        <p v-if="inv.job_number" class="mt-1 text-[13px] text-slate-500">Job: {{ inv.job_number }}</p>
                        <span
                            class="mt-4 inline-flex rounded-full px-3 py-1.5 text-[11px] font-bold uppercase tracking-wide"
                            :class="p.chromeTw?.statusPill"
                        >
                            {{ p.psLabel }}
                        </span>
                    </div>
                </div>

                <div class="grid gap-0 border-b border-slate-100 sm:grid-cols-2">
                    <div class="border-b border-slate-100 bg-slate-50/80 p-6 sm:border-b-0 sm:border-r sm:p-8">
                        <p class="text-[10px] font-bold uppercase tracking-[0.12em] text-slate-400">Bill To</p>
                        <p class="mt-2 text-[15px] font-bold text-slate-900">{{ inv.customer_name || '' }}</p>
                        <div class="mt-2 space-y-0.5 text-[13px] text-slate-600">
                            <p v-if="inv.mobile">{{ inv.mobile }}</p>
                            <p v-if="inv.mobile2">{{ inv.mobile2 }}</p>
                            <p v-if="inv.customer_email">{{ inv.customer_email }}</p>
                            <p v-if="inv.area">{{ inv.area }}</p>
                            <p v-if="inv.address">{{ inv.address }}</p>
                        </div>
                    </div>
                    <div class="bg-white p-6 sm:p-8">
                        <p class="text-[10px] font-bold uppercase tracking-[0.12em] text-slate-400">Payment Details</p>
                        <div class="mt-2 text-[13px] leading-relaxed text-slate-600">
                            <p><span class="font-medium text-slate-800">Mode:</span> {{ p.paymentModeLbl }}</p>
                            <p class="mt-1"><span class="font-medium text-slate-800">Created by:</span> {{ inv.created_by_name || '—' }}</p>
                            <p v-if="inv.notes" class="mt-2 text-[12px] italic text-slate-700">{{ inv.notes }}</p>
                        </div>
                    </div>
                </div>

                <div class="px-6 py-6 sm:px-8">
                    <p class="mb-4 text-[10px] font-bold uppercase tracking-[0.12em] text-slate-400">Items &amp; Services</p>
                    <div class="-mx-2 overflow-x-auto sm:mx-0">
                        <table class="w-full min-w-[520px] border-collapse text-left text-[13px]">
                            <thead>
                                <tr class="border-b-2 border-slate-200 bg-slate-50">
                                    <th class="px-2 py-3 text-[10px] font-bold uppercase tracking-wide text-slate-500">S.No.</th>
                                    <th class="px-2 py-3 text-[10px] font-bold uppercase tracking-wide text-slate-500">Description</th>
                                    <th class="px-2 py-3 text-center text-[10px] font-bold uppercase tracking-wide text-slate-500">Qty</th>
                                    <th class="px-2 py-3 text-right text-[10px] font-bold uppercase tracking-wide text-slate-500">Rate</th>
                                    <th class="px-2 py-3 text-right text-[10px] font-bold uppercase tracking-wide text-slate-500">Amount</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="(item, idx) in items" :key="idx" class="border-b border-slate-100">
                                    <td class="px-2 py-3 text-[12px] text-slate-500">{{ idx + 1 }}</td>
                                    <td class="px-2 py-3 font-medium text-slate-900">{{ item.item_name || '' }}</td>
                                    <td class="px-2 py-3 text-center tabular-nums text-slate-800">{{ Number(item.qty ?? 0) }}</td>
                                    <td class="px-2 py-3 text-right tabular-nums text-slate-800">{{ money(item.selling_price ?? 0) }}</td>
                                    <td class="px-2 py-3 text-right font-semibold tabular-nums text-slate-900">{{ money(item.total ?? 0) }}</td>
                                </tr>
                                <tr v-if="!items.length">
                                    <td colspan="5" class="px-2 py-8 text-center text-slate-400">No line items.</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="border-t border-slate-100 px-6 py-6 sm:px-8">
                    <div class="ml-auto max-w-md space-y-2">
                        <div class="flex justify-between text-[13px] text-slate-600">
                            <span>Subtotal</span>
                            <span class="font-semibold tabular-nums text-slate-900">{{ money(inv.subtotal ?? 0) }}</span>
                        </div>
                        <div v-if="gstPositive" class="flex justify-between text-[13px] text-slate-600">
                            <span>GST</span>
                            <span class="font-semibold tabular-nums text-slate-900">{{ money(inv.gst_amount ?? 0) }}</span>
                        </div>
                        <div class="flex justify-between border-t border-slate-200 pt-3 text-lg font-extrabold text-slate-900">
                            <span>Total</span>
                            <span class="tabular-nums text-emerald-700">{{ money(inv.final_total ?? 0) }}</span>
                        </div>
                    </div>
                </div>

                <div v-if="payments.length" class="border-t border-emerald-100 bg-emerald-50/60 px-6 py-5 sm:px-8">
                    <p class="mb-3 text-[10px] font-bold uppercase tracking-[0.12em] text-emerald-800">Payments Received</p>
                    <div class="space-y-2">
                        <div v-for="(pay, pi) in payments" :key="pi" class="flex flex-wrap justify-between gap-2 text-[13px] text-slate-600">
                            <span>
                                {{ payDate(pay.created_at) }} · {{ paymentModeLabel(pay.payment_mode) }} · {{ pay.payment_type || '' }}
                            </span>
                            <span class="font-bold tabular-nums text-slate-900">{{ money(pay.amount ?? 0) }}</span>
                        </div>
                    </div>
                </div>

                <div class="mx-6 mb-8 rounded-xl border border-slate-200 bg-slate-50 px-4 py-5 sm:mx-8" :class="p.chromeTw?.balanceCard">
                    <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                        <p class="text-[14px] font-bold" :class="p.chromeTw?.balanceLabel">{{ p.balanceLabel }}</p>
                        <p class="text-2xl font-extrabold tabular-nums sm:text-3xl" :class="p.chromeTw?.balanceAmount">{{ p.balanceAmountDisplay }}</p>
                    </div>
                </div>

                <footer class="border-t border-slate-100 px-6 py-6 text-center text-[13px] text-slate-600 sm:px-8">
                    <p class="font-bold text-slate-900">{{ cs.invoice_footer || '' }}</p>
                    <p v-if="cs.phone" class="mt-2 text-[11px] text-slate-400">For support: {{ cs.phone }}</p>
                </footer>
            </article>
        </div>
    </div>
</template>
