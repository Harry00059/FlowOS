<script setup>
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import Sortable from 'sortablejs';
import { adminWidgetTitles } from '../lib/adminDashboardCopy';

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

const defaultWidgets = () => [
    { id: 'w1', type: 'revenue', w: 2, h: 1, visible: true },
    { id: 'w2', type: 'pending', w: 1, h: 1, visible: true },
    { id: 'w3', type: 'orders', w: 1, h: 1, visible: true },
    { id: 'w4', type: 'invoices', w: 2, h: 1, visible: true },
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

onMounted(async () => {
    mergeLayout();
    await loadLocal();
    if (gridEl.value) {
        sortable = Sortable.create(gridEl.value, {
            animation: 200,
            easing: 'cubic-bezier(0.4, 0, 0.2, 1)',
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
});

onUnmounted(() => {
    sortable?.destroy();
});

const presets = [
    { id: 'default', label: 'Default' },
    { id: 'focus', label: 'Focus (large revenue)' },
];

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

    return (
        {
            revenue: 'Revenue pulse',
            pending: 'Pending work',
            orders: 'Throughput',
            invoices: 'Recent invoices',
        }[type] || type
    );
}
</script>

<template>
    <div class="mb-4 flex flex-wrap items-center gap-2">
        <button
            type="button"
            class="rounded-lg border border-[var(--border)] bg-white/[0.04] px-3 py-1.5 text-[11px] font-semibold text-[var(--text)] flowos-lift"
            @click="libraryOpen = true"
        >
            Widget library
        </button>
        <select
            class="rounded-lg border border-[var(--border)] bg-black/20 px-2 py-1.5 text-[11px] text-[var(--text)]"
            @change="applyPreset($event.target.value)"
        >
            <option v-for="p in presets" :key="p.id" :value="p.id">{{ p.label }}</option>
        </select>
    </div>

    <div
        ref="gridEl"
        class="grid grid-cols-1 gap-4 md:auto-rows-fr md:grid-cols-3"
        data-density-aware
    >
        <div
            v-for="(w, i) in visibleWidgets"
            :key="w.id"
            :data-id="w.id"
            class="data-surface flowos-lift rounded-[var(--radius-lg)] p-4 transition-opacity duration-200"
            :class="[colSpan(w.w), { 'nav-glow-active': false }]"
            :style="{ animationDelay: `${Math.min(i, 8) * 40}ms` }"
        >
            <div class="mb-3 flex min-h-[2rem] items-center gap-2 border-b border-[var(--border)]/60 pb-2">
                <button
                    type="button"
                    data-drag-handle
                    class="-ml-0.5 shrink-0 cursor-grab rounded p-1 text-[var(--muted)] hover:bg-white/[0.06] hover:text-[var(--text)] active:cursor-grabbing"
                    title="Drag to reorder"
                >
                    ⠿
                </button>
                <h3 class="min-w-0 flex-1 text-left text-[11px] font-semibold uppercase tracking-wide text-[var(--muted)]">
                    {{ titleFor(w.type) }}
                </h3>
                <div class="flex shrink-0 gap-1">
                    <button
                        type="button"
                        class="rounded border border-[var(--border)] px-2 py-0.5 text-[10px] text-[var(--muted)] hover:border-[var(--accent-border)] hover:text-[var(--text)]"
                        @click="cycleSize(w)"
                    >
                        S/M/L
                    </button>
                    <button
                        type="button"
                        class="rounded border border-[var(--border)] px-2 py-0.5 text-[10px] text-[var(--muted)] hover:border-[var(--accent-border)] hover:text-[var(--text)]"
                        @click="toggleVis(w)"
                    >
                        Hide
                    </button>
                </div>
            </div>
            <slot :name="'widget-' + w.type" :widget="w">
                <p class="text-sm text-[var(--muted)]">Widget content</p>
            </slot>
        </div>
    </div>

    <div
        v-show="libraryOpen"
        class="fixed inset-0 z-[120] flex items-center justify-center bg-black/50 p-4 modal-spotlight-bg"
        @click.self="libraryOpen = false"
    >
        <div class="glass-panel glass-panel--modal max-h-[80vh] w-full max-w-md overflow-auto rounded-2xl p-4">
            <h3 class="mb-3 text-sm font-bold text-[var(--text)]">Add or restore widgets</h3>
            <div class="flex flex-col gap-2">
                <button
                    v-for="w in widgets"
                    :key="'lib-' + w.id"
                    type="button"
                    class="flex justify-between rounded-lg border border-[var(--border)] px-3 py-2 text-left text-sm text-[var(--text)] hover:bg-white/[0.06]"
                    @click="
                        w.visible = true;
                        libraryOpen = false;
                        persist();
                    "
                >
                    {{ titleFor(w.type) }}
                    <span class="text-[var(--muted)]">{{ w.visible ? 'Visible' : 'Hidden' }}</span>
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
