export async function sendMessage({ message, confirmToken = '', url = '/employee/flowchat/command' }) {
    const r = await fetch(url, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '',
        },
        body: JSON.stringify({
            message,
            confirm_token: confirmToken,
        }),
    });

    const data = await r.json().catch(() => ({ type: 'error', text: 'Unexpected response.', data: {}, actions: [] }));
    if (!r.ok) {
        return {
            type: 'error',
            text: data?.text || data?.message || 'Could not process command.',
            data: data?.data || {},
            actions: data?.actions || [],
            confirm_token: data?.confirm_token || data?.data?.confirm_token || '',
        };
    }

    return {
        type: data?.type || 'message',
        text: data?.text || '',
        data: data?.data || {},
        actions: Array.isArray(data?.actions) ? data.actions : [],
        confirm_token: data?.confirm_token || data?.data?.confirm_token || '',
    };
}
