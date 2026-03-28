<script setup>
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import CustomerSearchCombobox from '../../../Components/CustomerSearchCombobox.vue';
import AppShell from '../../../Layouts/AppShell.vue';

const page = usePage();

const props = defineProps({
    hasCustomersTable: { type: Boolean, default: false },
    divisions: { type: Array, default: () => [] },
    customerSearchUrl: { type: String, required: true },
    crmUrlTpl: { type: String, required: true },
    editUrlTpl: { type: String, required: true },
    employeeDashboardUrl: { type: String, required: true },
    employeeCustomersIndexUrl: { type: String, required: true },
    employeeCustomersCreateUrl: { type: String, required: true },
    storeUrl: { type: String, required: true },
    formOld: { type: Object, default: () => ({}) },
});

const fo = computed(() => props.formOld || {});

const form = useForm({
    name: fo.value.name ?? '',
    mobile: fo.value.mobile ?? '',
    mobile2: fo.value.mobile2 ?? '',
    email: fo.value.email ?? '',
    address: fo.value.address ?? '',
    area: fo.value.area ?? '',
    division_id: fo.value.division_id ?? '0',
    site_type: fo.value.site_type ?? 'home',
    notes: fo.value.notes ?? '',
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
        if (o.address !== undefined) {
            form.address = o.address;
        }
        if (o.area !== undefined) {
            form.area = o.area;
        }
        if (o.division_id !== undefined) {
            form.division_id = o.division_id;
        }
        if (o.site_type !== undefined) {
            form.site_type = o.site_type;
        }
        if (o.notes !== undefined) {
            form.notes = o.notes;
        }
    },
    { deep: true },
);

const errors = computed(() => page.props.errors || {});

const breadcrumbs = computed(() => [
    { label: 'Customers', href: props.employeeCustomersIndexUrl },
    { label: 'Add Customer' },
]);

function submit() {
    form.post(props.storeUrl);
}

const flashSuccess = computed(() => page.props.flash?.success ?? '');
const flashNewId = computed(() => page.props.flash?.new_customer_id ?? null);
</script>

<template>
    <div>
        <Head title="Add Customer" />

        <AppShell title="Add New Customer" :breadcrumbs="breadcrumbs">
            <div class="space-y-5">
                <div>
                    <h1 class="text-xl font-bold text-[var(--text)]">Add New Customer</h1>
                    <p class="mt-1 text-[13px] text-[var(--muted)]">Fill in customer details below</p>
                </div>

                <div v-if="!hasCustomersTable" class="rounded-xl border border-amber-500/30 bg-amber-500/10 px-5 py-4 text-[13px] text-amber-100" role="status">
                    The <code class="rounded bg-black/20 px-1.5 py-0.5 text-[12px]">customers</code> table is missing. Run migrations or import the legacy schema, then return here.
                </div>

                <template v-else>
                    <div
                        v-if="flashSuccess"
                        class="mb-5 flex flex-col gap-3 rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-[13px] text-emerald-100 sm:flex-row sm:items-center"
                        role="status"
                    >
                        <span class="flex-1">
                            {{ flashSuccess }}
                            <span v-if="flashNewId" class="mt-1 block text-[12px] text-[var(--muted)]"> Customer ID {{ flashNewId }} </span>
                        </span>
                        <Link
                            :href="employeeCustomersCreateUrl"
                            class="inline-flex shrink-0 items-center rounded-lg bg-emerald-600/30 px-3 py-1.5 text-[12px] font-semibold text-emerald-50 no-underline ring-1 ring-emerald-500/40 transition hover:bg-emerald-600/40"
                        >
                            + Add another
                        </Link>
                    </div>

                    <CustomerSearchCombobox
                        class="mb-6"
                        :search-url="customerSearchUrl"
                        :crm-url-tpl="crmUrlTpl"
                        :edit-url-tpl="editUrlTpl"
                        label="Quick lookup"
                        description="See if this customer already exists before you add a duplicate."
                    />

                    <form class="space-y-5" @submit.prevent="submit">
                        <section class="overflow-hidden rounded-[14px] border border-[var(--border)] bg-[var(--surface)]">
                            <div class="flex items-start gap-3 border-b border-[var(--border)] px-5 py-4">
                                <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-blue-500/15 text-lg" aria-hidden="true">👤</span>
                                <div>
                                    <h2 class="text-[13px] font-bold text-[var(--text)]">Basic Information</h2>
                                    <p class="mt-0.5 text-[11px] text-[var(--muted)]">Customer name and contact details</p>
                                </div>
                            </div>
                            <div class="grid gap-4 px-5 py-5 sm:grid-cols-2">
                                <div class="flex flex-col gap-1.5">
                                    <label class="text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]" for="cust-name">Full Name <span class="text-red-500">*</span></label>
                                    <input
                                        id="cust-name"
                                        v-model="form.name"
                                        type="text"
                                        required
                                        autocomplete="name"
                                        placeholder="e.g. Ravi Kumar"
                                        class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)] outline-none transition placeholder:text-[var(--muted)] focus:border-[var(--accent)] focus:ring-2 focus:ring-[var(--accent-bg)]"
                                    />
                                    <p v-if="errors.name" class="text-[12px] text-red-300">{{ errors.name }}</p>
                                </div>
                                <div class="flex flex-col gap-1.5">
                                    <label class="text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]" for="cust-mobile">Mobile Number <span class="text-red-500">*</span></label>
                                    <input
                                        id="cust-mobile"
                                        v-model="form.mobile"
                                        type="text"
                                        required
                                        inputmode="numeric"
                                        autocomplete="tel"
                                        maxlength="15"
                                        placeholder="10 digit mobile number"
                                        class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)] outline-none transition placeholder:text-[var(--muted)] focus:border-[var(--accent)] focus:ring-2 focus:ring-[var(--accent-bg)]"
                                    />
                                    <p class="text-[10px] text-[var(--muted)]">Used for WhatsApp communication</p>
                                    <p v-if="errors.mobile" class="text-[12px] text-red-300">{{ errors.mobile }}</p>
                                </div>
                                <div class="flex flex-col gap-1.5">
                                    <label class="text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]" for="cust-mobile2">Alternate Mobile</label>
                                    <input
                                        id="cust-mobile2"
                                        v-model="form.mobile2"
                                        type="text"
                                        inputmode="numeric"
                                        maxlength="15"
                                        placeholder="Optional second number"
                                        class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)] outline-none transition placeholder:text-[var(--muted)] focus:border-[var(--accent)] focus:ring-2 focus:ring-[var(--accent-bg)]"
                                    />
                                    <p v-if="errors.mobile2" class="text-[12px] text-red-300">{{ errors.mobile2 }}</p>
                                </div>
                                <div class="flex flex-col gap-1.5">
                                    <label class="text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]" for="cust-email">Email Address</label>
                                    <input
                                        id="cust-email"
                                        v-model="form.email"
                                        type="email"
                                        autocomplete="email"
                                        placeholder="Optional email"
                                        class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)] outline-none transition placeholder:text-[var(--muted)] focus:border-[var(--accent)] focus:ring-2 focus:ring-[var(--accent-bg)]"
                                    />
                                    <p v-if="errors.email" class="text-[12px] text-red-300">{{ errors.email }}</p>
                                </div>
                            </div>
                        </section>

                        <section class="overflow-hidden rounded-[14px] border border-[var(--border)] bg-[var(--surface)]">
                            <div class="flex items-start gap-3 border-b border-[var(--border)] px-5 py-4">
                                <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-cyan-500/15 text-lg" aria-hidden="true">📍</span>
                                <div>
                                    <h2 class="text-[13px] font-bold text-[var(--text)]">Location Details</h2>
                                    <p class="mt-0.5 text-[11px] text-[var(--muted)]">Address and site information</p>
                                </div>
                            </div>
                            <div class="space-y-4 px-5 py-5">
                                <div class="flex flex-col gap-1.5">
                                    <label class="text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]" for="cust-address">Full Address</label>
                                    <textarea
                                        id="cust-address"
                                        v-model="form.address"
                                        rows="3"
                                        placeholder="Door no, Street, Landmark…"
                                        class="min-h-[80px] w-full resize-y rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)] outline-none transition placeholder:text-[var(--muted)] focus:border-[var(--accent)] focus:ring-2 focus:ring-[var(--accent-bg)]"
                                    />
                                    <p v-if="errors.address" class="text-[12px] text-red-300">{{ errors.address }}</p>
                                </div>
                                <div class="grid gap-4 sm:grid-cols-2">
                                    <div class="flex flex-col gap-1.5">
                                        <label class="text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]" for="cust-area">Area / Locality</label>
                                        <input
                                            id="cust-area"
                                            v-model="form.area"
                                            type="text"
                                            placeholder="e.g. Mudichur, Tambaram"
                                            class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)] outline-none transition placeholder:text-[var(--muted)] focus:border-[var(--accent)] focus:ring-2 focus:ring-[var(--accent-bg)]"
                                        />
                                        <p v-if="errors.area" class="text-[12px] text-red-300">{{ errors.area }}</p>
                                    </div>
                                    <div class="flex flex-col gap-1.5">
                                        <label class="text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]" for="cust-site-type">Site Type</label>
                                        <select
                                            id="cust-site-type"
                                            v-model="form.site_type"
                                            class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)] outline-none transition focus:border-[var(--accent)] focus:ring-2 focus:ring-[var(--accent-bg)]"
                                        >
                                            <option value="home">🏠 Home</option>
                                            <option value="shop">🏪 Shop</option>
                                            <option value="office">🏢 Office</option>
                                            <option value="multi_floor">🏬 Multi Floor</option>
                                            <option value="other">📌 Other</option>
                                        </select>
                                        <p class="text-[10px] text-[var(--muted)]">Helps with CCTV camera suggestions</p>
                                        <p v-if="errors.site_type" class="text-[12px] text-red-300">{{ errors.site_type }}</p>
                                    </div>
                                </div>
                            </div>
                        </section>

                        <section class="overflow-hidden rounded-[14px] border border-[var(--border)] bg-[var(--surface)]">
                            <div class="flex items-start gap-3 border-b border-[var(--border)] px-5 py-4">
                                <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-violet-500/15 text-lg" aria-hidden="true">🏷️</span>
                                <div>
                                    <h2 class="text-[13px] font-bold text-[var(--text)]">Business Classification</h2>
                                    <p class="mt-0.5 text-[11px] text-[var(--muted)]">Division and additional notes</p>
                                </div>
                            </div>
                            <div class="grid gap-4 px-5 py-5 sm:grid-cols-2">
                                <div class="flex flex-col gap-1.5">
                                    <label class="text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]" for="cust-division">Primary Division</label>
                                    <select
                                        id="cust-division"
                                        v-model="form.division_id"
                                        class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)] outline-none transition focus:border-[var(--accent)] focus:ring-2 focus:ring-[var(--accent-bg)]"
                                    >
                                        <option value="0">— Select Division —</option>
                                        <option v-for="div in divisions" :key="div.id" :value="String(div.id)">{{ div.short_code }} — {{ div.name }}</option>
                                    </select>
                                    <p class="text-[10px] text-[var(--muted)]">Which division handles this customer</p>
                                    <p v-if="errors.division_id" class="text-[12px] text-red-300">{{ errors.division_id }}</p>
                                </div>
                                <div class="flex flex-col gap-1.5">
                                    <label class="text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]" for="cust-notes">Notes</label>
                                    <textarea
                                        id="cust-notes"
                                        v-model="form.notes"
                                        rows="3"
                                        placeholder="Any special notes about this customer…"
                                        class="min-h-[60px] w-full resize-y rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-3 py-2.5 text-[13px] text-[var(--text)] outline-none transition placeholder:text-[var(--muted)] focus:border-[var(--accent)] focus:ring-2 focus:ring-[var(--accent-bg)]"
                                    />
                                    <p v-if="errors.notes" class="text-[12px] text-red-300">{{ errors.notes }}</p>
                                </div>
                            </div>
                        </section>

                        <div class="flex flex-wrap items-center gap-3">
                            <button
                                type="submit"
                                class="inline-flex items-center justify-center rounded-lg bg-gradient-to-br from-[var(--accent-secondary,#6366f1)] to-[var(--accent,#4f46e5)] px-6 py-2.5 text-[13px] font-bold text-white shadow-sm transition hover:-translate-y-px hover:opacity-95 disabled:cursor-not-allowed disabled:opacity-60"
                                :disabled="form.processing"
                            >
                                {{ form.processing ? 'Saving…' : 'Save Customer' }}
                            </button>
                            <Link
                                :href="employeeDashboardUrl"
                                class="inline-flex items-center justify-center rounded-lg border border-[var(--border)] bg-transparent px-5 py-2.5 text-[13px] font-semibold text-[var(--muted)] no-underline transition hover:border-[var(--accent-border)] hover:text-[var(--text)]"
                            >
                                Cancel
                            </Link>
                        </div>
                    </form>
                </template>
            </div>
        </AppShell>
    </div>
</template>
