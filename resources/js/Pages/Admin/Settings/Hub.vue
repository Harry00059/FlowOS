<script setup>
import { Link, usePage } from '@inertiajs/vue3';
import { computed, onMounted, onUnmounted } from 'vue';
import AppShell from '../../../Layouts/AppShell.vue';

const page = usePage();
const p = computed(() => page.props);

const breadcrumbs = computed(() => [{ label: 'Settings' }]);

onMounted(() => {
    document.body.classList.add('settings-lab-body');
});
onUnmounted(() => {
    document.body.classList.remove('settings-lab-body');
});
</script>

<template>
    <AppShell title="Settings" :breadcrumbs="breadcrumbs">
        <div class="settings-lab settings-lab--hub [&_input]:font-[inherit] [&_select]:font-[inherit]">
            <div class="settings-lab__bg settings-lab__bg--hub" aria-hidden="true" />

            <div class="admin-page-standard admin-page-stack settings-lab__shell">
                <header class="settings-lab__hubhead">
                    <p class="settings-lab__eyebrow">Admin · Settings</p>
                    <h1 class="settings-lab__hubtitle">Company settings</h1>
                    <p class="settings-lab__hublede">
                        Configure invoices, tax, and payment details. Each area saves separately so you always know what changed.
                    </p>
                </header>

                <div
                    v-if="!p.hasSettingsTable"
                    class="rounded-2xl border border-amber-500/40 bg-amber-500/10 px-4 py-3.5 text-[0.9375rem] leading-relaxed text-amber-100"
                >
                    <strong class="font-semibold">Database:</strong>
                    <code class="rounded bg-black/20 px-1">company_settings</code> is missing. Run migrations before editing.
                </div>

                <div class="settings-lab__split settings-lab__split--hub">
                    <nav class="settings-lab__nav" aria-label="Settings sections">
                        <p class="settings-lab__nav-label">Workspace</p>
                        <ul class="settings-lab__nav-list">
                            <li v-for="item in p.navSections || []" :key="item.key">
                                <Link :href="item.href" class="settings-lab__nav-link">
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
                        <span class="settings-lab__nav-back settings-lab__nav-back--here">Overview · you are here</span>
                    </nav>

                    <div class="settings-lab__main settings-lab__main--hub">
                        <div class="settings-lab__main-frame">
                            <div class="settings-lab__bento">
                                <Link
                                    v-for="(tile, ti) in p.tiles || []"
                                    :key="ti"
                                    :href="tile.href"
                                    class="settings-lab__tile"
                                    :class="[`settings-lab__tile--${tile.mod}`, tile.span === 2 ? 'settings-lab__tile--span2' : '']"
                                >
                                    <span class="settings-lab__tile-kicker">{{ tile.kicker }}</span>
                                    <span class="settings-lab__tile-title">{{ tile.title }}</span>
                                    <span class="settings-lab__tile-desc">{{ tile.description }}</span>
                                    <span class="settings-lab__tile-go">Open →</span>
                                </Link>
                            </div>

                            <div class="settings-lab__snapshot">
                                <h2 class="settings-lab__snapshot-title">At a glance</h2>
                                <dl class="settings-lab__snapshot-dl">
                                    <div>
                                        <dt>Company</dt>
                                        <dd>{{ (p.settings?.company_name || '').slice(0, 42) }}{{ (p.settings?.company_name || '').length > 42 ? '…' : '' }}</dd>
                                    </div>
                                    <div>
                                        <dt>GSTIN</dt>
                                        <dd class="font-mono text-[12px]">{{ p.settings?.gstin }}</dd>
                                    </div>
                                    <div>
                                        <dt>Prefix</dt>
                                        <dd class="font-mono">{{ p.settings?.invoice_prefix || '—' }}</dd>
                                    </div>
                                    <div>
                                        <dt>Currency</dt>
                                        <dd>{{ p.settings?.currency }}</dd>
                                    </div>
                                </dl>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </AppShell>
</template>
