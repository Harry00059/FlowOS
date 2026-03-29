<script setup>
import { computed } from 'vue';
import { DIVISION_SECTION_ORDER, panelAccentForDivisionCode } from '../lib/adminDashboardUi';

const props = defineProps({
    /** @type {import('vue').PropType<Array<Record<string, unknown>>>} */
    divisionCards: { type: Array, default: () => [] },
});

const ordered = computed(() => {
    const list = [...props.divisionCards];
    const rank = (k) => {
        const i = DIVISION_SECTION_ORDER.indexOf(String(k || '').toLowerCase());

        return i === -1 ? 99 : i;
    };

    return list.sort((a, b) => rank(a.code_key) - rank(b.code_key));
});

/** Synthetic 7-point trend from totals (visual only; no extra API). */
function series(jobCount, pending) {
    const jc = Math.max(0, Number(jobCount) || 0);
    const pe = Math.max(0, Number(pending) || 0);
    const active = Math.max(jc - pe, 0);
    const raw = [
        pe * 0.35 + active * 0.05,
        pe * 0.55 + active * 0.12,
        pe,
        pe * 0.85 + active * 0.18,
        active * 0.28 + pe * 0.35,
        jc * 0.32 + pe * 0.22,
        Math.max(0.08, pe * 0.72 + active * 0.14),
    ];
    const mx = Math.max(...raw, 0.001);

    return raw.map((v) => v / mx);
}

function polylinePoints(vals) {
    const n = vals.length;
    const w = 100;
    const h = 20;
    const padX = 2;
    const padY = 3;
    const span = n > 1 ? n - 1 : 1;

    return vals
        .map((v, i) => {
            const x = padX + (i / span) * (w - padX * 2);
            const y = h - padY - v * (h - padY * 2);

            return `${x.toFixed(2)},${y.toFixed(2)}`;
        })
        .join(' ');
}

function strokeColor(codeKey) {
    return panelAccentForDivisionCode(codeKey).head;
}
</script>

<template>
    <p v-if="!ordered.length" class="text-[11px] leading-relaxed text-[var(--muted)]">No division data.</p>
    <div v-else class="flowos-div-spark grid gap-3 sm:grid-cols-2">
        <div
            v-for="d in ordered"
            :key="d.id"
            class="flowos-div-spark__row flex min-w-0 flex-col gap-1.5 rounded-lg border border-[var(--border)]/50 bg-black/[0.12] px-2.5 py-2"
        >
            <div class="flex items-baseline justify-between gap-2">
                <span class="text-[9px] font-bold uppercase tracking-wider text-[var(--muted)]">{{ d.short_code }}</span>
                <span class="truncate text-[10px] font-medium leading-tight text-[var(--text)]">{{ d.name }}</span>
            </div>
            <svg
                class="flowos-div-spark__svg h-[22px] w-full overflow-visible"
                viewBox="0 0 100 20"
                preserveAspectRatio="none"
                aria-hidden="true"
            >
                <defs>
                    <linearGradient :id="`spark-glow-${d.id}`" x1="0%" y1="0%" x2="100%" y2="0%">
                        <stop offset="0%" :stop-color="strokeColor(d.code_key)" stop-opacity="0.15" />
                        <stop offset="50%" :stop-color="strokeColor(d.code_key)" stop-opacity="0.85" />
                        <stop offset="100%" :stop-color="strokeColor(d.code_key)" stop-opacity="0.35" />
                    </linearGradient>
                </defs>
                <polyline
                    fill="none"
                    :stroke="`url(#spark-glow-${d.id})`"
                    stroke-width="2.25"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                    class="flowos-div-spark__line"
                    :points="polylinePoints(series(d.job_count, d.pending_count))"
                />
            </svg>
            <div class="flex justify-between gap-2 text-[9px] tabular-nums text-[var(--muted)]">
                <span>Jobs {{ d.job_count }}</span>
                <span class="text-amber-200/90">Pending {{ d.pending_count }}</span>
            </div>
        </div>
    </div>
</template>
