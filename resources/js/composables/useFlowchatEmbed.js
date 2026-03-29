import { nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import { motion } from '@/lib/motion';
import { createChatService } from '@/services/chatService';

export function useFlowchatEmbed({ fcThreadId, flowchatEmbedApiUrl, flowchatSseUrl, csrf, onMessageAdded }) {
    const messages = ref([]);
    const lastId = ref(0);
    const loading = ref(true);
    const error = ref('');
    const input = ref('');
    const sending = ref(false);
    const state = ref('idle'); // idle | loading | connected | error
    const msgBox = ref(null);

    let sse = null;

    const service = createChatService({
        apiUrl: flowchatEmbedApiUrl,
        csrfToken: csrf,
    });

    function setState(nextState) {
        state.value = nextState;
    }

    function scrollBottom() {
        const el = msgBox.value;
        if (!el) {
            return;
        }

        const atBottom = el.scrollHeight - el.scrollTop - el.clientHeight < 48;
        el.scrollTop = el.scrollHeight;

        if (!atBottom) {
            motion.enter(el, { duration: 180 });
        }
    }

    async function markRead(mid) {
        if (!mid || !flowchatEmbedApiUrl) {
            return;
        }

        try {
            await service.markRead(fcThreadId, mid);
        } catch {
            // no-op
        }
    }

    function animateMessageIn(messageId) {
        const el = msgBox.value?.querySelector?.(`[data-message-id="${messageId}"]`);
        if (el) {
            motion.enter(el);
        }
    }

    function handleIncomingMessage(msg) {
        if (!msg || !msg.id) {
            return;
        }

        if (messages.value.some((x) => Number(x.id) === Number(msg.id))) {
            return;
        }

        messages.value.push(msg);
        lastId.value = Number(msg.id);
        setState('connected');

        nextTick(() => {
            animateMessageIn(msg.id);
            scrollBottom();
            markRead(lastId.value);
        });

        if (typeof onMessageAdded === 'function') {
            onMessageAdded(msg);
        }
    }

    function closeSse() {
        if (!sse) {
            return;
        }

        try {
            sse.close();
        } catch {
            // no-op
        }

        sse = null;
    }

    function startSse() {
        if (!flowchatSseUrl || fcThreadId <= 0) {
            return;
        }

        closeSse();

        const url = `${flowchatSseUrl}?mode=thread&thread_id=${fcThreadId}&last_id=${lastId.value}`;
        sse = new EventSource(url, { withCredentials: true });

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

            handleIncomingMessage(msg);
        });

        sse.addEventListener('error', () => {
            setState('error');
        });
    }

    async function load() {
        setState('loading');
        loading.value = true;
        error.value = '';

        try {
            const d = await service.getMessages(fcThreadId, 30);
            if (d.success === false) {
                error.value = d.message || 'Error';
                setState('error');
                return;
            }

            const payload = d.success ? d.data || {} : d;
            messages.value = Array.isArray(payload.messages) ? payload.messages : [];
            if (messages.value.length) {
                lastId.value = Number(messages.value[messages.value.length - 1].id) || 0;
            }

            await nextTick();
            scrollBottom();
            markRead(lastId.value);
            startSse();
            setState('connected');
        } catch {
            error.value = 'Could not load chat.';
            setState('error');
        } finally {
            loading.value = false;
        }
    }

    async function send() {
        const txt = String(input.value || '').trim();
        if (!txt || sending.value || !flowchatEmbedApiUrl) {
            return;
        }

        sending.value = true;
        input.value = '';

        try {
            const d = await service.sendMessage(fcThreadId, txt);
            if (d.success === false) {
                error.value = d.message || 'Send failed.';
                input.value = txt;
                setState('error');
                return;
            }

            setState('connected');
        } catch {
            error.value = 'Send failed.';
            input.value = txt;
            setState('error');
        } finally {
            sending.value = false;
        }
    }

    function onVisibility() {
        if (!document.hidden) {
            startSse();
            if (state.value !== 'loading') {
                setState('connected');
            }
            return;
        }

        closeSse();
        if (state.value !== 'loading') {
            setState('idle');
        }
    }

    onMounted(() => {
        if (fcThreadId <= 0 || !flowchatEmbedApiUrl) {
            loading.value = false;
            error.value = 'Chat unavailable.';
            setState('error');
            return;
        }

        load();
        document.addEventListener('visibilitychange', onVisibility);
    });

    onBeforeUnmount(() => {
        document.removeEventListener('visibilitychange', onVisibility);
        closeSse();
    });

    return {
        messages,
        loading,
        error,
        input,
        sending,
        state,
        msgBox,
        send,
    };
}
