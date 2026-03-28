<script setup>
import { Link, useForm, usePage } from '@inertiajs/vue3';
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';
import AppShell from '../../../Layouts/AppShell.vue';

const page = usePage();
const p = computed(() => page.props);

const breadcrumbs = computed(() => [
    { label: 'Settings', href: p.value.settingsHubUrl },
    { label: p.value.sectionMeta?.title || 'Section' },
]);

function sectionFormFields() {
    const s = page.props.section;
    const st = page.props.settings || {};
    switch (s) {
        case 'company':
            return {
                section: 'company',
                company_name: st.company_name || '',
                company_tagline: st.company_tagline || '',
                address: st.address || '',
                phone: st.phone || '',
                phone2: st.phone2 || '',
                email: st.email || '',
            };
        case 'tax':
            return {
                section: 'tax',
                gstin: st.gstin || '',
                state: st.state || '',
                state_code: st.state_code || '',
                gst_rate: String(st.gst_rate ?? '18'),
                currency: st.currency || 'INR',
                invoice_prefix: st.invoice_prefix || '',
                invoice_approval_threshold: String(st.invoice_approval_threshold ?? '0'),
            };
        case 'banking':
            return {
                section: 'banking',
                bank_name: st.bank_name || '',
                bank_account: st.bank_account || '',
                bank_ifsc: st.bank_ifsc || '',
                bank_branch: st.bank_branch || '',
                upi_id: st.upi_id || '',
            };
        case 'appearance':
            return {
                section: 'appearance',
                invoice_footer: st.invoice_footer || '',
            };
        default:
            return { section: s || '' };
    }
}

const form = useForm(sectionFormFields());
const dirty = ref(false);

function resetFormFromProps() {
    form.defaults(sectionFormFields());
    form.reset();
    dirty.value = false;
}

watch(
    () => [page.props.section, page.url],
    () => {
        resetFormFromProps();
    },
    { immediate: true },
);

function markDirty() {
    dirty.value = true;
}

function submitSection() {
    form.post(p.value.updateUrl, {
        preserveScroll: true,
        onSuccess: () => {
            dirty.value = false;
            nextTick(() => {
                form.defaults(sectionFormFields());
                form.reset();
            });
        },
    });
}

const todayLabel = computed(() => {
    try {
        return new Date().toLocaleDateString(undefined, { day: '2-digit', month: 'short', year: 'numeric' });
    } catch {
        return '';
    }
});

onMounted(() => {
    document.body.classList.add('settings-lab-body');
});
onUnmounted(() => {
    document.body.classList.remove('settings-lab-body');
});
</script>

<template>
    <AppShell :title="p.sectionMeta?.title || 'Settings'" :breadcrumbs="breadcrumbs">
        <div class="settings-lab settings-lab--section [&_input]:font-[inherit] [&_select]:font-[inherit]">
            <div class="settings-lab__bg" aria-hidden="true" />

            <div class="admin-page-standard admin-page-stack settings-lab__shell settings-lab__shell--section">
                <header class="settings-lab__hero">
                    <p class="settings-lab__eyebrow">{{ p.sectionMeta?.eyebrow }}</p>
                    <h1 class="settings-lab__title">{{ p.sectionMeta?.title }}</h1>
                    <p class="settings-lab__lede">{{ p.sectionMeta?.subtitle }}</p>
                </header>

                <div
                    v-if="!p.hasSettingsTable"
                    class="rounded-2xl border border-amber-500/40 bg-amber-500/10 px-4 py-3.5 text-[0.9375rem] text-amber-100"
                >
                    <strong class="font-semibold">Database:</strong>
                    <code class="rounded bg-black/20 px-1">company_settings</code> is missing. Run migrations before editing.
                </div>

                <div class="settings-lab__split">
                    <nav class="settings-lab__nav" aria-label="Settings sections">
                        <p class="settings-lab__nav-label">Workspace</p>
                        <ul class="settings-lab__nav-list">
                            <li v-for="item in p.navSections || []" :key="item.key">
                                <Link
                                    :href="item.href"
                                    :class="[
                                        'settings-lab__nav-link',
                                        item.key === p.section ? 'settings-lab__nav-link--active' : '',
                                    ]"
                                >
                                    <span class="settings-lab__nav-text">{{ item.label }}</span>
                                </Link>
                            </li>
                        </ul>
                        <div class="settings-lab__nav-divider" />
                        <p class="settings-lab__nav-label">Tools</p>
                        <ul class="settings-lab__nav-list">
                            <li v-for="(tool, i) in p.toolsLinks || []" :key="i">
                                <Link :href="tool.href" class="settings-lab__nav-link settings-lab__nav-link--tool">
                                    <span class="settings-lab__nav-text">{{ tool.label }}</span>
                                </Link>
                            </li>
                        </ul>
                        <Link :href="p.settingsHubUrl" class="settings-lab__nav-back">← Overview</Link>
                    </nav>

                    <div class="settings-lab__main">
                        <form class="settings-lab__form" @submit.prevent="submitSection" @input="markDirty" @change="markDirty">
                            <div class="settings-lab__main-frame">
                                <!-- Company -->
                                <div v-if="p.section === 'company'" class="settings-lab__panel settings-lab__panel--tilt">
                                    <div class="grid gap-10 lg:grid-cols-[1fr_minmax(300px,420px)] lg:items-start lg:gap-12">
                                        <div class="settings-lab__fields flex flex-col gap-6">
                                            <div class="grid gap-5 sm:grid-cols-2">
                                                <div class="settings-lab__field">
                                                    <label class="settings-lab__label">Company name <span class="text-red-400">*</span></label>
                                                    <input v-model="form.company_name" type="text" required class="settings-lab__input" />
                                                    <p v-if="form.errors.company_name" class="mt-1 text-[12px] text-red-300">{{ form.errors.company_name }}</p>
                                                </div>
                                                <div class="settings-lab__field">
                                                    <label class="settings-lab__label">Tagline</label>
                                                    <input v-model="form.company_tagline" type="text" class="settings-lab__input" placeholder="Your business. One system." />
                                                </div>
                                            </div>
                                            <div class="settings-lab__field">
                                                <label class="settings-lab__label">Address <span class="text-red-400">*</span></label>
                                                <input v-model="form.address" type="text" required class="settings-lab__input" />
                                            </div>
                                            <div class="grid gap-5 sm:grid-cols-2">
                                                <div class="settings-lab__field">
                                                    <label class="settings-lab__label">Phone <span class="text-red-400">*</span></label>
                                                    <input v-model="form.phone" type="text" required class="settings-lab__input" />
                                                </div>
                                                <div class="settings-lab__field">
                                                    <label class="settings-lab__label">Phone 2</label>
                                                    <input v-model="form.phone2" type="text" class="settings-lab__input" placeholder="Alternate number" />
                                                </div>
                                            </div>
                                            <div class="settings-lab__field">
                                                <label class="settings-lab__label">Email</label>
                                                <input v-model="form.email" type="email" class="settings-lab__input" placeholder="contact@sstventures.in" />
                                            </div>
                                        </div>
                                        <aside class="settings-lab__preview settings-lab__preview--paper" aria-label="Invoice header preview">
                                            <div class="settings-lab__preview-tag">Live preview</div>
                                            <div class="settings-lab__preview-inner">
                                                <div class="flex flex-col gap-2 border-b-2 border-[var(--accent)] pb-3 sm:flex-row sm:items-start sm:justify-between">
                                                    <div>
                                                        <div class="text-base font-extrabold tracking-tight text-[var(--text)]">
                                                            {{ form.company_name || '—' }}
                                                        </div>
                                                        <div class="mt-0.5 text-[10px] font-bold uppercase tracking-[0.2em] text-[var(--accent)]">
                                                            {{ form.company_tagline || '—' }}
                                                        </div>
                                                        <div class="mt-1.5 text-[11px] leading-relaxed text-[var(--muted)]">
                                                            {{ form.address || '—' }}<br />
                                                            {{ form.phone || '—' }}
                                                        </div>
                                                    </div>
                                                    <div class="text-right text-[11px] text-[var(--muted)] sm:pt-0">
                                                        <div class="font-mono text-[10px] uppercase tracking-wider opacity-80">Invoice</div>
                                                        <div class="text-lg font-black tracking-tight text-[var(--text)]">
                                                            {{ (p.settings?.invoice_prefix || 'SST') + '-GC-INV-001' }}
                                                        </div>
                                                        <div class="mt-1 font-mono text-[10px]">{{ todayLabel }}</div>
                                                    </div>
                                                </div>
                                                <p class="settings-lab__hint mt-4 max-w-none">
                                                    Invoice prefix is edited under
                                                    <Link :href="p.taxSettingsUrl" class="font-semibold text-[var(--accent)] underline-offset-2 hover:underline">
                                                        GST &amp; invoicing
                                                    </Link>
                                                    .
                                                </p>
                                            </div>
                                        </aside>
                                    </div>
                                </div>

                                <!-- Tax -->
                                <div v-else-if="p.section === 'tax'" class="settings-lab__panel">
                                    <div class="grid gap-10 xl:grid-cols-[1fr_minmax(280px,340px)] xl:items-start xl:gap-12">
                                        <div class="settings-lab__fields flex flex-col gap-6">
                                            <div class="grid gap-5 lg:grid-cols-2">
                                                <div class="settings-lab__field">
                                                    <label class="settings-lab__label">GSTIN <span class="text-red-400">*</span></label>
                                                    <input
                                                        v-model="form.gstin"
                                                        type="text"
                                                        maxlength="15"
                                                        class="settings-lab__input settings-lab__input--mono"
                                                        placeholder="33XXXXX1234X1ZX"
                                                        @input="form.gstin = String($event.target.value).toUpperCase()"
                                                    />
                                                    <div class="settings-lab__gst-chip">{{ form.gstin || '—' }}</div>
                                                </div>
                                                <div class="space-y-4">
                                                    <div class="settings-lab__field">
                                                        <label class="settings-lab__label">State</label>
                                                        <input v-model="form.state" type="text" class="settings-lab__input" placeholder="Tamil Nadu" />
                                                    </div>
                                                    <div class="settings-lab__field">
                                                        <label class="settings-lab__label">State code</label>
                                                        <input
                                                            v-model="form.state_code"
                                                            type="text"
                                                            maxlength="2"
                                                            class="settings-lab__input settings-lab__input--mono max-w-[120px]"
                                                            placeholder="33"
                                                        />
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
                                                <div class="settings-lab__field">
                                                    <label class="settings-lab__label">GST rate %</label>
                                                    <select v-model="form.gst_rate" class="settings-lab__input settings-lab__select">
                                                        <option value="0">0% (exempt)</option>
                                                        <option value="5">5%</option>
                                                        <option value="12">12%</option>
                                                        <option value="18">18% (standard)</option>
                                                        <option value="28">28%</option>
                                                    </select>
                                                </div>
                                                <div class="settings-lab__field">
                                                    <label class="settings-lab__label">Currency</label>
                                                    <select v-model="form.currency" class="settings-lab__input settings-lab__select">
                                                        <option value="INR">₹ INR</option>
                                                        <option value="USD">$ USD</option>
                                                    </select>
                                                </div>
                                                <div class="settings-lab__field sm:col-span-2 lg:col-span-1">
                                                    <label class="settings-lab__label">Invoice prefix</label>
                                                    <input v-model="form.invoice_prefix" type="text" maxlength="10" class="settings-lab__input settings-lab__input--mono" placeholder="SST" />
                                                    <p class="settings-lab__hint">e.g. SST → SST-GC-INV-001</p>
                                                </div>
                                                <div class="settings-lab__field sm:col-span-2 lg:col-span-1">
                                                    <label class="settings-lab__label">Quick bill approval threshold (₹)</label>
                                                    <input
                                                        v-model="form.invoice_approval_threshold"
                                                        type="number"
                                                        min="0"
                                                        step="1"
                                                        class="settings-lab__input settings-lab__input--mono"
                                                        placeholder="10000"
                                                    />
                                                </div>
                                            </div>
                                        </div>
                                        <aside class="settings-lab__stamp" aria-hidden="true">
                                            <div class="settings-lab__stamp-ring" />
                                            <div class="settings-lab__stamp-inner">
                                                <span class="settings-lab__stamp-kicker">Registered</span>
                                                <span class="settings-lab__stamp-gst">{{ form.gstin || 'GSTIN' }}</span>
                                                <span class="settings-lab__stamp-sub">Appears on tax invoices</span>
                                            </div>
                                        </aside>
                                    </div>
                                </div>

                                <!-- Banking -->
                                <div v-else-if="p.section === 'banking'" class="settings-lab__panel settings-lab__panel--cheque">
                                    <div class="grid gap-10 lg:grid-cols-[1fr_minmax(300px,380px)] lg:items-start lg:gap-12">
                                        <div class="settings-lab__fields flex flex-col gap-6">
                                            <div class="grid gap-5 sm:grid-cols-2">
                                                <div class="settings-lab__field">
                                                    <label class="settings-lab__label">Bank name</label>
                                                    <input v-model="form.bank_name" type="text" class="settings-lab__input" placeholder="e.g. HDFC Bank" />
                                                </div>
                                                <div class="settings-lab__field">
                                                    <label class="settings-lab__label">Account number</label>
                                                    <input v-model="form.bank_account" type="text" class="settings-lab__input settings-lab__input--mono" autocomplete="off" />
                                                </div>
                                            </div>
                                            <div class="grid gap-5 sm:grid-cols-2">
                                                <div class="settings-lab__field">
                                                    <label class="settings-lab__label">IFSC</label>
                                                    <input
                                                        v-model="form.bank_ifsc"
                                                        type="text"
                                                        class="settings-lab__input settings-lab__input--mono"
                                                        placeholder="HDFC0001234"
                                                        @input="form.bank_ifsc = String($event.target.value).toUpperCase()"
                                                    />
                                                </div>
                                                <div class="settings-lab__field">
                                                    <label class="settings-lab__label">Branch</label>
                                                    <input v-model="form.bank_branch" type="text" class="settings-lab__input" placeholder="e.g. Sholinganallur" />
                                                </div>
                                            </div>
                                            <div class="settings-lab__field settings-lab__field--upi">
                                                <label class="settings-lab__label">UPI ID</label>
                                                <input v-model="form.upi_id" type="text" class="settings-lab__input" placeholder="yourname@upi" />
                                            </div>
                                        </div>
                                        <aside class="settings-lab__cheque" aria-label="Payment block preview">
                                            <div class="settings-lab__cheque-holo" />
                                            <div class="settings-lab__cheque-head">Payment instructions</div>
                                            <dl class="settings-lab__cheque-dl">
                                                <div>
                                                    <dt>Bank</dt>
                                                    <dd>{{ form.bank_name || '—' }}</dd>
                                                </div>
                                                <div>
                                                    <dt>A/C</dt>
                                                    <dd class="font-mono tracking-tight">{{ form.bank_account || '—' }}</dd>
                                                </div>
                                                <div>
                                                    <dt>IFSC</dt>
                                                    <dd class="font-mono">{{ form.bank_ifsc || '—' }}</dd>
                                                </div>
                                                <div>
                                                    <dt>Branch</dt>
                                                    <dd>{{ form.bank_branch || '—' }}</dd>
                                                </div>
                                                <div class="sm:col-span-2">
                                                    <dt>UPI</dt>
                                                    <dd class="text-[var(--accent)]">{{ form.upi_id || '—' }}</dd>
                                                </div>
                                            </dl>
                                        </aside>
                                    </div>
                                </div>

                                <!-- Appearance -->
                                <div v-else-if="p.section === 'appearance'" class="settings-lab__panel settings-lab__panel--footerwave">
                                    <div class="grid gap-10 lg:grid-cols-[1fr_minmax(320px,440px)] lg:items-end lg:gap-12">
                                        <div class="settings-lab__field max-w-2xl">
                                            <label class="settings-lab__label">Footer text</label>
                                            <input v-model="form.invoice_footer" type="text" class="settings-lab__input" placeholder="Thank you for your business!" />
                                            <p class="settings-lab__hint">One line at the bottom of every invoice PDF.</p>
                                        </div>
                                        <aside class="settings-lab__footer-preview" aria-label="Footer preview">
                                            <div class="settings-lab__footer-wave" aria-hidden="true" />
                                            <div class="settings-lab__footer-paper">
                                                <div class="h-16 opacity-30" />
                                                <p class="settings-lab__footer-quote">{{ form.invoice_footer || '—' }}</p>
                                                <div class="mt-4 flex justify-center gap-1 opacity-40" aria-hidden="true">
                                                    <span v-for="i in 24" :key="i" class="h-1 w-1 rounded-full bg-[var(--muted)]" />
                                                </div>
                                            </div>
                                        </aside>
                                    </div>
                                </div>
                            </div>

                            <div class="settings-lab__savebar" :class="{ 'settings-lab__savebar--hot': dirty }">
                                <div class="settings-lab__savebar-inner">
                                    <p v-show="dirty" class="settings-lab__savebar-hint">Unsaved edits — save to apply to new invoices.</p>
                                    <p v-show="!dirty" class="settings-lab__savebar-hint settings-lab__savebar-hint--idle">No pending changes in this section.</p>
                                    <button type="submit" class="settings-lab__savebtn" :class="{ 'settings-lab__savebtn--disabled': !dirty }" :disabled="!dirty || form.processing">
                                        <span class="settings-lab__savebtn-glow" aria-hidden="true" />
                                        <span class="settings-lab__savebtn-label">Save this section</span>
                                    </button>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </AppShell>
</template>
