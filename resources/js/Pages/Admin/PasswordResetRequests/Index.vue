<script setup>
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppShell from '../../../Layouts/AppShell.vue';

const page = usePage();
const p = computed(() => page.props);

const breadcrumbs = computed(() => [
    { label: 'Dashboard', href: p.value.flowos?.homeUrl || '/admin' },
    { label: 'Password reset requests' },
]);

const list = computed(() => (Array.isArray(p.value.requests) ? p.value.requests : []));

function resolveRequest(url) {
    if (!confirm('Mark this request as resolved after you have reset the password?')) {
        return;
    }
    router.post(url, {}, { preserveScroll: true });
}
</script>

<template>
    <AppShell title="Password reset requests" :breadcrumbs="breadcrumbs">
        <div class="mb-6">
            <h2 class="text-2xl font-bold tracking-tight text-[var(--text)]">Password reset requests</h2>
            <p class="mt-1 text-sm text-[var(--muted)]">
                Employees who asked for a manual reset. Reset their password on the Employees page, then mark the row resolved.
            </p>
        </div>

        <div class="data-surface overflow-hidden rounded-[var(--radius-lg)]">
            <template v-if="!list.length">
                <p class="p-6 text-sm text-[var(--muted)]">No pending password reset requests.</p>
            </template>
            <template v-else>
                <div class="max-h-[min(70vh,720px)] overflow-auto">
                    <table class="w-full border-collapse text-[13px]">
                        <thead>
                            <tr class="border-b border-[var(--border)] bg-[var(--surface2)] text-left">
                                <th class="whitespace-nowrap px-4 py-3 font-semibold text-[var(--muted)]">Requested</th>
                                <th class="px-4 py-3 font-semibold text-[var(--muted)]">Employee</th>
                                <th class="px-4 py-3 font-semibold text-[var(--muted)]">Identifier used</th>
                                <th class="px-4 py-3 font-semibold text-[var(--muted)]">IP</th>
                                <th class="w-px px-4 py-3 font-semibold text-[var(--muted)]" />
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="row in list" :key="row.id" class="border-t border-[var(--border)]/50">
                                <td class="whitespace-nowrap px-4 py-3 text-[var(--muted)]">{{ row.created_label }}</td>
                                <td class="px-4 py-3">
                                    <strong class="text-[var(--text)]">{{ row.employee_name }}</strong>
                                    <span class="text-[var(--muted)]"> · @{{ row.username }}</span>
                                </td>
                                <td class="max-w-[220px] break-words px-4 py-3 text-[var(--text)]">{{ row.identifier_used }}</td>
                                <td class="px-4 py-3 font-mono text-xs text-[var(--muted)]">{{ row.ip_address }}</td>
                                <td class="px-4 py-3">
                                    <button
                                        type="button"
                                        class="rounded-lg border border-[var(--accent)]/50 bg-[var(--accent)]/15 px-3.5 py-2 text-xs font-semibold text-[var(--accent)] transition hover:bg-[var(--accent)]/25"
                                        @click="resolveRequest(row.resolve_url)"
                                    >
                                        Mark resolved
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </template>
        </div>

        <div class="data-surface mt-6 rounded-[var(--radius-lg)] p-4 text-sm text-[var(--muted)]">
            <Link :href="p.employeesUrl" class="font-semibold text-[var(--accent)] hover:underline">Open Employees</Link>
            to set a new password for a team member.
        </div>
    </AppShell>
</template>
