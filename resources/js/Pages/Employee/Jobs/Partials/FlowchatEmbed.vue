<script setup>
import { Link, usePage } from '@inertiajs/vue3';
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue';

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

const messages = ref([]);
const lastId = ref(0);
const loading = ref(true);
const error = ref('');
const input = ref('');
const sending = ref(false);
const msgBox = ref(null);
const connectionState = ref('idle');
const reconnectAttempt = ref(0);
const sendCooldownUntil = ref(0);
const debugEnabled = ref(false);
const debugMessageCount = computed(() => messages.value.length);
const sendCooldownMs = computed(() => Math.max(0, sendCooldownUntil.value - Date.now()));
let sse = null;
let reconnectTimer = null;
const maxMessages = 10000;

async function postJson(body) {
    const r = await fetch(props.flowchatEmbedApiUrl, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'X-CSRF-TOKEN': csrf(),
            'X-Requested-With': 'XMLHttpRequest',
        },
        body: JSON.stringify(body),
    });
    return r.json().catch(() => ({}));
}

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

function scrollBottom() {
    const el = msgBox.value;
    if (el) {
        const nearBottom = el.scrollHeight - el.scrollTop - el.clientHeight < 100;
        if (nearBottom) {
            el.scrollTop = el.scrollHeight;
        }
    }
}

async function markRead(mid) {
    if (!mid || !props.flowchatEmbedApiUrl) {
        return;
    }
    try {
        await postJson({
            action: 'mark_read',
            thread_id: props.fcThreadId,
            message_id: mid,
        });
    } catch {
        //
    }
}

function startSse() {
    if (!props.flowchatSseUrl || props.fcThreadId <= 0) {
        return;
    }
    if (sse) {
        try {
            sse.close();
        } catch {
            //
        }
    }
    connectionState.value = 'connecting';
    const url = `${props.flowchatSseUrl}?mode=thread&thread_id=${props.fcThreadId}&last_id=${lastId.value}`;
    sse = new EventSource(url, { withCredentials: true });
    sse.onopen = () => {
        connectionState.value = 'connected';
        reconnectAttempt.value = 0;
    };
    sse.addEventListener('message', (e) => {
        if (!e.data) {
            return;
        }
        let msg;
        try {
            msg = JSON.parse(e.data);
        } catch {
            return;
        }
        if (!msg || !msg.id) {
            return;
        }
        if (messages.value.some((x) => Number(x.id) === Number(msg.id))) {
            return;
        }
        messages.value.push(msg);
        if (messages.value.length > maxMessages) {
            messages.value.splice(0, messages.value.length - maxMessages);
        }
        lastId.value = Number(msg.id);
        nextTick(() => {
            scrollBottom();
            markRead(lastId.value);
        });
    });
    sse.onerror = () => {
        connectionState.value = 'reconnecting';
        if (sse) {
            sse.close();
            sse = null;
        }
        if (reconnectTimer) {
            clearTimeout(reconnectTimer);
        }
        reconnectAttempt.value += 1;
        const wait = Math.min(15000, Math.round((2 ** reconnectAttempt.value) * 500));
        reconnectTimer = setTimeout(() => startSse(), wait);
    };
}

async function load() {
    loading.value = true;
    error.value = '';
    try {
        const d = await postJson({
            action: 'get_messages',
            thread_id: props.fcThreadId,
            limit: 30,
        });
        if (d.success === false) {
            error.value = d.message || 'Error';
            loading.value = false;
            return;
        }
        const payload = d.success ? d.data || {} : d;
        messages.value = Array.isArray(payload.messages) ? payload.messages : [];
        if (messages.value.length) {
            lastId.value = Number(messages.value[messages.value.length - 1].id) || 0;
        }
        nextTick(() => {
            scrollBottom();
            markRead(lastId.value);
        });
        startSse();
        connectionState.value = 'connected';
    } catch {
        error.value = 'Could not load chat.';
        connectionState.value = 'error';
    } finally {
        loading.value = false;
    }
}

async function send() {
    const txt = String(input.value || '').trim();
    if (!txt || sending.value || !props.flowchatEmbedApiUrl || sendCooldownMs.value > 0) {
        return;
    }
    sending.value = true;
    sendCooldownUntil.value = Date.now() + 900;
    input.value = '';
    try {
        const d = await postJson({
            action: 'send_message',
            thread_id: props.fcThreadId,
            message: txt,
        });
        if (d.success === false) {
            error.value = d.message || 'Send failed.';
            input.value = txt;
        }
    } catch {
        error.value = 'Send failed.';
        input.value = txt;
    } finally {
        sending.value = false;
    }
}

function onVisibility() {
    if (!document.hidden) {
        startSse();
    } else if (sse) {
        try {
            sse.close();
        } catch {
            //
        }
        sse = null;
        connectionState.value = 'paused';
    }
}

onMounted(() => {
    if (props.fcThreadId <= 0 || !props.flowchatEmbedApiUrl) {
        loading.value = false;
        error.value = 'Chat unavailable.';
        return;
    }
    load();
    window.addEventListener('keydown', (e) => {
        if (e.key === '`' && e.shiftKey) {
            debugEnabled.value = !debugEnabled.value;
        }
    });
    document.addEventListener('visibilitychange', onVisibility);
});

onBeforeUnmount(() => {
    document.removeEventListener('visibilitychange', onVisibility);
    if (sse) {
        try {
            sse.close();
        } catch {
            //
        }
        sse = null;
    }
    if (reconnectTimer) {
        clearTimeout(reconnectTimer);
    }
});

</script>

<template>
    <section
        id="fcJobChatCard"
        class="scroll-mt-24 overflow-hidden rounded-2xl border border-[var(--border)] bg-[var(--surface)] shadow-sm transition-shadow"
    >
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-[var(--border)] px-4 py-3">
            <div>
                <h2 class="text-[13px] font-bold text-[var(--text)]">FlowChat</h2>
                <p class="text-[11px] text-[var(--muted)]">Thread #{{ fcThreadId }}</p>
            </div>
            <div class="flex items-center gap-2">
                <span class="rounded-full border border-[var(--border)] px-2 py-0.5 text-[10px] font-semibold uppercase tracking-wide text-[var(--muted)]">
                    {{ connectionState }}
                </span>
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
                    :disabled="sending || sendCooldownMs > 0"
                    aria-label="Send"
                    @click="send()"
                >
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
                        <line x1="22" y1="2" x2="11" y2="13" />
                        <polygon points="22 2 15 22 11 13 2 9 22 2" />
                    </svg>
                </button>
            </div>
            <div
                v-if="debugEnabled"
                class="border-t border-amber-500/30 bg-amber-500/10 px-3 py-2 text-[11px] text-amber-100"
            >
                Debug · state={{ connectionState }} · messages={{ debugMessageCount }} · cooldown={{ sendCooldownMs }}ms
            </div>
        </div>
    </section>
</template>
