<script setup>
import { Link, useForm, usePage } from '@inertiajs/vue3';
import { watch } from 'vue';
import AppShell from '../../../Layouts/AppShell.vue';

const page = usePage();

function buildForm() {
    const rows = page.props.divisionRows || [];
    const o = {};
    for (const row of rows) {
        o[row.setting_key] = row.value;
    }

    return o;
}

const form = useForm(buildForm());

watch(
    () => page.url,
    () => {
        form.defaults(buildForm());
        form.reset();
    },
    { immediate: true },
);

function applySuggested(row) {
    form[row.setting_key] = row.suggested;
}

function submit() {
    form.post(page.props.updateUrl, { preserveScroll: true });
}
</script>

<template>
    <AppShell title="Invoice numbers" :breadcrumbs="[{ label: 'Settings', href: page.props.settingsHubUrl }, { label: 'Invoice numbers' }]">
        <div class="mb-6">
            <h2 class="text-2xl font-bold tracking-tight text-[var(--text)]">Next invoice number by division</h2>
            <p class="mt-1 text-sm text-[var(--muted)]">Admin only · Per-division next sequence</p>
        </div>
        <p class="mb-6 max-w-2xl text-[13px] leading-relaxed text-[var(--muted)]">
            Set the next numeric suffix per division. Values are stored in
            <code class="rounded bg-[var(--surface2)] px-1 py-0.5 text-[11px]">company_settings</code> (e.g.
            <code class="rounded bg-[var(--surface2)] px-1 py-0.5 text-[11px]">gc_invoice_next</code>). If no value is saved yet, the form shows
            <strong class="text-[var(--text)]">current max + 1</strong> from existing invoices.
        </p>

        <template v-if="!page.props.hasDivisionsTable || !page.props.hasSettingsTable">
            <div class="rounded-xl border border-amber-500/30 bg-amber-500/10 px-5 py-4 text-[13px] text-amber-100" role="status">
                Required tables are missing. Ensure <code class="rounded bg-black/20 px-1">divisions</code> and
                <code class="rounded bg-black/20 px-1">company_settings</code> exist.
            </div>
        </template>
        <template v-else-if="!page.props.divisionRows?.length">
            <div class="rounded-xl border border-[var(--border)] bg-[var(--surface)] px-5 py-10 text-center text-[13px] text-[var(--muted)]">
                No active divisions found.
            </div>
        </template>
        <template v-else>
            <form class="overflow-hidden rounded-[var(--radius,12px)] border border-[var(--border)] bg-[var(--surface)]" @submit.prevent="submit">
                <div class="border-b border-[var(--border)] px-5 py-3.5">
                    <h3 class="text-[13px] font-bold text-[var(--text)]">Division sequence</h3>
                    <p class="mt-0.5 text-[11px] text-[var(--muted)]">Minimum value 1 · “Current max” is parsed from the latest matching invoice number</p>
                </div>
                <div class="divide-y divide-[var(--border)] px-5 py-2">
                    <div
                        v-for="row in page.props.divisionRows"
                        :key="row.setting_key"
                        class="flex flex-col gap-3 py-4 sm:flex-row sm:flex-wrap sm:items-center sm:gap-4"
                    >
                        <div class="min-w-[100px]">
                            <div class="text-[13px] font-bold text-[var(--text)]">{{ row.code }}</div>
                            <div v-if="row.name" class="text-[11px] text-[var(--muted)]">{{ row.name }}</div>
                        </div>
                        <div class="flex flex-1 flex-wrap items-center gap-3">
                            <div class="flex flex-col gap-1">
                                <label class="text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]" :for="'field-' + row.setting_key">
                                    Next number
                                </label>
                                <input
                                    :id="'field-' + row.setting_key"
                                    v-model="form[row.setting_key]"
                                    type="number"
                                    min="1"
                                    required
                                    class="w-32 rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)] outline-none focus:border-[var(--accent)] focus:ring-2 focus:ring-[var(--accent-bg)]"
                                    @focus="($event.target).select()"
                                />
                            </div>
                            <p class="text-[12px] text-[var(--muted)]">
                                Current max: <span class="font-semibold text-[var(--text)]">{{ row.current_max }}</span>
                                · Suggested:
                                <button
                                    type="button"
                                    class="font-semibold text-[var(--accent)] underline decoration-dotted underline-offset-2 hover:no-underline"
                                    @click="applySuggested(row)"
                                >
                                    {{ row.suggested }}
                                </button>
                            </p>
                        </div>
                    </div>
                </div>
                <div v-if="Object.keys(form.errors).length" class="border-t border-[var(--border)] px-5 py-3 text-[13px] text-red-300">
                    {{ form.errors[Object.keys(form.errors)[0]] }}
                </div>
                <div class="flex flex-col gap-3 border-t border-[var(--border)] bg-[var(--surface2)]/40 px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
                    <Link :href="page.props.settingsHubUrl" class="text-[13px] font-semibold text-[var(--accent)] no-underline hover:underline">
                        ← Back to settings
                    </Link>
                    <button
                        type="submit"
                        class="inline-flex items-center justify-center rounded-lg bg-[var(--accent)] px-6 py-2.5 text-[13px] font-bold text-[var(--on-accent)] transition hover:opacity-95"
                        :disabled="form.processing"
                    >
                        Save next numbers
                    </button>
                </div>
            </form>
        </template>
    </AppShell>
</template>
