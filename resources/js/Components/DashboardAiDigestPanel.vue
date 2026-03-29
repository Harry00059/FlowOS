<script setup>
import { computed, onMounted, ref } from 'vue';
import { fetchDashboardDigest } from '../lib/dashboardAiApi';

const props = defineProps({
    /** @type {import('vue').PropType<Record<string, unknown>>} */
    context: { type: Object, required: true },
    title: { type: String, default: 'AI briefing' },
    subtitle: {
        type: String,
        default: 'Short narrative from your dashboard numbers. Optional question below refines the reply when AI is enabled.',
    },
});

const digest = ref('');
const loading = ref(false);
const error = ref('');
const source = ref('');
const fallback = ref(false);
const question = ref('');

async function load() {
    loading.value = true;
    error.value = '';
    try {
        const res = await fetchDashboardDigest(props.context, question.value);
        digest.value = res.digest;
        source.value = res.source;
        fallback.value = Boolean(res.fallback);
    } catch (e) {
        error.value = e instanceof Error ? e.message : 'Could not load briefing.';
        digest.value = '';
    } finally {
        loading.value = false;
    }
}

onMounted(() => {
    load();
});

const badgeLabel = computed(() => {
    if (source.value === 'openai') {
        return fallback.value ? 'AI (fallback)' : 'AI';
    }

    return 'On-device rules';
});
</script>

<template>
    <section class="flowos-dash-ai-digest mb-10" aria-label="AI dashboard briefing">
        <div class="mb-4 max-w-2xl">
            <div class="flex flex-wrap items-center gap-2">
                <h2 class="text-[11px] font-bold uppercase tracking-[0.12em] text-[var(--muted)]">{{ title }}</h2>
                <span
                    class="rounded-md border border-[var(--border)]/70 px-2 py-0.5 text-[10px] font-semibold uppercase tracking-wide text-[var(--muted)]"
                >
                    {{ badgeLabel }}
                </span>
            </div>
            <p class="mt-2 text-sm leading-relaxed text-[var(--muted)]">{{ subtitle }}</p>
        </div>

        <div class="flowos-dash-ai-digest__panel rounded-2xl border border-[var(--border)]/60 bg-[var(--surface)]/95 p-5 sm:p-6">
            <label class="block">
                <span class="text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Optional focus</span>
                <input
                    v-model="question"
                    type="text"
                    class="mt-2 w-full rounded-xl border border-[var(--border)]/80 bg-[var(--surface)] px-4 py-2.5 text-[13px] leading-normal text-[var(--text)] placeholder:text-[var(--muted)]"
                    placeholder="e.g. What should I do first this afternoon?"
                    maxlength="480"
                    @keydown.enter.prevent="load"
                />
            </label>

            <div class="mt-4 flex flex-wrap gap-2">
                <button
                    type="button"
                    class="rounded-xl border border-[var(--accent-border)] bg-[var(--accent)]/15 px-4 py-2 text-[13px] font-semibold text-[var(--text)] transition hover:bg-[var(--accent)]/25"
                    :disabled="loading"
                    @click="load"
                >
                    {{ loading ? 'Refreshing…' : 'Refresh briefing' }}
                </button>
            </div>

            <div v-if="error" class="mt-4 rounded-lg border border-red-500/30 bg-red-500/10 px-4 py-3 text-[13px] leading-relaxed text-red-100">
                {{ error }}
            </div>

            <div
                v-else-if="digest"
                class="flowos-dash-ai-digest__body mt-5 border-t border-[var(--border)]/50 pt-5 text-[15px] leading-[1.65] text-[var(--text)]"
            >
                {{ digest }}
            </div>

            <p v-else-if="!loading" class="mt-4 text-sm text-[var(--muted)]">No briefing yet.</p>
        </div>
    </section>
</template>
