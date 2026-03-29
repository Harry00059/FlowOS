import { nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
<<<<<<< HEAD
import { motion } from '@/lib/motion';
import { createChatService } from '@/services/chatService';

export function useFlowchatEmbed({ fcThreadId, flowchatEmbedApiUrl, flowchatSseUrl, csrf, onMessageAdded }) {
=======

export function useFlowchatEmbed(config) {
    const {
        threadId,
        apiUrl,
        sseUrl,
        placeholder = 'Type a message…',
        getCsrf,
        getEmpId,
    } = config;

>>>>>>> 58bfce1a9335837ac387b32070055422ec2dcff4
    const messages = ref([]);
    const lastId = ref(0);
    const loading = ref(true);
    const error = ref('');
    const input = ref('');
    const sending = ref(false);
<<<<<<< HEAD
    const state = ref('idle'); // idle | loading | connected | error
=======
>>>>>>> 58bfce1a9335837ac387b32070055422ec2dcff4
    const msgBox = ref(null);

    let sse = null;

<<<<<<< HEAD
    const service = createChatService({
        apiUrl: flowchatEmbedApiUrl,
        csrfToken: csrf,
    });

    function setState(nextState) {
        state.value = nextState;
=======
    async function postJson(body) {
        const r = await fetch(apiUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-CSRF-TOKEN': getCsrf(),
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: JSON.stringify(body),
        });

        return r.json().catch(() => ({}));
    }

    function bubbleDir(message) {
        const role = String(message.sender_role || '');
        const messageType = String(message.message_type || '');
        if (role === 'bot' || messageType === 'system') {
            return 'sys';
        }
        if (Number(message.sender_id) === getEmpId()) {
            return 'out';
        }

        return 'in';
    }

    function formatTime(message) {
        try {
            return new Date(message.created_at).toLocaleTimeString('en-IN', {
                hour: '2-digit',
                minute: '2-digit',
                hour12: true,
            });
        } catch {
            return '';
        }
>>>>>>> 58bfce1a9335837ac387b32070055422ec2dcff4
    }

    function scrollBottom() {
        const el = msgBox.value;
<<<<<<< HEAD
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
=======
        if (el) {
            el.scrollTop = el.scrollHeight;
        }
    }

    async function markRead(messageId) {
        if (!messageId || !apiUrl) {
            return;
        }
        try {
            await postJson({
                action: 'mark_read',
                thread_id: threadId,
                message_id: messageId,
            });
>>>>>>> 58bfce1a9335837ac387b32070055422ec2dcff4
        } catch {
            // no-op
        }
    }

<<<<<<< HEAD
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

=======
>>>>>>> 58bfce1a9335837ac387b32070055422ec2dcff4
    function closeSse() {
        if (!sse) {
            return;
        }
<<<<<<< HEAD

=======
>>>>>>> 58bfce1a9335837ac387b32070055422ec2dcff4
        try {
            sse.close();
        } catch {
            // no-op
        }
<<<<<<< HEAD

=======
>>>>>>> 58bfce1a9335837ac387b32070055422ec2dcff4
        sse = null;
    }

    function startSse() {
<<<<<<< HEAD
        if (!flowchatSseUrl || fcThreadId <= 0) {
=======
        if (!sseUrl || threadId <= 0) {
>>>>>>> 58bfce1a9335837ac387b32070055422ec2dcff4
            return;
        }

        closeSse();

<<<<<<< HEAD
        const url = `${flowchatSseUrl}?mode=thread&thread_id=${fcThreadId}&last_id=${lastId.value}`;
        sse = new EventSource(url, { withCredentials: true });

        sse.addEventListener('message', (e) => {
            if (!e.data) {
                return;
            }

            let msg;
            try {
                msg = JSON.parse(e.data);
=======
        const url = `${sseUrl}?mode=thread&thread_id=${threadId}&last_id=${lastId.value}`;
        sse = new EventSource(url, { withCredentials: true });
        sse.addEventListener('message', (event) => {
            if (!event.data) {
                return;
            }

            let message;
            try {
                message = JSON.parse(event.data);
>>>>>>> 58bfce1a9335837ac387b32070055422ec2dcff4
            } catch {
                return;
            }

<<<<<<< HEAD
            handleIncomingMessage(msg);
        });

        sse.addEventListener('error', () => {
            setState('error');
=======
            if (!message || !message.id) {
                return;
            }

            if (messages.value.some((item) => Number(item.id) === Number(message.id))) {
                return;
            }

            messages.value.push(message);
            lastId.value = Number(message.id) || 0;

            nextTick(() => {
                scrollBottom();
                markRead(lastId.value);
            });
>>>>>>> 58bfce1a9335837ac387b32070055422ec2dcff4
        });
    }

    async function load() {
<<<<<<< HEAD
        setState('loading');
=======
>>>>>>> 58bfce1a9335837ac387b32070055422ec2dcff4
        loading.value = true;
        error.value = '';

        try {
<<<<<<< HEAD
            const d = await service.getMessages(fcThreadId, 30);
            if (d.success === false) {
                error.value = d.message || 'Error';
                setState('error');
=======
            const d = await postJson({
                action: 'get_messages',
                thread_id: threadId,
                limit: 30,
            });

            if (d.success === false) {
                error.value = d.message || 'Error';
                loading.value = false;

>>>>>>> 58bfce1a9335837ac387b32070055422ec2dcff4
                return;
            }

            const payload = d.success ? d.data || {} : d;
            messages.value = Array.isArray(payload.messages) ? payload.messages : [];
<<<<<<< HEAD
=======

>>>>>>> 58bfce1a9335837ac387b32070055422ec2dcff4
            if (messages.value.length) {
                lastId.value = Number(messages.value[messages.value.length - 1].id) || 0;
            }

<<<<<<< HEAD
            await nextTick();
            scrollBottom();
            markRead(lastId.value);
            startSse();
            setState('connected');
        } catch {
            error.value = 'Could not load chat.';
            setState('error');
=======
            nextTick(() => {
                scrollBottom();
                markRead(lastId.value);
            });

            startSse();
        } catch {
            error.value = 'Could not load chat.';
>>>>>>> 58bfce1a9335837ac387b32070055422ec2dcff4
        } finally {
            loading.value = false;
        }
    }

    async function send() {
<<<<<<< HEAD
        const txt = String(input.value || '').trim();
        if (!txt || sending.value || !flowchatEmbedApiUrl) {
=======
        const text = String(input.value || '').trim();
        if (!text || sending.value || !apiUrl) {
>>>>>>> 58bfce1a9335837ac387b32070055422ec2dcff4
            return;
        }

        sending.value = true;
        input.value = '';

        try {
<<<<<<< HEAD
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
=======
            const d = await postJson({
                action: 'send_message',
                thread_id: threadId,
                message: text,
            });

            if (d.success === false) {
                error.value = d.message || 'Send failed.';
                input.value = text;
            }
        } catch {
            error.value = 'Send failed.';
            input.value = text;
>>>>>>> 58bfce1a9335837ac387b32070055422ec2dcff4
        } finally {
            sending.value = false;
        }
    }

<<<<<<< HEAD
    function onVisibility() {
        if (!document.hidden) {
            startSse();
            if (state.value !== 'loading') {
                setState('connected');
            }
=======
    function onVisibilityChange() {
        if (!document.hidden) {
            startSse();

>>>>>>> 58bfce1a9335837ac387b32070055422ec2dcff4
            return;
        }

        closeSse();
<<<<<<< HEAD
        if (state.value !== 'loading') {
            setState('idle');
        }
    }

    onMounted(() => {
        if (fcThreadId <= 0 || !flowchatEmbedApiUrl) {
            loading.value = false;
            error.value = 'Chat unavailable.';
            setState('error');
=======
    }

    onMounted(() => {
        if (threadId <= 0 || !apiUrl) {
            loading.value = false;
            error.value = 'Chat unavailable.';

>>>>>>> 58bfce1a9335837ac387b32070055422ec2dcff4
            return;
        }

        load();
<<<<<<< HEAD
        document.addEventListener('visibilitychange', onVisibility);
    });

    onBeforeUnmount(() => {
        document.removeEventListener('visibilitychange', onVisibility);
=======
        document.addEventListener('visibilitychange', onVisibilityChange);
    });

    onBeforeUnmount(() => {
        document.removeEventListener('visibilitychange', onVisibilityChange);
>>>>>>> 58bfce1a9335837ac387b32070055422ec2dcff4
        closeSse();
    });

    return {
        messages,
<<<<<<< HEAD
=======
        lastId,
>>>>>>> 58bfce1a9335837ac387b32070055422ec2dcff4
        loading,
        error,
        input,
        sending,
<<<<<<< HEAD
        state,
        msgBox,
=======
        msgBox,
        placeholder,
        bubbleDir,
        formatTime,
>>>>>>> 58bfce1a9335837ac387b32070055422ec2dcff4
        send,
    };
}
