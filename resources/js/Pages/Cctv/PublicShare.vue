<script setup>
import { Head } from '@inertiajs/vue3';
import { computed, onMounted } from 'vue';
import '../../../css/cctv-public-share.css';

const props = defineProps({
    q: { type: Object, required: true },
    items: { type: Array, default: () => [] },
    sc: { type: Object, required: true },
    company: { type: Object, default: () => ({}) },
    isPrint: { type: Boolean, default: false },
});

function money(n) {
    return `₹${Number(n || 0).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
}

const createdLabel = computed(() => {
    const raw = props.q.created_at;
    if (!raw) {
        return new Date().toLocaleDateString('en-IN', { day: '2-digit', month: 'short', year: 'numeric' });
    }
    return new Date(raw).toLocaleDateString('en-IN', { day: '2-digit', month: 'short', year: 'numeric' });
});

const validityNote = computed(() => {
    if (props.q.valid_until) {
        return `Valid until ${new Date(props.q.valid_until).toLocaleDateString('en-IN', { day: '2-digit', month: 'short', year: 'numeric' })}`;
    }
    return 'Valid for 7 days from date of quotation';
});

function printDoc() {
    window.print();
}

onMounted(() => {
    if (props.isPrint) {
        setTimeout(printDoc, 350);
    }
});
</script>

<template>
    <div class="flowos-public-page min-h-screen bg-[var(--surface)]">
        <Head :title="`CCTV Quotation ${q.estimate_no} — ${company.company_name || 'SST Ventures'}`" />

        <div class="cctv-share-wrap">
            <div class="cctv-share-bar">
                <span class="cctv-share-bar-title">{{ company.company_name }} — CCTV Quotation {{ q.estimate_no }}</span>
                <button type="button" class="cctv-btn-pdf" @click="printDoc">Print / Save as PDF</button>
            </div>

            <div class="cctv-inv">
                <div class="cctv-inv-header">
                    <div class="cctv-inv-brand">
                        <div class="cctv-inv-company">{{ company.company_name }}</div>
                        <div class="cctv-inv-division">CCTV · IT Service · GC Division</div>
                        <div class="cctv-inv-contact">
                            <span style="white-space: pre-line">{{ company.address || '' }}</span>
                            <template v-if="company.phone"><template v-if="company.address"> · </template>{{ company.phone }}</template>
                        </div>
                    </div>
                    <div class="cctv-inv-meta">
                        <div class="cctv-inv-doctype">Quotation</div>
                        <div class="cctv-inv-number">{{ q.estimate_no }}</div>
                        <div class="cctv-inv-date">Date: {{ createdLabel }}</div>
                        <div class="cctv-inv-status" :style="{ background: sc.bg, color: sc.color }">{{ sc.label }}</div>
                    </div>
                </div>

                <div class="cctv-inv-billto">
                    <div>
                        <div class="cctv-inv-billto-label">Customer</div>
                        <div class="cctv-inv-billto-name">{{ q.customer_name || '—' }}</div>
                        <div class="cctv-inv-billto-detail">
                            <template v-if="q.mobile">{{ q.mobile }}</template>
                            <template v-if="q.area"><template v-if="q.mobile"> · </template>{{ q.area }}</template>
                        </div>
                    </div>
                    <div>
                        <div class="cctv-inv-billto-label">Job details</div>
                        <div class="cctv-inv-billto-name">{{ q.job_number || '—' }}</div>
                        <div class="cctv-inv-billto-detail">{{ q.service_type || '' }}</div>
                    </div>
                </div>

                <div class="cctv-inv-items">
                    <div class="cctv-inv-items-title">Items &amp; services</div>
                    <table class="cctv-inv-table">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Description</th>
                                <th>Type</th>
                                <th class="cctv-th-num">Qty</th>
                                <th class="cctv-th-num">Rate</th>
                                <th class="cctv-th-num">Amount</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="(it, idx) in items" :key="idx">
                                <td class="cctv-td-sno">{{ idx + 1 }}</td>
                                <td>{{ it.description }}</td>
                                <td>{{ (it.item_type || 'equipment').toString().replace(/^\w/, (c) => c.toUpperCase()) }}</td>
                                <td class="cctv-td-num">{{ it.qty }}</td>
                                <td class="cctv-td-num">{{ money(it.selling_price) }}</td>
                                <td class="cctv-td-num">{{ money(Number(it.qty) * Number(it.selling_price)) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div class="cctv-inv-totals">
                    <table class="cctv-inv-totals-table">
                        <tr>
                            <td class="cctv-tlbl">Subtotal</td>
                            <td class="cctv-tval">{{ money(q.total_selling) }}</td>
                        </tr>
                        <tr v-if="Number(q.margin_amount || 0) > 0">
                            <td class="cctv-tlbl">Margin ({{ q.margin_pct }}%)</td>
                            <td class="cctv-tval text-emerald-600">{{ money(q.margin_amount) }}</td>
                        </tr>
                        <tr class="cctv-tfinal">
                            <td class="cctv-tlbl">Grand total</td>
                            <td class="cctv-tval">{{ money(q.total_selling) }}</td>
                        </tr>
                    </table>
                </div>

                <div class="cctv-inv-payments">
                    <div class="cctv-inv-payments-title">Payment summary</div>
                    <div class="cctv-inv-payment-row"><span>Advance received</span><span class="font-semibold text-emerald-600">{{ money(q.advance) }}</span></div>
                    <div class="cctv-inv-payment-row"><span>Balance due</span><span class="font-bold text-amber-600">{{ money(q.balance) }}</span></div>
                </div>

                <div class="cctv-inv-balance">
                    <div>
                        <div class="cctv-inv-balance-label">Amount due</div>
                        <div class="cctv-inv-balance-paid">{{ validityNote }}</div>
                    </div>
                    <div class="cctv-inv-balance-amount">{{ money(q.balance) }}</div>
                </div>

                <div v-if="q.notes" class="cctv-inv-items pb-4 pt-0">
                    <div class="cctv-inv-items-title">Notes</div>
                    <div class="text-[13px] leading-relaxed text-slate-700">{{ q.notes }}</div>
                </div>

                <div class="cctv-inv-footer">
                    <div class="cctv-inv-footer-note">Thank you for considering {{ company.company_name }}. We look forward to serving you.</div>
                    <div class="cctv-inv-footer-brand">{{ company.company_name }}</div>
                </div>
            </div>
        </div>
    </div>
</template>
