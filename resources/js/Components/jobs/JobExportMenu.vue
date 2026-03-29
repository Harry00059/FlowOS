<script setup>
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({
    pdfUrl: { type: String, default: '' },
    printUrl: { type: String, default: '' },
    shareUrl: { type: String, default: '' },
    waNumber: { type: String, default: '' },
    primaryInvoice: { type: Object, default: null },
    invoiceListUrl: { type: String, required: true },
});

const waInvoiceHref = computed(() => {
    if (!props.shareUrl || !props.waNumber) {
        return '';
    }
    const inv = props.primaryInvoice?.invoice_number ?? '';
    const text = `Invoice ${inv} — ${props.shareUrl}`;

    return `https://wa.me/${props.waNumber}?text=${encodeURIComponent(text)}`;
});

const hasAny = computed(
    () => !!(props.pdfUrl || props.printUrl || waInvoiceHref.value || props.invoiceListUrl),
);
</script>

<template>
    <details v-if="hasAny" class="relative">
        <summary
            class="cursor-pointer list-none rounded-lg border border-[var(--border)] px-3 py-2 text-[12px] font-semibold text-[var(--text)] transition hover:border-amber-500/35 [&::-webkit-details-marker]:hidden"
        >
            <span class="inline-flex items-center gap-1.5">
                Export &amp; share
                <span class="text-[10px] text-[var(--muted)]">▾</span>
            </span>
        </summary>
        <div
            class="absolute left-0 top-full z-20 mt-1 min-w-[200px] rounded-xl border border-[var(--border)] bg-[var(--surface)] py-1 shadow-lg transition-opacity duration-200"
        >
            <a
                v-if="pdfUrl"
                :href="pdfUrl"
                target="_blank"
                rel="noopener"
                class="block px-3 py-2 text-[12px] text-[var(--text)] no-underline hover:bg-white/[0.06]"
                >Open PDF</a
            >
            <a
                v-if="printUrl"
                :href="printUrl"
                target="_blank"
                rel="noopener"
                class="block px-3 py-2 text-[12px] text-[var(--text)] no-underline hover:bg-white/[0.06]"
                >Open invoice</a
            >
            <a
                v-if="waInvoiceHref"
                :href="waInvoiceHref"
                target="_blank"
                rel="noopener"
                class="block px-3 py-2 text-[12px] text-emerald-200 no-underline hover:bg-emerald-500/10"
                >WhatsApp invoice</a
            >
            <Link
                :href="invoiceListUrl"
                class="block px-3 py-2 text-[12px] text-[var(--text)] no-underline hover:bg-white/[0.06]"
                >Invoice list</Link
            >
        </div>
    </details>
</template>
