<script setup>
import { Head, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const page = usePage();

const props = defineProps({
    identifier: { type: String, default: '' },
    loginUrl: { type: String, required: true },
    storeUrl: { type: String, required: true },
});

const form = useForm({
    identifier: props.identifier,
});

const successName = computed(() => page.props.flash?.forgot_password_success ?? '');

function toggleTheme() {
    const next = document.documentElement.getAttribute('data-theme') === 'light' ? 'dark' : 'light';
    document.documentElement.setAttribute('data-theme', next);
    try {
        localStorage.setItem('sst-theme', next);
    } catch {
        //
    }
}

function submit() {
    form.post(props.storeUrl, { preserveScroll: true });
}
</script>

<template>
    <Head title="Forgot password" />

    <div class="fp-root relative z-[2] flex min-h-dvh flex-col items-center justify-center px-6 py-10">
        <div class="absolute inset-0 -z-10 bg-[var(--gradient-orb)] opacity-90" aria-hidden="true" />
        <div class="mb-4 flex w-full max-w-[420px] justify-end">
            <button
                type="button"
                class="flex h-10 w-10 items-center justify-center rounded-[10px] border border-[var(--border)] bg-[var(--surface)] text-[var(--muted)] transition hover:border-[var(--accent)] hover:text-[var(--accent)]"
                aria-label="Toggle theme"
                @click="toggleTheme"
            >
                <svg class="icon-sun" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <circle cx="12" cy="12" r="5" />
                    <path d="M12 1v2M12 21v2M4.22 4.22l1.42 1.42M18.36 18.36l1.42 1.42M1 12h2M21 12h2M4.22 19.78l1.42-1.42M18.36 5.64l1.42-1.42" />
                </svg>
            </button>
        </div>
        <div class="mb-5 text-center">
            <p class="text-lg font-extrabold tracking-tight text-[var(--text)]">SST Ventures</p>
            <p class="mt-1 text-xs font-semibold text-[var(--muted)]">Business Operating System</p>
        </div>
        <div class="w-full max-w-[420px] rounded-[20px] border border-[var(--border)] bg-[var(--surface)] px-9 py-8 shadow-[0_24px_48px_rgba(0,0,0,0.2)]">
            <h1 class="mb-2 text-center text-lg font-bold text-[var(--text)]">Forgot password</h1>
            <p class="mb-2 text-center text-[13px] leading-relaxed text-[var(--muted)]">
                Enter your name, username, mobile, or email. An admin will reset your password.
            </p>
            <p class="mb-6 text-center text-xs leading-relaxed text-[var(--muted)]">
                You’ll stay on this page after sending the request. An administrator will follow up on the Employees screen.
            </p>

            <div
                v-if="successName"
                class="mb-5 rounded-[10px] border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-[13px] text-emerald-200"
                role="status"
            >
                Request sent. Admin will reset your password for {{ successName }}. You can close this page.
            </div>

            <form v-else class="space-y-5" @submit.prevent="submit">
                <div v-if="form.errors.identifier" class="rounded-[10px] border border-red-500/30 bg-red-500/10 px-4 py-3 text-[13px] text-red-200">
                    {{ form.errors.identifier }}
                </div>
                <div>
                    <label class="mb-2 block text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]" for="identifier"
                        >Name, Username, Mobile, or Email</label
                    >
                    <input
                        id="identifier"
                        v-model="form.identifier"
                        type="text"
                        name="identifier"
                        maxlength="500"
                        autocomplete="username"
                        required
                        class="w-full rounded-[10px] border border-[var(--border)] bg-[var(--surface2)] px-4 py-3.5 text-sm text-[var(--text)] outline-none focus:border-[var(--accent)] focus:shadow-[0_0_0_3px_var(--accent-bg)]"
                        placeholder="e.g. Sathish / sathish / 9876543210 / email@example.com"
                    />
                </div>
                <button
                    type="submit"
                    class="w-full rounded-[10px] border-0 bg-gradient-to-br from-[var(--accent-secondary)] to-[var(--accent)] py-3.5 text-sm font-bold text-[var(--on-accent)] transition hover:-translate-y-px hover:shadow-[0_6px_20px_var(--accent-border)]"
                    :disabled="form.processing"
                >
                    {{ form.processing ? 'Sending…' : 'Send request' }}
                </button>
            </form>

            <a :href="loginUrl" class="mt-5 block text-center text-[13px] font-semibold text-[var(--accent)] no-underline hover:underline">
                Back to login
            </a>
        </div>
    </div>
</template>
