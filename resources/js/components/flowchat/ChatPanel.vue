<script setup>
import { nextTick, ref } from 'vue';
import { sendMessage } from '../../services/flowchat';
import MessageInput from './MessageInput.vue';
import MessageList from './MessageList.vue';

const emit = defineEmits(['close']);
const messages = ref([{ type: 'message', text: 'Hi! Try: "show orders" or "pending jobs".', actions: [] }]);
const pendingMessage = ref('');
const loading = ref(false);
const listRef = ref(null);

function isNearBottom() {
    const el = listRef.value;
    if (!el) {
        return true;
    }

    return el.scrollHeight - el.scrollTop - el.clientHeight < 80;
}

async function maybeScrollBottom(shouldScroll) {
    await nextTick();
    const el = listRef.value;
    if (!el || !shouldScroll) {
        return;
    }
    el.scrollTop = el.scrollHeight;
}

async function handleSubmit(value) {
    if (loading.value) {
        return;
    }
    const nearBottom = isNearBottom();
    loading.value = true;
    pendingMessage.value = value;
    messages.value.push({ type: 'text', text: value, actions: [] });
    messages.value.push({ type: 'message', text: '…', actions: [] });
    await maybeScrollBottom(nearBottom);
    const res = await sendMessage({ message: value });
    messages.value.pop();
    messages.value.push({
        type: res.type || 'message',
        text: res.text,
        actions: res.actions || [],
        options: res.data?.options || [],
        confirm_token: res.confirm_token || '',
    });
    loading.value = false;
    await maybeScrollBottom(nearBottom);
}

async function handleAction(action) {
    if (loading.value) {
        return;
    }
    const nearBottom = isNearBottom();
    if (!action?.confirm_token) {
        if (action?.href) {
            window.location.href = action.href;
        }
        return;
    }

    loading.value = true;
    messages.value.push({ type: 'message', text: '…', actions: [] });
    await maybeScrollBottom(nearBottom);
    const res = await sendMessage({ message: pendingMessage.value || 'confirm', confirmToken: action.confirm_token });
    messages.value.pop();
    messages.value.push({
        type: res.type || 'message',
        text: res.text,
        actions: res.actions || [],
        options: res.data?.options || [],
    });
    loading.value = false;
    await maybeScrollBottom(nearBottom);
}

async function handleSelection(option) {
    if (!option?.value) {
        return;
    }
    await handleSubmit(String(option.value));
}
</script>

<template>
    <Transition
        enter-active-class="transition duration-200 ease-out"
        enter-from-class="translate-x-8 opacity-0"
        enter-to-class="translate-x-0 opacity-100"
        leave-active-class="transition duration-150 ease-in"
        leave-from-class="translate-x-0 opacity-100"
        leave-to-class="translate-x-8 opacity-0"
    >
        <aside class="fixed inset-y-0 right-0 z-[245] flex w-full max-w-md flex-col border-l border-[var(--border)] bg-[var(--surface)] shadow-2xl">
            <header class="flex items-center justify-between border-b border-[var(--border)] px-4 py-3">
                <h2 class="text-sm font-bold">FlowChat</h2>
                <button type="button" class="rounded-lg border border-[var(--border)] px-2 py-1 text-xs" @click="emit('close')">Close</button>
            </header>
            <div ref="listRef" class="min-h-0 flex-1 overflow-y-auto">
                <MessageList :messages="messages" @action="handleAction" @select="handleSelection" />
            </div>
            <MessageInput :disabled="loading" :loading="loading" @submit="handleSubmit" />
        </aside>
    </Transition>
</template>
