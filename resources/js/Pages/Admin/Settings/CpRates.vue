<script setup>
import { Link, useForm, usePage } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import AppShell from '../../../Layouts/AppShell.vue';

const page = usePage();

function buildRatesForm() {
    const rates = {};
    for (const cat of page.props.categories || []) {
        for (const row of cat.rows || []) {
            rates[String(row.id)] = row.setting_value;
        }
    }

    return { rates };
}

const form = useForm(buildRatesForm());

watch(
    () => page.url,
    () => {
        form.defaults(buildRatesForm());
        form.reset();
    },
    { immediate: true },
);

const originals = computed(() => page.props.originals || {});

function rateDirty(id) {
    const k = String(id);
    const v = parseFloat(form.rates[k]);
    const o = parseFloat(originals.value[k]);
    if (Number.isNaN(v) || Number.isNaN(o)) {
        return false;
    }

    return Math.abs(v - o) > 0.001;
}

function inputClass(id) {
    return rateDirty(id)
        ? 'border-amber-400 text-amber-100 ring-1 ring-amber-500/40'
        : 'border-[var(--border)] text-[var(--text)]';
}

function resetAll() {
    for (const k of Object.keys(originals.value)) {
        const n = parseFloat(originals.value[k]);
        form.rates[k] = Number.isNaN(n) ? 0 : n;
    }
}

function submit() {
    form.post(page.props.updateUrl, { preserveScroll: true });
}
</script>

<template>
    <AppShell title="CP rate card" :breadcrumbs="[{ label: 'Settings', href: page.props.settingsHubUrl }, { label: 'CP rates' }]">
        <div class="mb-6">
            <h2 class="text-2xl font-bold tracking-tight text-[var(--text)]">CP rate card</h2>
            <p class="mt-1 text-sm text-[var(--muted)]">Admin only · Future quotations only</p>
        </div>

        <template v-if="!page.props.hasTable">
            <div class="rounded-xl border border-amber-500/30 bg-amber-500/10 px-5 py-4 text-[13px] text-amber-100" role="status">
                Table <code class="rounded bg-black/20 px-1.5 py-0.5 text-[12px]">cp_pricing_settings</code> is missing. Import your legacy schema or
                run migrations.
            </div>
        </template>
        <template v-else-if="!page.props.categories?.length">
            <div class="rounded-xl border border-[var(--border)] bg-[var(--surface)] px-5 py-10 text-center text-[13px] text-[var(--muted)]">
                No pricing rows found. Seed <code class="rounded bg-[var(--surface2)] px-1">cp_pricing_settings</code> to manage rates here.
            </div>
        </template>
        <template v-else>
            <div class="mb-6 flex gap-3 rounded-xl border border-[var(--accent-border)] bg-[var(--accent-bg)] px-4 py-3.5 text-[13px] text-[var(--accent)]">
                <span class="flex shrink-0 items-start pt-0.5 text-amber-400" aria-hidden="true">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"
                        />
                    </svg>
                </span>
                <div>
                    <strong class="text-[var(--text)]">Admin control</strong>
                    <span class="text-[var(--muted)]"> — These rates power the quotation calculator. Changes apply to </span>
                    <strong class="text-[var(--text)]">new</strong>
                    <span class="text-[var(--muted)]"> quotations only; saved quotes are unchanged.</span>
                </div>
            </div>

            <form @submit.prevent="submit">
                <section
                    v-for="block in page.props.categories"
                    :key="block.category"
                    class="mb-4 overflow-hidden rounded-[var(--radius,12px)] border border-[var(--border)] bg-[var(--surface)]"
                >
                    <div class="flex items-center gap-2.5 border-b border-[var(--border)] px-5 py-3.5">
                        <span class="text-lg" aria-hidden="true">{{ block.icon }}</span>
                        <div>
                            <h3 class="text-[13px] font-bold text-[var(--text)]">{{ block.label }}</h3>
                            <p class="mt-0.5 text-[11px] text-[var(--muted)]">{{ block.rows.length }} settings</p>
                        </div>
                    </div>
                    <div
                        v-for="row in block.rows"
                        :key="row.id"
                        class="flex flex-col gap-3 border-b border-[var(--border)] px-5 py-3.5 last:border-b-0 hover:bg-[var(--accent-bg)]/40 sm:flex-row sm:items-center sm:justify-between sm:gap-4"
                    >
                        <div class="min-w-0 flex-1">
                            <div class="text-[13px] font-medium text-[var(--text)]">{{ row.setting_label }}</div>
                            <div class="mt-0.5 font-mono text-[11px] text-[var(--muted)]">{{ row.setting_key }}</div>
                            <div v-if="row.updated_at_label" class="mt-1 text-[10px] text-[var(--muted)]">Last updated: {{ row.updated_at_label }}</div>
                        </div>
                        <div class="flex items-center gap-2">
                            <span class="text-sm font-bold text-[var(--accent)]">₹</span>
                            <input
                                v-model.number="form.rates[String(row.id)]"
                                type="number"
                                min="0"
                                step="0.01"
                                max="100000"
                                :class="inputClass(row.id)"
                                class="w-[7rem] rounded-lg border bg-[var(--surface2)] px-3 py-2 text-right text-sm font-bold outline-none transition focus:border-[var(--accent)] focus:ring-2 focus:ring-[var(--accent-bg)]"
                            />
                        </div>
                    </div>
                </section>

                <div v-if="Object.keys(form.errors).length" class="mb-4 rounded-lg border border-amber-500/30 bg-amber-500/10 px-4 py-2 text-[13px] text-amber-100">
                    {{ form.errors.rates || form.errors[Object.keys(form.errors)[0]] }}
                </div>

                <div class="flex flex-col gap-3 pb-8 sm:flex-row sm:items-center">
                    <button
                        type="submit"
                        class="inline-flex items-center justify-center rounded-[10px] bg-gradient-to-br from-[var(--accent-secondary)] to-[var(--accent)] px-8 py-3 text-[14px] font-bold text-[var(--on-accent)] shadow-lg shadow-[var(--accent-bg)] transition hover:-translate-y-px hover:shadow-md"
                        :disabled="form.processing"
                    >
                        Save all rates
                    </button>
                    <button
                        type="button"
                        class="inline-flex items-center justify-center rounded-[10px] border border-[var(--border)] bg-transparent px-5 py-3 text-[13px] font-semibold text-[var(--muted)] transition hover:text-[var(--text)]"
                        @click="resetAll"
                    >
                        Reset changes
                    </button>
                    <Link :href="page.props.settingsHubUrl" class="text-[13px] font-semibold text-[var(--accent)] no-underline hover:underline sm:ml-auto">
                        Settings hub →
                    </Link>
                </div>
            </form>
        </template>
    </AppShell>
</template>
