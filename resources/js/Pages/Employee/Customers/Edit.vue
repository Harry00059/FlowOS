<script setup>
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import AppShell from '../../../Layouts/AppShell.vue';

const page = usePage();

const props = defineProps({
    customer: { type: Object, required: true },
    divisions: { type: Array, default: () => [] },
    avatarColor: { type: String, default: '#6366f1' },
    employeeDashboardUrl: { type: String, required: true },
    employeeCustomersCreateUrl: { type: String, required: true },
    crmUrl: { type: String, required: true },
    updateUrl: { type: String, required: true },
    formOld: { type: Object, default: () => ({}) },
});

const fo = computed(() => props.formOld || {});
const c = computed(() => props.customer || {});

const siteKeys = ['home', 'shop', 'office', 'multi_floor', 'other'];

const siteTiles = {
    home: { emoji: '🏠', label: 'Home' },
    shop: { emoji: '🏪', label: 'Shop' },
    office: { emoji: '🏢', label: 'Office' },
    multi_floor: { emoji: '🏬', label: 'Multi Floor' },
    other: { emoji: '📌', label: 'Other' },
};

const stOld = computed(() => {
    const v = fo.value.site_type ?? c.value.site_type ?? 'home';
    return ['home', 'shop', 'office', 'multi_floor', 'other'].includes(v) ? v : 'home';
});

const siteType = ref(stOld.value);

watch(stOld, (v) => {
    siteType.value = v;
});

const initials = computed(() => {
    const name = String(c.value.name || '');
    if (!name) {
        return '?';
    }
    const parts = name.trim().split(/\s+/u).filter(Boolean);
    if (parts.length >= 2) {
        return (parts[0].slice(0, 1) + parts[parts.length - 1].slice(0, 1)).toUpperCase();
    }
    return name.slice(0, 1).toUpperCase();
});

const sinceLabel = computed(() => {
    const raw = c.value.created_at;
    if (!raw) {
        return '—';
    }
    try {
        return new Date(raw).toLocaleDateString('en-IN', { day: 'numeric', month: 'short', year: 'numeric' });
    } catch {
        return '—';
    }
});

const displayName = computed(() => String(c.value.name || '') || `Customer #${c.value.id}`);

const form = useForm({
    name: fo.value.name ?? String(c.value.name ?? ''),
    mobile: fo.value.mobile ?? String(c.value.mobile ?? ''),
    mobile2: fo.value.mobile2 ?? String(c.value.mobile2 ?? ''),
    email: fo.value.email ?? String(c.value.email ?? ''),
    area: fo.value.area ?? String(c.value.area ?? ''),
    address: fo.value.address ?? String(c.value.address ?? ''),
    division_id: fo.value.division_id !== undefined ? String(fo.value.division_id) : String(c.value.division_id ?? ''),
    site_type: stOld.value,
    notes: fo.value.notes ?? String(c.value.notes ?? ''),
});

watch(
    () => fo.value,
    (o) => {
        if (!o || typeof o !== 'object') {
            return;
        }
        if (o.name !== undefined) {
            form.name = o.name;
        }
        if (o.mobile !== undefined) {
            form.mobile = o.mobile;
        }
        if (o.mobile2 !== undefined) {
            form.mobile2 = o.mobile2;
        }
        if (o.email !== undefined) {
            form.email = o.email;
        }
        if (o.area !== undefined) {
            form.area = o.area;
        }
        if (o.address !== undefined) {
            form.address = o.address;
        }
        if (o.division_id !== undefined) {
            form.division_id = String(o.division_id);
        }
        if (o.site_type !== undefined) {
            form.site_type = o.site_type;
            siteType.value = o.site_type;
        }
        if (o.notes !== undefined) {
            form.notes = o.notes;
        }
    },
    { deep: true },
);

watch(siteType, (v) => {
    form.site_type = v;
});

const errors = computed(() => page.props.errors || {});

const breadcrumbs = computed(() => [
    { label: 'Customers', href: props.employeeCustomersCreateUrl },
    { label: displayName.value },
    { label: 'Edit' },
]);

function submit() {
    form.put(props.updateUrl);
}
</script>

<template>
    <div>
        <Head :title="`${displayName} — Edit Customer`" />

        <AppShell title="Edit Customer" :breadcrumbs="breadcrumbs">
            <div class="space-y-5">
                <div class="mb-5 flex flex-wrap gap-2">
                    <Link
                        :href="crmUrl"
                        class="inline-flex rounded-lg border border-[var(--accent-border)] bg-[var(--accent-bg)] px-4 py-2 text-[13px] font-semibold text-[var(--accent)] no-underline transition hover:opacity-95"
                    >
                        CRM profile · insights &amp; jobs
                    </Link>
                </div>

                <div class="mb-5 flex items-center gap-3.5 rounded-[var(--radius,12px)] border border-[var(--border)] bg-[var(--surface)] px-5 py-4">
                    <div
                        class="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl text-[15px] font-extrabold text-indigo-200 ring-2 ring-indigo-500/40"
                        :style="{ background: `${avatarColor}22`, color: avatarColor }"
                    >
                        {{ initials }}
                    </div>
                    <div class="min-w-0">
                        <div class="truncate text-[16px] font-extrabold text-[var(--text)]">{{ displayName }}</div>
                        <div class="mt-0.5 text-[12px] text-[var(--muted)]">Customer since {{ sinceLabel }}</div>
                    </div>
                </div>

                <form class="space-y-5" @submit.prevent="submit">
                    <section class="overflow-hidden rounded-[14px] border border-[var(--border)] bg-[var(--surface)]">
                        <div class="flex items-start gap-3 border-b border-[var(--border)] px-5 py-4">
                            <span class="text-[16px]" aria-hidden="true">📞</span>
                            <div>
                                <h2 class="text-[13px] font-bold text-[var(--text)]">Contact Details</h2>
                            </div>
                        </div>
                        <div class="space-y-4 px-5 py-5">
                            <div class="flex flex-col gap-1.5">
                                <label class="text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]" for="edit-name">Full Name <span class="text-red-500">*</span></label>
                                <input
                                    id="edit-name"
                                    v-model="form.name"
                                    type="text"
                                    required
                                    autocomplete="name"
                                    class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)] outline-none transition focus:border-[var(--accent)] focus:ring-2 focus:ring-[var(--accent-bg)]"
                                />
                                <p v-if="errors.name" class="text-[12px] text-red-300">{{ errors.name }}</p>
                            </div>
                            <div class="grid gap-4 sm:grid-cols-2">
                                <div class="flex flex-col gap-1.5">
                                    <label class="text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]" for="edit-mobile">Mobile 1</label>
                                    <input
                                        id="edit-mobile"
                                        v-model="form.mobile"
                                        type="text"
                                        inputmode="numeric"
                                        maxlength="15"
                                        placeholder="10-digit number"
                                        class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)] outline-none transition focus:border-[var(--accent)] focus:ring-2 focus:ring-[var(--accent-bg)]"
                                    />
                                    <p v-if="errors.mobile" class="text-[12px] text-red-300">{{ errors.mobile }}</p>
                                </div>
                                <div class="flex flex-col gap-1.5">
                                    <label class="text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]" for="edit-mobile2">Mobile 2</label>
                                    <input
                                        id="edit-mobile2"
                                        v-model="form.mobile2"
                                        type="text"
                                        inputmode="numeric"
                                        maxlength="15"
                                        placeholder="Alternate number"
                                        class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)] outline-none transition focus:border-[var(--accent)] focus:ring-2 focus:ring-[var(--accent-bg)]"
                                    />
                                    <p v-if="errors.mobile2" class="text-[12px] text-red-300">{{ errors.mobile2 }}</p>
                                </div>
                            </div>
                            <div class="grid gap-4 sm:grid-cols-2">
                                <div class="flex flex-col gap-1.5">
                                    <label class="text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]" for="edit-email">Email</label>
                                    <input
                                        id="edit-email"
                                        v-model="form.email"
                                        type="email"
                                        placeholder="customer@email.com"
                                        class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)] outline-none transition focus:border-[var(--accent)] focus:ring-2 focus:ring-[var(--accent-bg)]"
                                    />
                                    <p v-if="errors.email" class="text-[12px] text-red-300">{{ errors.email }}</p>
                                </div>
                                <div class="flex flex-col gap-1.5">
                                    <label class="text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]" for="edit-division">Division</label>
                                    <select
                                        id="edit-division"
                                        v-model="form.division_id"
                                        class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)] outline-none transition focus:border-[var(--accent)] focus:ring-2 focus:ring-[var(--accent-bg)]"
                                    >
                                        <option v-for="d in divisions" :key="d.id" :value="String(d.id)">{{ d.short_code }} — {{ d.name }}</option>
                                    </select>
                                    <p v-if="errors.division_id" class="text-[12px] text-red-300">{{ errors.division_id }}</p>
                                </div>
                            </div>
                        </div>
                    </section>

                    <section class="overflow-hidden rounded-[14px] border border-[var(--border)] bg-[var(--surface)]">
                        <div class="flex items-start gap-3 border-b border-[var(--border)] px-5 py-4">
                            <span class="text-[16px]" aria-hidden="true">📍</span>
                            <div>
                                <h2 class="text-[13px] font-bold text-[var(--text)]">Location</h2>
                            </div>
                        </div>
                        <div class="space-y-4 px-5 py-5">
                            <div class="flex flex-col gap-1.5">
                                <label class="text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]" for="edit-area">Area / Locality</label>
                                <input
                                    id="edit-area"
                                    v-model="form.area"
                                    type="text"
                                    placeholder="e.g. Sholinganallur, Perungalathur"
                                    class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)] outline-none transition focus:border-[var(--accent)] focus:ring-2 focus:ring-[var(--accent-bg)]"
                                />
                                <p v-if="errors.area" class="text-[12px] text-red-300">{{ errors.area }}</p>
                            </div>
                            <div class="flex flex-col gap-1.5">
                                <label class="text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]" for="edit-address">Full Address</label>
                                <textarea
                                    id="edit-address"
                                    v-model="form.address"
                                    rows="3"
                                    placeholder="Door no, street, landmark…"
                                    class="min-h-[80px] w-full resize-y rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)] outline-none transition focus:border-[var(--accent)] focus:ring-2 focus:ring-[var(--accent-bg)]"
                                />
                                <p v-if="errors.address" class="text-[12px] text-red-300">{{ errors.address }}</p>
                            </div>
                            <div class="flex flex-col gap-2">
                                <span class="text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">Site Type</span>
                                <div class="grid grid-cols-2 gap-2 sm:grid-cols-4 lg:grid-cols-5">
                                    <button
                                        v-for="val in siteKeys"
                                        :key="val"
                                        type="button"
                                        class="rounded-lg border px-2 py-2.5 text-center text-[12px] font-semibold transition outline-none focus-visible:ring-2 focus-visible:ring-[var(--accent)]"
                                        :class="
                                            siteType === val
                                                ? 'border-[var(--accent)] bg-[var(--accent-bg)] text-[var(--accent)]'
                                                : 'border-[var(--border)] bg-[var(--surface2)] text-[var(--muted)] hover:border-[var(--accent-border)] hover:text-[var(--text)]'
                                        "
                                        @click="siteType = val"
                                    >
                                        <span class="mb-1 block text-[1.15rem] leading-none" aria-hidden="true">{{ siteTiles[val].emoji }}</span>
                                        {{ siteTiles[val].label }}
                                    </button>
                                </div>
                                <p v-if="errors.site_type" class="text-[12px] text-red-300">{{ errors.site_type }}</p>
                            </div>
                        </div>
                    </section>

                    <section class="overflow-hidden rounded-[14px] border border-[var(--border)] bg-[var(--surface)]">
                        <div class="flex items-start gap-3 border-b border-[var(--border)] px-5 py-4">
                            <span class="text-[16px]" aria-hidden="true">📝</span>
                            <div>
                                <h2 class="text-[13px] font-bold text-[var(--text)]">Notes</h2>
                            </div>
                        </div>
                        <div class="px-5 py-5">
                            <div class="flex flex-col gap-1.5">
                                <label class="text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]" for="edit-notes">Internal Notes</label>
                                <textarea
                                    id="edit-notes"
                                    v-model="form.notes"
                                    rows="3"
                                    placeholder="Any special instructions, preferences…"
                                    class="min-h-[80px] w-full resize-y rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)] outline-none transition focus:border-[var(--accent)] focus:ring-2 focus:ring-[var(--accent-bg)]"
                                />
                                <p v-if="errors.notes" class="text-[12px] text-red-300">{{ errors.notes }}</p>
                            </div>
                            <button
                                type="submit"
                                class="mt-4 flex w-full items-center justify-center rounded-[10px] bg-gradient-to-br from-[var(--accent-secondary,#6366f1)] to-[var(--accent,#4f46e5)] py-3 text-[14px] font-bold text-white shadow-sm transition hover:-translate-y-px hover:opacity-95 disabled:cursor-not-allowed disabled:opacity-60"
                                :disabled="form.processing"
                            >
                                {{ form.processing ? 'Saving…' : '💾 Save Changes' }}
                            </button>
                        </div>
                    </section>
                </form>
            </div>
        </AppShell>
    </div>
</template>
