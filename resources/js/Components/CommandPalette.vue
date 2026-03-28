<script setup>
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import { usePage } from '@inertiajs/vue3';

const props = defineProps({
    /** When false, only ⌘K / sidebar Search opens the palette (no duplicate in top bar). */
    showTrigger: { type: Boolean, default: true },
});

const page = usePage();
const open = ref(false);
const query = ref('');
const loading = ref(false);
const suggestions = ref([]);
const contextSuggestions = ref([]);
const selected = ref(0);
let debounce = null;

const apiUrl = computed(() => page.props.flowos?.commandSearchUrl || '');
const canUse = computed(() => !!apiUrl.value);

function csrf() {
    const m = document.querySelector('meta[name="csrf-token"]');

    return m ? m.getAttribute('content') || '' : '';
}

async function fetchSuggestions() {
    if (!apiUrl.value) {
        return;
    }
    loading.value = true;
    const u = new URL(apiUrl.value, window.location.origin);
    u.searchParams.set('q', query.value.trim());
    u.searchParams.set('context', window.location.pathname || '');
    try {
        const r = await fetch(u.toString(), {
            credentials: 'same-origin',
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        });
        const d = await r.json().catch(() => ({}));
        const payload = d.data !== undefined ? d.data : d;
        suggestions.value = Array.isArray(payload.suggestions) ? payload.suggestions : [];
        contextSuggestions.value = Array.isArray(payload.context_suggestions)
            ? payload.context_suggestions
            : [];
        selected.value = 0;
    } catch {
        suggestions.value = [];
        contextSuggestions.value = [];
    } finally {
        loading.value = false;
    }
}

const combined = computed(() => {
    const ctx = contextSuggestions.value.map((c) => ({ ...c, _kind: 'context' }));
    const rest = suggestions.value.map((c) => ({ ...c, _kind: 'item' }));

    return [...ctx, ...rest];
});

function applySelected() {
    const item = combined.value[selected.value];
    if (!item) {
        return;
    }
    const url = item.url || item.href;
    if (url) {
        window.location.href = url;
    }
}

function onKeydown(e) {
    const mod = e.ctrlKey || e.metaKey;
    if (mod && (e.key === 'k' || e.key === 'K')) {
        e.preventDefault();
        open.value = !open.value;
        if (open.value) {
            query.value = '';
            fetchSuggestions();
        }
    }
    if (!open.value) {
        return;
    }
    if (e.key === 'Escape') {
        e.preventDefault();
        open.value = false;
    }
    if (e.key === 'ArrowDown') {
        e.preventDefault();
        selected.value = Math.min(selected.value + 1, Math.max(0, combined.value.length - 1));
    }
    if (e.key === 'ArrowUp') {
        e.preventDefault();
        selected.value = Math.max(selected.value - 1, 0);
    }
    if (e.key === 'Enter') {
        e.preventDefault();
        applySelected();
    }
}

watch(query, () => {
    clearTimeout(debounce);
    debounce = setTimeout(fetchSuggestions, 200);
});

function openFromSidebar() {
    if (!canUse.value) {
        return;
    }
    open.value = true;
    query.value = '';
    fetchSuggestions();
}

function onOpenCommandPaletteEvent() {
    openFromSidebar();
}

onMounted(() => {
    document.addEventListener('keydown', onKeydown);
    window.addEventListener('flowos:open-command-palette', onOpenCommandPaletteEvent);
});
onUnmounted(() => {
    document.removeEventListener('keydown', onKeydown);
    window.removeEventListener('flowos:open-command-palette', onOpenCommandPaletteEvent);
});
</script>

<template>
    <div v-if="canUse">
        <button
            v-if="showTrigger"
            type="button"
            class="flowos-lift flowos-press hidden items-center gap-2 rounded-xl border border-[var(--border)] bg-white/[0.04] px-3 py-1.5 text-[11px] text-[var(--muted)] md:inline-flex"
            @click="
                open = true;
                fetchSuggestions();
            "
        >
            Search…
            <kbd class="rounded border border-[var(--border)] bg-black/20 px-1 font-mono text-[10px]">⌘K</kbd>
        </button>

        <teleport to="body">
            <div
                v-show="open"
                class="fixed inset-0 z-[200] flex items-start justify-center pt-[12vh] px-4 modal-spotlight-bg"
                @click.self="open = false"
            >
                <div
                    class="glass-panel glass-panel--modal glass-edge w-full max-w-lg overflow-hidden rounded-2xl shadow-2xl"
                    @click.stop
                >
                    <div class="border-b border-[var(--border)] p-3">
                        <input
                            v-model="query"
                            type="search"
                            class="w-full rounded-xl border border-[var(--border)] bg-black/20 px-3 py-2 text-sm text-[var(--text)] outline-none ring-0 focus:border-[var(--accent-border)]"
                            placeholder="Search customers, jobs, actions…"
                            autofocus
                        />
                    </div>
                    <div class="max-h-80 overflow-auto p-2 text-sm">
                        <p v-if="loading" class="px-2 py-3 text-[var(--muted)]">Searching…</p>
                        <template v-else>
                            <p
                                v-if="contextSuggestions.length"
                                class="mb-1 px-2 text-[10px] font-bold uppercase tracking-wider text-[var(--muted)]"
                            >
                                Suggested for this page
                            </p>
                            <button
                                v-for="(item, i) in combined"
                                :key="i"
                                type="button"
                                class="flex w-full items-center gap-2 rounded-lg px-2 py-2 text-left transition-colors"
                                :class="
                                    i === selected
                                        ? 'bg-[var(--accent-bg)] text-[var(--text)] nav-glow-active'
                                        : 'hover:bg-white/[0.06]'
                                "
                                @click="
                                    selected = i;
                                    applySelected();
                                "
                                @mouseenter="selected = i"
                            >
                                <span class="text-base">{{ item.icon || '›' }}</span>
                                <span class="flex-1 truncate">{{ item.label }}</span>
                                <span v-if="item._kind === 'context'" class="text-[10px] text-[var(--muted)]"
                                    >Context</span
                                >
                            </button>
                            <p v-if="!combined.length" class="px-2 py-4 text-center text-[var(--muted)]">
                                No results. Try another query.
                            </p>
                        </template>
                    </div>
                </div>
            </div>
        </teleport>
    </div>
</template>
