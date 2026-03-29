<script setup>
defineProps({
    showMoney: { type: Boolean, default: true },
    showQc: { type: Boolean, default: false },
});

function go(id) {
    const el = document.getElementById(id);
    if (el) {
        el.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
}
</script>

<template>
    <nav
        class="no-scrollbar flex flex-wrap gap-1.5 rounded-xl border border-[var(--border)]/60 bg-[var(--surface)]/90 px-2 py-2 text-[11px] font-semibold text-[var(--muted)] shadow-sm backdrop-blur-sm transition-colors duration-200 lg:sticky lg:top-2 lg:z-[4]"
        aria-label="On this page"
    >
        <button type="button" class="rounded-lg px-2.5 py-1 transition hover:bg-white/[0.06] hover:text-[var(--text)]" @click="go('job-sec-overview')">
            Overview
        </button>
        <button
            v-if="showMoney"
            type="button"
            class="rounded-lg px-2.5 py-1 transition hover:bg-white/[0.06] hover:text-[var(--text)]"
            @click="go('job-sec-money')"
        >
            Money
        </button>
        <button
            v-if="showQc"
            type="button"
            class="rounded-lg px-2.5 py-1 transition hover:bg-white/[0.06] hover:text-[var(--text)]"
            @click="go('job-sec-qc')"
        >
            QC
        </button>
        <button type="button" class="rounded-lg px-2.5 py-1 transition hover:bg-white/[0.06] hover:text-[var(--text)]" @click="go('job-sec-timeline')">
            Timeline
        </button>
        <button type="button" class="rounded-lg px-2.5 py-1 transition hover:bg-white/[0.06] hover:text-[var(--text)]" @click="go('fcJobChatCard')">
            Chat
        </button>
    </nav>
</template>
