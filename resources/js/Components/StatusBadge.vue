<script setup>
import { computed } from 'vue';
import { statusToneClass, statusVariant } from '../lib/statusTokens';

const props = defineProps({
    status: { type: String, default: '' },
    label: { type: String, default: '' },
});

const tone = computed(() => statusVariant(props.status));
const text = computed(() => props.label || props.status || '—');
const cls = computed(() => statusToneClass[tone.value] || statusToneClass.default);
</script>

<template>
    <span class="inline-flex items-center rounded-full px-2 py-0.5 text-[11px] font-semibold" :class="cls">
        {{ text }}
    </span>
</template>
