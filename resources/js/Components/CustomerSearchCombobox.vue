<script setup>
import { useDebounceFn } from '@vueuse/core';
import { ref, watch } from 'vue';

const props = defineProps({
    searchUrl: { type: String, required: true },
    crmUrlTpl: { type: String, required: true },
    editUrlTpl: { type: String, default: '' },
    label: { type: String, default: 'Quick lookup' },
    description: { type: String, default: 'See if this customer already exists before you add a duplicate.' },
    placeholder: { type: String, default: 'Type to search…' },
});

const query = ref('');
const open = ref(false);
const loading = ref(false);
const error = ref('');
const results = ref([]);

function fillUrl(tpl, id) {
    return tpl.replace(/__ID__/g, String(id));
}

const debounced = useDebounceFn(runSearch, 280);

watch(query, () => {
    debounced();
});

async function runSearch() {
    const q = query.value.trim();
    error.value = '';
    if (q.length < 2) {
        results.value = [];
        open.value = false;
        return;
    }
    loading.value = true;
    try {
        const u = new URL(props.searchUrl, window.location.origin);
        u.searchParams.set('q', q);
        const r = await fetch(u.toString(), {
            credentials: 'same-origin',
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        });
        const data = await r.json().catch(() => ({}));
        let rows = [];
        if (data && data.success === true && Array.isArray(data.data)) {
            rows = data.data;
        } else if (Array.isArray(data)) {
            rows = data;
        }
        results.value = rows.map((row) => ({
            ...row,
            subtext: [row.mobile, row.area].filter(Boolean).join(' · '),
        }));
        open.value = results.value.length > 0;
    } catch {
        error.value = 'Search failed. Try again.';
        results.value = [];
        open.value = false;
    } finally {
        loading.value = false;
    }
}

function onFocus() {
    if (results.value.length) {
        open.value = true;
    }
}
</script>

<template>
    <section class="overflow-hidden rounded-[14px] border border-[var(--border)] bg-[var(--surface)]">
        <div class="flex items-start gap-3 border-b border-[var(--border)] px-5 py-4">
            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-sky-500/15 text-lg" aria-hidden="true">🔎</span>
            <div>
                <h2 class="text-[13px] font-bold text-[var(--text)]">{{ label }}</h2>
                <p class="mt-0.5 text-[11px] text-[var(--muted)]">{{ description }}</p>
            </div>
        </div>
        <div class="relative px-5 py-4">
            <label class="sr-only" for="customer-search-q">{{ label }}</label>
            <div class="relative">
                <input
                    id="customer-search-q"
                    v-model="query"
                    type="search"
                    autocomplete="off"
                    spellcheck="false"
                    :aria-expanded="open ? 'true' : 'false'"
                    aria-autocomplete="list"
                    aria-controls="customer-search-listbox"
                    :placeholder="placeholder"
                    class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 pr-10 text-[13px] text-[var(--text)] outline-none transition placeholder:text-[var(--muted)] focus:border-[var(--accent)] focus:ring-2 focus:ring-[var(--accent-bg)]"
                    @focus="onFocus"
                    @keydown.escape.prevent="open = false"
                />
                <span v-show="loading" class="pointer-events-none absolute right-3 top-1/2 -translate-y-1/2 text-[11px] text-[var(--muted)]">…</span>
            </div>
            <p v-show="error" class="mt-2 text-[11px] text-red-300">{{ error }}</p>

            <div
                v-show="open && results.length"
                id="customer-search-listbox"
                class="absolute left-5 right-5 top-full z-30 mt-1 max-h-72 overflow-auto rounded-xl border border-[var(--border)] bg-[var(--surface2)] py-1 shadow-lg ring-1 ring-black/5"
                role="listbox"
                @mousedown.prevent
            >
                <div v-for="row in results" :key="row.id" class="border-b border-[var(--border)] last:border-b-0" role="option">
                    <div class="flex flex-col gap-2 px-3 py-2.5 sm:flex-row sm:items-center sm:justify-between">
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-[13px] font-semibold text-[var(--text)]">{{ row.name }}</p>
                            <p class="truncate text-[11px] text-[var(--muted)]">{{ row.subtext }}</p>
                        </div>
                        <div class="flex shrink-0 flex-wrap gap-1.5">
                            <a
                                :href="fillUrl(crmUrlTpl, row.id)"
                                class="inline-flex items-center rounded-md bg-[var(--accent)]/15 px-2.5 py-1 text-[11px] font-semibold text-[var(--accent)] no-underline ring-1 ring-[var(--accent-border)] hover:bg-[var(--accent)]/25"
                            >CRM</a>
                            <a
                                v-if="editUrlTpl"
                                :href="fillUrl(editUrlTpl, row.id)"
                                class="inline-flex items-center rounded-md border border-[var(--border)] bg-[var(--surface)] px-2.5 py-1 text-[11px] font-semibold text-[var(--muted)] no-underline hover:border-[var(--accent-border)] hover:text-[var(--text)]"
                            >Edit</a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>
</template>
