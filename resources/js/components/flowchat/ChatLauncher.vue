<script setup>
import { ref } from 'vue';
import ChatPanel from './ChatPanel.vue';

const open = ref(false);
</script>

<template>
    <div class="fixed bottom-5 right-5 z-[244]">
        <button
            type="button"
            class="flex h-14 w-14 items-center justify-center rounded-full border border-sky-500/30 bg-sky-500/20 text-xl text-sky-100 shadow-lg transition hover:scale-105"
            @click="open = true"
            aria-label="Open FlowChat"
        >
            💬
        </button>
    </div>

    <ChatPanel v-if="open" @close="open = false" />
</template>
