import { nextTick, onBeforeUnmount, onMounted, ref } from 'vue';

export function useFlowchatEmbed(config) {
    const {
        threadId,
        apiUrl,
        sseUrl,
        placeholder = 'Type a message…',
        getCsrf,
        getEmpId,
    } = config;

    const messages = ref([]);
    const lastId = ref(0);
    const loading = ref(true);
    const error = ref('');
    const input = ref('');
    const sending = ref(false);
    const msgBox = ref(null);

    let sse = null;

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
    }

    function scrollBottom() {
        const el = msgBox.value;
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
        } catch {
            // no-op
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
        if (!sseUrl || threadId <= 0) {
            return;
        }

        closeSse();

        const url = `${sseUrl}?mode=thread&thread_id=${threadId}&last_id=${lastId.value}`;
        sse = new EventSource(url, { withCredentials: true });
        sse.addEventListener('message', (event) => {
            if (!event.data) {
                return;
            }

            let message;
            try {
                message = JSON.parse(event.data);
            } catch {
                return;
            }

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
        });
    }

    async function load() {
        loading.value = true;
        error.value = '';

        try {
            const d = await postJson({
                action: 'get_messages',
                thread_id: threadId,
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
        } catch {
            error.value = 'Could not load chat.';
        } finally {
            loading.value = false;
        }
    }

    async function send() {
        const text = String(input.value || '').trim();
        if (!text || sending.value || !apiUrl) {
            return;
        }

        sending.value = true;
        input.value = '';

        try {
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
        } finally {
            sending.value = false;
        }
    }

    function onVisibilityChange() {
        if (!document.hidden) {
            startSse();

            return;
        }

        closeSse();
    }

    onMounted(() => {
        if (threadId <= 0 || !apiUrl) {
            loading.value = false;
            error.value = 'Chat unavailable.';

            return;
        }

        load();
        document.addEventListener('visibilitychange', onVisibilityChange);
    });

    onBeforeUnmount(() => {
        document.removeEventListener('visibilitychange', onVisibilityChange);
        closeSse();
    });

    return {
        messages,
        lastId,
        loading,
        error,
        input,
        sending,
        msgBox,
        placeholder,
        bubbleDir,
        formatTime,
        send,
    };
}
