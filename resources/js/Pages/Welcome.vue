<script setup>
import { Head, Link } from '@inertiajs/vue3';

defineProps({
    loginUrl: { type: String, required: true },
    forgotPasswordUrl: { type: String, required: true },
});
</script>

<template>
    <Head title="Welcome" />

    <div
        class="flowos-welcome relative flex min-h-dvh items-center justify-center overflow-hidden px-6 py-8"
        style="padding-top: max(24px, env(safe-area-inset-top)); padding-bottom: max(24px, env(safe-area-inset-bottom))"
    >
        <div class="flowos-ambient pointer-events-none" aria-hidden="true">
            <div class="flowos-ambient__blob flowos-ambient__blob--a" />
            <div class="flowos-ambient__blob flowos-ambient__blob--b" />
        </div>
        <div class="relative z-10 w-full max-w-[420px]">
            <div
                class="flowos-welcome-card glass-panel rounded-[20px] border border-[var(--border)] p-8 shadow-[0_24px_56px_rgba(0,0,0,0.22)] ring-1 ring-[var(--border)]"
            >
                <p class="mb-1 text-[12px] font-bold uppercase tracking-[0.12em] text-[var(--muted)]">
                    SST Greenchip Solutions
                </p>
                <h1 class="mb-2 text-2xl font-extrabold tracking-tight text-[var(--text)]">SST Ventures OS</h1>
                <p class="mb-6 text-sm leading-relaxed text-[var(--muted)]">
                    Jobs, customers, invoices, and operations in one place. Sign in to open your workspace.
                </p>
                <div class="flex flex-wrap gap-3">
                    <Link
                        :href="loginUrl"
                        class="inline-flex items-center justify-center rounded-[10px] bg-gradient-to-br from-[var(--accent-secondary,#6366f1)] to-[var(--accent,#4f46e5)] px-5 py-3 text-sm font-bold text-[var(--on-accent)] shadow-[0_4px_24px_var(--accent-bg)] transition duration-200 hover:-translate-y-px hover:shadow-[0_8px_28px_var(--accent-bg)] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[var(--accent)] active:translate-y-0"
                    >
                        Sign in
                    </Link>
                    <Link
                        :href="forgotPasswordUrl"
                        class="inline-flex items-center justify-center rounded-[10px] border border-[var(--border)] bg-[color-mix(in_srgb,var(--surface)_40%,transparent)] px-5 py-3 text-sm font-bold text-[var(--text)] transition duration-200 hover:border-[var(--accent)] hover:text-[var(--accent)] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[var(--accent)]"
                    >
                        Forgot password
                    </Link>
                </div>
            </div>
        </div>
    </div>
</template>
