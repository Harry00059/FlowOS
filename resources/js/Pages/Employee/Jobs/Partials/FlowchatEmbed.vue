<script setup>
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
<<<<<<< HEAD
import { useFlowchatEmbed } from '@/composables/useFlowchatEmbed';
=======
import { useFlowchatEmbed } from '../../../../composables/useFlowchatEmbed';
>>>>>>> 58bfce1a9335837ac387b32070055422ec2dcff4

const page = usePage();

const props = defineProps({
    fcThreadId: { type: Number, default: 0 },
    fcUnread: { type: Number, default: 0 },
    flowchatHref: { type: String, default: '' },
    flowchatEmbedApiUrl: { type: String, default: '' },
    flowchatSseUrl: { type: String, default: '' },
    flowchatEmbedPlaceholder: { type: String, default: '' },
});

const empId = computed(() => Number(page.props.auth?.user?.id) || 0);
const csrf = () => String(page.props.csrf_token || '');

const {
    messages,
    loading,
    error,
    input,
    sending,
<<<<<<< HEAD
    state,
    msgBox,
    send,
} = useFlowchatEmbed({
    fcThreadId: props.fcThreadId,
    flowchatEmbedApiUrl: props.flowchatEmbedApiUrl,
    flowchatSseUrl: props.flowchatSseUrl,
    csrf,
});

function bubbleDir(m) {
    const r = String(m.sender_role || '');
    const mt = String(m.message_type || '');
    if (r === 'bot' || mt === 'system') {
        return 'sys';
    }
    if (Number(m.sender_id) === empId.value) {
        return 'out';
    }
    return 'in';
}

function formatTime(m) {
    try {
        return new Date(m.created_at).toLocaleTimeString('en-IN', {
            hour: '2-digit',
            minute: '2-digit',
            hour12: true,
        });
    } catch {
        return '';
    }
}
=======
    msgBox,
    bubbleDir,
    formatTime,
    send,
} = useFlowchatEmbed({
    threadId: props.fcThreadId,
    apiUrl: props.flowchatEmbedApiUrl,
    sseUrl: props.flowchatSseUrl,
    placeholder: props.flowchatEmbedPlaceholder,
    getCsrf: csrf,
    getEmpId: () => empId.value,
});
>>>>>>> 58bfce1a9335837ac387b32070055422ec2dcff4
</script>

<template>
    <section
        id="fcJobChatCard"
        class="scroll-mt-24 overflow-hidden rounded-2xl border border-[var(--border)] bg-[var(--surface)] shadow-sm transition-shadow"
    >
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-[var(--border)] px-4 py-3">
            <div>
                <h2 class="text-[13px] font-bold text-[var(--text)]">FlowChat</h2>
                <p class="text-[11px] text-[var(--muted)]">Thread #{{ fcThreadId }} · {{ state }}</p>
            </div>
            <div class="flex items-center gap-2">
                <span
                    v-if="fcUnread > 0"
                    class="inline-flex min-w-[22px] items-center justify-center rounded-full bg-sky-500 px-2 py-0.5 text-[10px] font-bold text-white"
                    >{{ fcUnread }}</span
                >
                <Link v-if="flowchatHref" :href="flowchatHref" class="text-[11px] font-semibold text-sky-300 no-underline hover:underline"
                    >Open fullscreen</Link
                >
            </div>
        </div>

        <div class="flex min-h-[380px] max-h-[520px] flex-col">
            <div v-show="loading" class="flex flex-1 items-center justify-center p-6 text-[13px] text-[var(--muted)]">Loading chat…</div>

            <div v-show="!loading && error" class="border-b border-red-500/25 bg-red-500/10 px-4 py-2 text-[12px] text-red-100">
                {{ error }}
            </div>

            <div
                v-show="!loading"
                ref="msgBox"
                class="flex min-h-[260px] flex-1 flex-col gap-3 overflow-y-auto bg-[var(--bg)] px-3 py-3"
            >
                <div
                    v-for="m in messages"
                    :key="m.id"
                    :data-message-id="m.id"
                    class="flex w-full gap-2"
                    :class="{
                        'justify-end': bubbleDir(m) === 'out',
                        'justify-center': bubbleDir(m) === 'sys',
                        'justify-start': bubbleDir(m) === 'in',
                    }"
                >
                    <div
                        v-show="bubbleDir(m) === 'in'"
                        class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-gradient-to-br from-sky-400 to-indigo-700 text-[10px] font-bold text-white"
                    >
                        {{ String(m.sender_name || 'U').slice(0, 2).toUpperCase() }}
                    </div>
                    <div
                        class="min-w-0 max-w-[85%] rounded-2xl px-3 py-2 text-[13px] leading-relaxed"
                        :class="
                            bubbleDir(m) === 'out'
                                ? 'rounded-br-md border border-white/10 bg-gradient-to-br from-sky-600 to-indigo-900 text-white shadow-lg shadow-sky-900/20'
                                : bubbleDir(m) === 'sys'
                                  ? 'rounded-full border border-[var(--border)] bg-[var(--surface2)] px-4 py-1.5 text-center text-[11px] text-[var(--muted)]'
                                  : 'rounded-bl-md border border-[var(--border)] bg-[var(--surface2)] text-[var(--text)]'
                        "
                    >
                        <div
                            v-show="bubbleDir(m) === 'in'"
                            class="mb-1 text-[9px] font-bold uppercase tracking-wide text-sky-300"
                        >
                            {{ m.sender_name || 'User' }}
                        </div>
                        <div class="whitespace-pre-wrap">{{ m.content }}</div>
                        <div class="mt-1 text-right text-[10px] opacity-60">{{ formatTime(m) }}</div>
                    </div>
                </div>
                <p v-show="!loading && !messages.length && !error" class="py-6 text-center text-[12px] text-[var(--muted)]">
                    No messages yet.
                </p>
            </div>

            <div class="flex gap-2 border-t border-[var(--border)] bg-[var(--surface)] p-3">
                <textarea
                    v-model="input"
                    rows="1"
                    class="min-h-[40px] flex-1 resize-none rounded-xl border border-[var(--border)] bg-[var(--surface2)] px-3 py-2 text-[13px] text-[var(--text)] placeholder:text-[var(--muted)]"
                    :placeholder="flowchatEmbedPlaceholder || 'Type a message…'"
                    @keydown.enter.prevent="send()"
                />
                <button
                    type="button"
                    class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-sky-600 text-white hover:bg-sky-500 disabled:opacity-40"
                    :disabled="sending"
                    aria-label="Send"
                    @click="send()"
                >
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
                        <line x1="22" y1="2" x2="11" y2="13" />
                        <polygon points="22 2 15 22 11 13 2 9 22 2" />
                    </svg>
                </button>
            </div>
        </div>
    </section>
</template>
