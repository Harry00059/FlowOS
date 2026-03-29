<script setup>
/**
 * Admin Jobs: one primary scroll region (table) with filters/chrome fixed above and pagination below.
 * Neutralizes DataTable’s inner max-height scroll via :deep(.table-fade-bottom) — DataTable source unchanged.
 */
</script>

<template>
    <div
        class="flowos-admin-jobs-workspace flex max-h-[min(calc(100dvh-8.25rem),880px)] min-h-0 flex-col overflow-hidden sm:max-h-[min(calc(100dvh-6.5rem),920px)] lg:max-h-[min(calc(100dvh-6rem),960px)]"
    >
        <div class="flowos-admin-jobs-workspace__header shrink-0 space-y-4 pb-3">
            <slot name="header" />
        </div>
        <div
            class="flowos-admin-jobs-workspace__scroll thin-scroll min-h-[180px] flex-1 overflow-x-auto overflow-y-auto overscroll-y-contain rounded-[var(--radius-lg)] border border-[var(--border)]/50 bg-[var(--surface)]/40 shadow-[inset_0_1px_0_0_rgba(255,255,255,0.04)]"
            tabindex="0"
            role="region"
            aria-label="Jobs table"
        >
            <div class="p-1 sm:p-2">
                <slot />
            </div>
        </div>
        <div class="flowos-admin-jobs-workspace__footer shrink-0">
            <slot name="footer" />
        </div>
    </div>
</template>

<style scoped>
/* Let the workspace pane own vertical scroll; DataTable’s inner wrapper stays uncapped */
.flowos-admin-jobs-workspace__scroll :deep(div.table-fade-bottom) {
    max-height: none !important;
    overflow: visible !important;
}

.flowos-admin-jobs-workspace__scroll :deep(.data-surface) {
    overflow: visible !important;
}

.thin-scroll {
    scrollbar-width: thin;
    scrollbar-color: color-mix(in srgb, var(--muted) 45%, transparent) transparent;
}

.thin-scroll::-webkit-scrollbar {
    width: 8px;
    height: 8px;
}

.thin-scroll::-webkit-scrollbar-thumb {
    border-radius: 999px;
    background: color-mix(in srgb, var(--muted) 40%, transparent);
}

.thin-scroll::-webkit-scrollbar-track {
    background: transparent;
}
</style>
