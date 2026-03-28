<script setup>
import { Link, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import AppShell from '../../Layouts/AppShell.vue';

const page = usePage();
const p = computed(() => page.props);

const internalUrls = computed(() => p.value.internalUrls || {});

const form = useForm({
    cust_name: '',
    cust_mobile: '',
    payment_mode: 'cash',
    gst_enabled: false,
    notes: '',
    item_name: [''],
    item_qty: [1],
    item_price: [''],
    item_vendor: [''],
    item_cost: [''],
});

const payLabels = { cash: 'Cash', gpay: 'GPay', neft: 'NEFT', n_a: 'N/A' };

function fmt(n) {
    return new Intl.NumberFormat('en-IN', { minimumFractionDigits: 0, maximumFractionDigits: 2 }).format(Number(n) || 0);
}

const subtotal = computed(() => {
    let s = 0;
    form.item_name.forEach((_, i) => {
        const q = Number(form.item_qty[i]) || 0;
        const price = Number(form.item_price[i]) || 0;
        s += q * price;
    });

    return s;
});

const vendorTotal = computed(() => {
    let v = 0;
    form.item_name.forEach((_, i) => {
        const q = Number(form.item_qty[i]) || 0;
        const c = Number(form.item_cost[i]) || 0;
        v += q * c;
    });

    return v;
});

const gstAmount = computed(() => (form.gst_enabled ? subtotal.value * 0.18 : 0));
const finalTotal = computed(() => subtotal.value + gstAmount.value);
const profit = computed(() => subtotal.value - vendorTotal.value);
const profitMarginPct = computed(() => {
    if (vendorTotal.value <= 0) {
        return null;
    }

    return ((profit.value / vendorTotal.value) * 100).toFixed(1);
});

const itemCount = computed(() => {
    let c = 0;
    form.item_name.forEach((_, i) => {
        const q = Number(form.item_qty[i]) || 0;
        const price = Number(form.item_price[i]) || 0;
        if (q > 0 && price > 0) {
            c += 1;
        }
    });

    return c;
});

function lineTotalAt(i) {
    const q = Number(form.item_qty[i]) || 0;
    const price = Number(form.item_price[i]) || 0;

    return q * price;
}

function addRow() {
    form.item_name.push('');
    form.item_qty.push(1);
    form.item_price.push('');
    form.item_vendor.push('');
    form.item_cost.push('');
}

function removeRow(i) {
    if (form.item_name.length <= 1) {
        return;
    }
    form.item_name.splice(i, 1);
    form.item_qty.splice(i, 1);
    form.item_price.splice(i, 1);
    form.item_vendor.splice(i, 1);
    form.item_cost.splice(i, 1);
}

function submitBill() {
    let ok = false;
    form.item_name.forEach((name, i) => {
        const n = String(name || '').trim();
        const price = Number(form.item_price[i]) || 0;
        if (n && price > 0) {
            ok = true;
        }
    });
    if (!ok) {
        window.alert('Please add at least one item with a selling price.');

        return;
    }
    form.post(internalUrls.value.quickBillStore || '/invoices/quick-bill', { preserveScroll: true });
}

const payModeLabel = ref(payLabels[form.payment_mode] || 'Cash');
watch(
    () => form.payment_mode,
    (v) => {
        payModeLabel.value = payLabels[v] || v || 'Cash';
    },
);
</script>

<template>
    <AppShell title="Quick Bill">
        <div class="space-y-6">
            <nav class="flex flex-wrap items-center gap-2 text-[11px] text-[var(--muted)]">
                <Link :href="p.breadcrumbRootUrl" class="hover:text-[var(--text)]">{{ p.breadcrumbRootLabel }}</Link>
                <span aria-hidden="true">/</span>
                <Link :href="internalUrls.invoicesIndex || '/invoices'" class="hover:text-[var(--text)]">Invoices</Link>
                <span aria-hidden="true">/</span>
                <span class="text-[var(--text)]">Quick Bill</span>
            </nav>

            <div v-if="page.props.flash?.error" class="rounded-lg border border-red-500/35 bg-red-500/10 px-4 py-3 text-[13px] text-red-100" role="alert">
                {{ page.props.flash.error }}
            </div>

            <header class="border-b border-[var(--border)] pb-4">
                <h1 class="text-lg font-bold text-[var(--text)]">Quick Bill</h1>
                <p class="mt-1 text-[12px] text-[var(--muted)]">GC walk-in · Instant invoice</p>
            </header>

            <form class="space-y-6" @submit.prevent="submitBill">
                <div class="grid gap-6 lg:grid-cols-[1fr_min(100%,320px)] lg:items-start">
                    <div class="space-y-6">
                        <section class="rounded-2xl border border-[var(--border)] bg-[var(--surface)] p-5 shadow-sm">
                            <h2 class="text-[13px] font-bold text-[var(--text)]">Customer</h2>
                            <p class="mt-1 text-[11px] text-[var(--muted)]">Name required · Mobile links to existing record when it matches</p>
                            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                                <div>
                                    <label class="mb-1 block text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Name <span class="text-red-400">*</span></label>
                                    <input
                                        v-model="form.cust_name"
                                        type="text"
                                        required
                                        autofocus
                                        class="w-full rounded-xl border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)] outline-none focus:border-[var(--accent)]"
                                        placeholder="e.g. Ravi Kumar"
                                    />
                                    <p v-if="form.errors.cust_name" class="mt-1 text-[11px] text-red-400">{{ form.errors.cust_name }}</p>
                                </div>
                                <div>
                                    <label class="mb-1 block text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Mobile</label>
                                    <input
                                        v-model="form.cust_mobile"
                                        type="text"
                                        maxlength="15"
                                        class="w-full rounded-xl border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)] outline-none focus:border-[var(--accent)]"
                                        placeholder="10-digit number"
                                    />
                                </div>
                            </div>
                        </section>

                        <section class="rounded-2xl border border-[var(--border)] bg-[var(--surface)] p-5 shadow-sm">
                            <h2 class="text-[13px] font-bold text-[var(--text)]">Items / Services</h2>
                            <p class="mt-1 text-[11px] text-[var(--muted)]">Vendor cost is internal only — not printed on the customer PDF</p>
                            <div class="mt-3 rounded-xl border border-amber-500/25 bg-amber-500/10 px-3 py-2 text-[11px] leading-relaxed text-amber-100/95">
                                Vendor fields are optional; accountant can fill later.
                            </div>

                            <div class="-mx-2 mt-4 flowos-data-table__scroll">
                                <table class="w-full min-w-[640px] border-collapse text-[12px]">
                                    <thead>
                                        <tr class="border-b border-[var(--border)] text-left text-[10px] font-bold uppercase tracking-wide text-[var(--muted)]">
                                            <th class="px-2 py-2">Item</th>
                                            <th class="w-16 px-2 py-2">Qty</th>
                                            <th class="w-24 px-2 py-2">Sell ₹</th>
                                            <th class="w-28 px-2 py-2">Vendor</th>
                                            <th class="w-24 px-2 py-2">Cost ₹</th>
                                            <th class="w-20 px-2 py-2 text-right">Line</th>
                                            <th class="w-10 px-2 py-2" />
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr v-for="(_, i) in form.item_name" :key="i" class="item-row border-b border-[var(--border)]/50">
                                            <td class="px-2 py-2 align-top">
                                                <input
                                                    v-model="form.item_name[i]"
                                                    type="text"
                                                    class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-2 py-1.5 text-[12px]"
                                                    placeholder="Item or service"
                                                />
                                            </td>
                                            <td class="px-2 py-2 align-top">
                                                <input
                                                    v-model.number="form.item_qty[i]"
                                                    type="number"
                                                    min="1"
                                                    class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-2 py-1.5 text-center text-[12px]"
                                                />
                                            </td>
                                            <td class="px-2 py-2 align-top">
                                                <input
                                                    v-model="form.item_price[i]"
                                                    type="number"
                                                    min="0"
                                                    step="0.01"
                                                    class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-2 py-1.5 text-[12px]"
                                                />
                                            </td>
                                            <td class="px-2 py-2 align-top">
                                                <input
                                                    v-model="form.item_vendor[i]"
                                                    type="text"
                                                    class="w-full rounded-lg border border-amber-500/20 bg-amber-500/5 px-2 py-1.5 text-[12px]"
                                                    placeholder="Vendor"
                                                />
                                            </td>
                                            <td class="px-2 py-2 align-top">
                                                <input
                                                    v-model="form.item_cost[i]"
                                                    type="number"
                                                    min="0"
                                                    step="0.01"
                                                    class="w-full rounded-lg border border-amber-500/20 bg-amber-500/5 px-2 py-1.5 text-[12px]"
                                                />
                                            </td>
                                            <td class="px-2 py-2 text-right align-middle text-[12px] font-bold text-[var(--accent)]">₹{{ fmt(lineTotalAt(i)) }}</td>
                                            <td class="px-2 py-2 align-middle">
                                                <button
                                                    type="button"
                                                    class="remove-row rounded p-1 text-[var(--muted)] hover:bg-red-500/15 hover:text-red-300"
                                                    aria-label="Remove row"
                                                    @click="removeRow(i)"
                                                >
                                                    ✕
                                                </button>
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                            <button
                                type="button"
                                class="mt-3 w-full rounded-xl border border-dashed border-[var(--accent-border)] bg-transparent py-2 text-[12px] font-semibold text-[var(--accent)] hover:bg-[var(--accent)]/10"
                                @click="addRow"
                            >
                                + Add item
                            </button>
                            <p v-if="form.errors.item_name" class="mt-2 text-[11px] text-red-400">{{ form.errors.item_name }}</p>
                        </section>

                        <section class="rounded-2xl border border-[var(--border)] bg-[var(--surface)] p-5 shadow-sm">
                            <h2 class="text-[13px] font-bold text-[var(--text)]">Payment &amp; GST</h2>
                            <p class="mt-3 mb-2 text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Payment mode</p>
                            <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
                                <label
                                    v-for="opt in [
                                        ['cash', 'Cash'],
                                        ['gpay', 'GPay'],
                                        ['neft', 'NEFT'],
                                        ['n_a', 'N/A'],
                                    ]"
                                    :key="opt[0]"
                                    class="pay-btn flex cursor-pointer flex-col items-center rounded-xl border px-2 py-3 text-center transition"
                                    :class="
                                        form.payment_mode === opt[0]
                                            ? 'border-[var(--accent)] bg-[var(--accent)]/15 ring-1 ring-[var(--accent-border)]'
                                            : 'border-[var(--border)] bg-[var(--surface2)] hover:border-[var(--accent-border)]'
                                    "
                                >
                                    <input v-model="form.payment_mode" type="radio" name="payment_mode" :value="opt[0]" class="sr-only" />
                                    <span class="text-[11px] font-bold">{{ opt[1] }}</span>
                                </label>
                            </div>

                            <label class="mt-5 flex cursor-pointer items-center justify-between rounded-xl border border-[var(--border)] bg-[var(--surface2)] px-4 py-3">
                                <span>
                                    <span class="block text-[13px] font-semibold text-[var(--text)]">GST @ 18%</span>
                                    <span class="text-[11px] text-[var(--muted)]">CGST 9% + SGST 9%</span>
                                </span>
                                <input v-model="form.gst_enabled" type="checkbox" name="gst_enabled" :true-value="true" :false-value="false" class="peer sr-only" />
                                <span
                                    class="relative h-[22px] w-[42px] shrink-0 rounded-full bg-[var(--border)] transition peer-checked:bg-emerald-500 after:absolute after:left-[3px] after:top-[3px] after:h-4 after:w-4 after:rounded-full after:bg-white after:transition peer-checked:after:translate-x-5"
                                />
                            </label>

                            <div class="mt-4">
                                <label class="mb-1 block text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Notes (optional)</label>
                                <input
                                    v-model="form.notes"
                                    type="text"
                                    name="notes"
                                    class="w-full rounded-xl border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px]"
                                    placeholder="e.g. Exchange item"
                                />
                            </div>
                        </section>
                    </div>

                    <aside class="lg:sticky lg:top-24">
                        <div class="rounded-2xl border border-cyan-500/25 bg-gradient-to-br from-cyan-500/10 to-[var(--surface)] p-5 shadow-sm">
                            <div class="flex items-center gap-3 border-b border-cyan-500/15 pb-4">
                                <div
                                    class="flex h-10 w-10 items-center justify-center rounded-xl bg-gradient-to-br from-[var(--accent-secondary)] to-[var(--accent)] text-neutral-900"
                                >
                                    📄
                                </div>
                                <div>
                                    <p class="text-[14px] font-extrabold text-[var(--text)]">Bill summary</p>
                                    <p class="text-[11px] text-[var(--muted)]">Live total</p>
                                </div>
                            </div>
                            <div class="mt-4 rounded-xl border border-cyan-500/20 bg-cyan-500/5 py-6 text-center">
                                <p class="text-[10px] font-bold uppercase tracking-wider text-[var(--muted)]">Total amount</p>
                                <p class="mt-2 text-3xl font-extrabold tabular-nums text-emerald-200">
                                    <span class="text-xl text-[var(--muted)]">₹</span>{{ fmt(finalTotal) }}
                                </p>
                            </div>
                            <div class="mt-4 space-y-2 text-[12px]">
                                <div class="flex justify-between rounded-lg bg-[var(--surface2)]/80 px-3 py-2">
                                    <span class="text-[var(--muted)]">Subtotal</span>
                                    <span class="font-semibold tabular-nums text-[var(--text)]">₹{{ fmt(subtotal) }}</span>
                                </div>
                                <div
                                    class="justify-between rounded-lg bg-[var(--surface2)]/80 px-3 py-2"
                                    :class="form.gst_enabled ? 'flex' : 'hidden'"
                                >
                                    <span class="text-[var(--muted)]">GST (18%)</span>
                                    <span class="font-semibold tabular-nums text-amber-200">₹{{ fmt(gstAmount) }}</span>
                                </div>
                                <div
                                    class="justify-between rounded-lg bg-[var(--surface2)]/80 px-3 py-2"
                                    :class="vendorTotal > 0 ? 'flex' : 'hidden'"
                                >
                                    <span class="text-[var(--muted)]">Profit (internal)</span>
                                    <span
                                        class="font-semibold tabular-nums"
                                        :style="{ color: profit >= 0 ? '#6ee7b7' : '#fca5a5' }"
                                    >
                                        ₹{{ fmt(profit) }}{{ profitMarginPct != null ? `  (${profitMarginPct}%)` : '' }}
                                    </span>
                                </div>
                                <div class="flex justify-between rounded-lg bg-[var(--surface2)]/80 px-3 py-2">
                                    <span class="text-[var(--muted)]">Payment</span>
                                    <span class="font-semibold text-[var(--text)]">{{ payModeLabel }}</span>
                                </div>
                            </div>
                            <p class="mt-3 text-center text-[10px] text-[var(--muted)]">{{ itemCount }} item{{ itemCount !== 1 ? 's' : '' }}</p>
                            <button
                                type="submit"
                                :disabled="form.processing"
                                class="mt-4 flex w-full items-center justify-center gap-2 rounded-xl bg-gradient-to-r from-[var(--accent-secondary)] to-[var(--accent)] py-3.5 text-[14px] font-extrabold text-neutral-900 shadow-lg transition hover:brightness-105 disabled:opacity-60"
                            >
                                Bill &amp; continue
                            </button>
                        </div>
                    </aside>
                </div>
            </form>
        </div>
    </AppShell>
</template>
