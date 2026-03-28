<script setup>
import { Head, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppShell from '../../Layouts/AppShell.vue';

const page = usePage();

const props = defineProps({
    isHr: { type: Boolean, default: false },
    updateUrl: { type: String, required: true },
});

const flowos = computed(() => page.props.flowos ?? {});

const breadcrumbs = computed(() => {
    if (props.isHr) {
        return [];
    }

    return [
        { label: 'Account', href: null },
        { label: 'Change password', href: null },
    ];
});

const form = useForm({
    current_password: '',
    password: '',
    password_confirmation: '',
});

const status = computed(() => page.props.flash?.status ?? '');

function submit() {
    form.post(props.updateUrl);
}
</script>

<template>
    <Head title="Change password" />

    <AppShell title="Change password" :breadcrumbs="breadcrumbs">
        <div class="mx-auto w-full max-w-[420px] space-y-5">
            <p class="text-sm text-[var(--muted)]">
                {{
                    isHr
                        ? 'Update your login password.'
                        : 'Use a strong password (8+ characters, letters and a number or symbol.)'
                }}
            </p>

            <div
                v-if="status"
                class="rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-[13px] text-emerald-200"
                role="status"
            >
                {{ status }}
            </div>

            <div class="data-surface rounded-[var(--radius-lg)] border border-[var(--border)] p-5">
                <form class="space-y-4" @submit.prevent="submit">
                    <div>
                        <label class="mb-1 block text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]" for="current_password"
                            >Current password</label
                        >
                        <input
                            id="current_password"
                            v-model="form.current_password"
                            type="password"
                            name="current_password"
                            required
                            autocomplete="current-password"
                            class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-sm text-[var(--text)] outline-none focus:border-[var(--accent)]"
                        />
                        <p v-if="form.errors.current_password" class="mt-1 text-[12px] text-red-300">{{ form.errors.current_password }}</p>
                    </div>
                    <div>
                        <label class="mb-1 block text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]" for="password"
                            >New password</label
                        >
                        <input
                            id="password"
                            v-model="form.password"
                            type="password"
                            name="password"
                            required
                            autocomplete="new-password"
                            class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-sm text-[var(--text)] outline-none focus:border-[var(--accent)]"
                        />
                        <p v-if="form.errors.password" class="mt-1 text-[12px] text-red-300">{{ form.errors.password }}</p>
                    </div>
                    <div>
                        <label class="mb-1 block text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]" for="password_confirmation"
                            >Confirm new password</label
                        >
                        <input
                            id="password_confirmation"
                            v-model="form.password_confirmation"
                            type="password"
                            name="password_confirmation"
                            required
                            autocomplete="new-password"
                            class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-sm text-[var(--text)] outline-none focus:border-[var(--accent)]"
                        />
                    </div>
                    <button
                        type="submit"
                        class="w-full rounded-lg bg-gradient-to-br from-[var(--accent-secondary,#6366f1)] to-[var(--accent,#4f46e5)] py-2.5 text-sm font-bold text-white transition hover:opacity-95"
                        :disabled="form.processing"
                    >
                        {{ form.processing ? 'Saving…' : 'Save password' }}
                    </button>
                </form>
            </div>

            <p class="text-center text-[12px] text-[var(--muted)]">
                <a :href="flowos.homeUrl" class="font-semibold text-[var(--accent)] no-underline hover:underline">← Back to dashboard</a>
            </p>
        </div>
    </AppShell>
</template>
