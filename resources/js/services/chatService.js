export function createChatService({ apiUrl, csrfToken }) {
    const csrf = typeof csrfToken === 'function' ? csrfToken : () => String(csrfToken || '');

    async function postJson(body) {
        const response = await fetch(apiUrl, {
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

        return response.json().catch(() => ({}));
    }

    return {
        getMessages(threadId, limit = 30) {
            return postJson({
                action: 'get_messages',
                thread_id: threadId,
                limit,
            });
        },
        sendMessage(threadId, message) {
            return postJson({
                action: 'send_message',
                thread_id: threadId,
                message,
            });
        },
        markRead(threadId, messageId) {
            return postJson({
                action: 'mark_read',
                thread_id: threadId,
                message_id: messageId,
            });
        },
    };
}
