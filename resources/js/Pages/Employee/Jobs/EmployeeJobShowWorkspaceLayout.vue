<script setup>
/**
 * Job show: fixed viewport block with header chrome + single scroll pane for the two-column grid.
 * Mobile bottom action bar stays outside (sibling in Show.vue).
 */
</script>

<template>
    <div
        class="flowos-job-show-workspace flex max-h-[min(calc(100dvh-8.5rem),900px)] min-h-0 flex-col overflow-hidden sm:max-h-[min(calc(100dvh-7rem),940px)] lg:max-h-[min(calc(100dvh-6.5rem),980px)]"
    >
        <div class="flowos-job-show-workspace__header shrink-0 space-y-4 pb-3">
            <slot name="header" />
        </div>
        <div
            class="flowos-job-show-workspace__scroll thin-scroll-jobs min-h-[200px] flex-1 overflow-x-hidden overflow-y-auto overscroll-y-contain pb-[calc(5.5rem+env(safe-area-inset-bottom,0px))] lg:pb-4"
            tabindex="0"
            role="region"
            aria-label="Job details"
        >
            <div class="mx-auto max-w-6xl">
                <slot />
            </div>
        </div>
    </div>
</template>

<style scoped>
.thin-scroll-jobs {
    scrollbar-width: thin;
    scrollbar-color: color-mix(in srgb, var(--muted) 45%, transparent) transparent;
}

.thin-scroll-jobs::-webkit-scrollbar {
    width: 8px;
}

.thin-scroll-jobs::-webkit-scrollbar-thumb {
    border-radius: 999px;
    background: color-mix(in srgb, var(--muted) 40%, transparent);
}

.thin-scroll-jobs::-webkit-scrollbar-track {
    background: transparent;
}
</style>
