<script setup>
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';
import Sortable from 'sortablejs';
import { adminWidgetTitles, employeeWidgetTitles } from '../lib/adminDashboardCopy';

const props = defineProps({
    role: { type: String, default: 'employee' },
    /** @type {{ id: string, type: string, w: number, h: number, visible: boolean }[]} */
    initialLayout: { type: Array, default: () => [] },
    prefsUrl: { type: String, default: '' },
});

const widgets = ref([]);
let sortable = null;
const gridEl = ref(null);
const libraryOpen = ref(false);

const catalogAdmin = [
    { type: 'next-steps', label: 'Next steps' },
    { type: 'divisions-spark', label: 'Divisions trend' },
    { type: 'followups', label: 'Follow-ups (7 days)' },
    { type: 'briefing', label: 'Briefing KPIs' },
    { type: 'attention', label: 'Attention summary' },
];

const catalogEmployee = [
    { type: 'next-steps', label: 'Next steps' },
    { type: 'attention', label: 'Workload & flags' },
];

const widgetCatalog = computed(() => (props.role === 'admin' ? catalogAdmin : catalogEmployee));

const addableCatalog = computed(() => {
    const have = new Set(widgets.value.map((w) => w.type));

    return widgetCatalog.value.filter((c) => !have.has(c.type));
});

const defaultWidgets = () =>
    props.role === 'admin'
        ? [
              { id: 'w1', type: 'revenue', w: 2, h: 1, visible: true },
              { id: 'w2', type: 'pending', w: 1, h: 1, visible: true },
              { id: 'w3', type: 'orders', w: 1, h: 1, visible: true },
              { id: 'w4', type: 'invoices', w: 2, h: 1, visible: true },
              { id: 'w5', type: 'next-steps', w: 2, h: 1, visible: true },
              { id: 'w6', type: 'divisions-spark', w: 3, h: 1, visible: true },
          ]
        : [
              { id: 'w1', type: 'revenue', w: 2, h: 1, visible: true },
              { id: 'w2', type: 'pending', w: 1, h: 1, visible: true },
              { id: 'w3', type: 'orders', w: 1, h: 1, visible: true },
              { id: 'w4', type: 'invoices', w: 2, h: 1, visible: true },
              { id: 'w5', type: 'next-steps', w: 2, h: 1, visible: true },
          ];

function mergeLayout() {
    if (props.initialLayout?.length) {
        widgets.value = JSON.parse(JSON.stringify(props.initialLayout));

        return;
    }
    widgets.value = defaultWidgets();
}

watch(
    () => props.initialLayout,
    () => mergeLayout(),
    { deep: true },
);

const visibleWidgets = computed(() => widgets.value.filter((w) => w.visible));

function colSpan(w) {
    if (w >= 3) {
        return 'md:col-span-3';
    }
    if (w === 2) {
        return 'md:col-span-2';
    }

    return 'md:col-span-1';
}

function cycleSize(w) {
    const next = w.w >= 3 ? 1 : w.w + 1;
    w.w = next;
    persist();
}

function toggleVis(w) {
    w.visible = !w.visible;
    persist();
}

function persist() {
    if (!props.prefsUrl) {
        try {
            localStorage.setItem(`flowos.dashboard.${props.role}`, JSON.stringify(widgets.value));
        } catch {
            //
        }

        return;
    }
    const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    fetch(props.prefsUrl, {
        method: 'PUT',
        credentials: 'same-origin',
        headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'X-CSRF-TOKEN': token,
            'X-Requested-With': 'XMLHttpRequest',
        },
        body: JSON.stringify({
            dashboard_layouts: {
                [props.role]: { widgets: widgets.value },
            },
        }),
    }).catch(() => {});
}

async function loadLocal() {
    try {
        const raw = localStorage.getItem(`flowos.dashboard.${props.role}`);
        if (raw) {
            const parsed = JSON.parse(raw);
            if (Array.isArray(parsed) && parsed.length) {
                widgets.value = parsed;
            }
        }
    } catch {
        //
    }
}

function setupSortable() {
    sortable?.destroy();
    sortable = null;
    if (!gridEl.value) {
        return;
    }
    sortable = Sortable.create(gridEl.value, {
        animation: 220,
        easing: 'cubic-bezier(0.34, 1.2, 0.64, 1)',
        handle: '[data-drag-handle]',
        dataIdAttr: 'data-id',
        onEnd() {
            const order = sortable.toArray();
            const map = new Map(widgets.value.map((w) => [w.id, w]));
            const next = [];
            order.forEach((id) => {
                const x = map.get(id);
                if (x) {
                    next.push(x);
                }
            });
            widgets.value.forEach((w) => {
                if (!next.includes(w)) {
                    next.push(w);
                }
            });
            widgets.value = next;
            persist();
        },
    });
}

onMounted(async () => {
    mergeLayout();
    await loadLocal();
    await nextTick();
    setupSortable();
});

watch(
    () => widgets.value.map((w, i) => `${w.id}:${w.visible ? 1 : 0}:${i}`).join('|'),
    async () => {
        await nextTick();
        setupSortable();
    },
);

onUnmounted(() => {
    sortable?.destroy();
});

const presets = [
    { id: 'default', label: 'Default' },
    { id: 'focus', label: 'Focus (large revenue)' },
];

function addFromCatalog(type) {
    const id = `w-${Date.now().toString(36)}-${Math.random().toString(36).slice(2, 7)}`;
    widgets.value.push({ id, type, w: 2, h: 1, visible: true });
    persist();
    libraryOpen.value = false;
}

function applyPreset(id) {
    if (id === 'focus') {
        widgets.value = [
            { id: 'w1', type: 'revenue', w: 3, h: 1, visible: true },
            { id: 'w2', type: 'pending', w: 1, h: 1, visible: true },
        ];
    } else {
        widgets.value = defaultWidgets();
    }
    persist();
}

function titleFor(type) {
    if (props.role === 'admin') {
        return adminWidgetTitles[type] || type;
    }

    return employeeWidgetTitles[type] || type;
}
</script>

<template>
    <div class="mb-4 flex flex-wrap items-center gap-3">
        <button
            type="button"
            class="rounded-lg border border-[var(--border)] bg-white/[0.04] px-3 py-1.5 text-[10px] font-semibold uppercase tracking-wide text-[var(--text)] flowos-lift"
            @click="libraryOpen = true"
        >
            Widget library
        </button>
        <select
            class="rounded-lg border border-[var(--border)] bg-black/20 px-2 py-1.5 text-[10px] text-[var(--text)]"
            @change="applyPreset($event.target.value)"
        >
            <option v-for="p in presets" :key="p.id" :value="p.id">{{ p.label }}</option>
        </select>
        <p class="text-[10px] leading-snug text-[var(--muted)]">Drag the handle on each tile to reorder.</p>
    </div>

    <div
        ref="gridEl"
        class="flowos-dash-widget-grid grid grid-cols-1 gap-3 md:auto-rows-fr md:grid-cols-3"
        data-density-aware
    >
        <div
            v-for="(w, i) in visibleWidgets"
            :key="w.id"
            :data-id="w.id"
            class="data-surface flowos-lift flowos-widget-gravity rounded-[var(--radius-lg)] p-3 transition-opacity duration-200"
            :class="[colSpan(w.w), { 'nav-glow-active': false }]"
            :style="{ animationDelay: `${(i % 14) * 0.42}s` }"
        >
            <div class="mb-2 flex min-h-[1.75rem] items-center gap-1.5 border-b border-[var(--border)]/60 pb-1.5">
                <button
                    type="button"
                    data-drag-handle
                    class="-ml-0.5 shrink-0 cursor-grab rounded p-1 text-[var(--muted)] hover:bg-white/[0.06] hover:text-[var(--text)] active:cursor-grabbing"
                    title="Drag to reorder"
                >
                    ⠿
                </button>
                <h3 class="min-w-0 flex-1 text-left text-[10px] font-semibold uppercase tracking-[0.08em] text-[var(--muted)]">
                    {{ titleFor(w.type) }}
                </h3>
                <div class="flex shrink-0 gap-0.5">
                    <button
                        type="button"
                        class="rounded border border-[var(--border)] px-1.5 py-0.5 text-[9px] text-[var(--muted)] hover:border-[var(--accent-border)] hover:text-[var(--text)]"
                        @click="cycleSize(w)"
                    >
                        S/M/L
                    </button>
                    <button
                        type="button"
                        class="rounded border border-[var(--border)] px-1.5 py-0.5 text-[9px] text-[var(--muted)] hover:border-[var(--accent-border)] hover:text-[var(--text)]"
                        @click="toggleVis(w)"
                    >
                        Hide
                    </button>
                </div>
            </div>
            <slot :name="'widget-' + w.type" :widget="w">
                <p class="text-[11px] text-[var(--muted)]">Widget content</p>
            </slot>
        </div>
    </div>

    <div
        v-show="libraryOpen"
        class="fixed inset-0 z-[120] flex items-center justify-center bg-black/50 p-4 modal-spotlight-bg"
        @click.self="libraryOpen = false"
    >
        <div class="glass-panel glass-panel--modal max-h-[80vh] w-full max-w-md overflow-auto rounded-2xl p-5">
            <h3 class="mb-1 text-sm font-bold text-[var(--text)]">Widget library</h3>
            <p class="mb-4 text-[11px] leading-relaxed text-[var(--muted)]">
                Same tiles as on the board — Next steps, Pending work, Recent invoices, and optional blocks. Restore hidden ones or add types you removed.
            </p>

            <p v-if="addableCatalog.length" class="mb-2 text-[9px] font-bold uppercase tracking-[0.1em] text-[var(--muted)]">Add to board</p>
            <div v-if="addableCatalog.length" class="mb-5 flex flex-col gap-2">
                <button
                    v-for="c in addableCatalog"
                    :key="'add-' + c.type"
                    type="button"
                    class="rounded-lg border border-[var(--border)] px-3 py-2 text-left text-[12px] font-semibold text-[var(--text)] hover:bg-white/[0.06]"
                    @click="addFromCatalog(c.type)"
                >
                    {{ c.label }}
                </button>
            </div>

            <p class="mb-2 text-[9px] font-bold uppercase tracking-[0.1em] text-[var(--muted)]">On your board</p>
            <div class="flex flex-col gap-2">
                <button
                    v-for="w in widgets"
                    :key="'lib-' + w.id"
                    type="button"
                    class="flex justify-between gap-3 rounded-lg border border-[var(--border)] px-3 py-2 text-left text-[12px] text-[var(--text)] hover:bg-white/[0.06]"
                    @click="
                        w.visible = true;
                        libraryOpen = false;
                        persist();
                    "
                >
                    <span class="min-w-0 truncate">{{ titleFor(w.type) }}</span>
                    <span class="shrink-0 text-[10px] text-[var(--muted)]">{{ w.visible ? 'Visible' : 'Hidden' }}</span>
                </button>
            </div>
            <button
                type="button"
                class="mt-4 w-full rounded-xl border border-[var(--border)] py-2 text-sm"
                @click="libraryOpen = false"
            >
                Close
            </button>
        </div>
    </div>
</template>
