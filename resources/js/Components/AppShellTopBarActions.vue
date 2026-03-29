<script setup>
import { onMounted, onUnmounted, ref } from 'vue';
import { persistShellContentTexture, SHELL_CONTENT_TEXTURE_OPTIONS } from '../lib/shellContentTextures';

const props = defineProps({
    reduceChrome: { type: Boolean, default: false },
    toggleDensity: { type: Function, required: true },
    toggleTheme: { type: Function, required: true },
    setAccentHue: { type: Function, required: true },
    toggleReduceChrome: { type: Function, required: true },
});

const shellTexture = defineModel('shellTexture', { type: String, required: true });

const appearanceRef = ref(null);
const accentHue = ref(210);
const reducedMotionOn = ref(false);
const uiScale = ref('md');

function onShellTextureChange() {
    persistShellContentTexture(shellTexture.value);
}

function closeAppearanceDetails() {
    const det = appearanceRef.value?.querySelector('details.admin-topbar-appearance');
    if (det) {
        det.open = false;
    }
}

function onDocClick(e) {
    const t = e.target;
    if (appearanceRef.value && !appearanceRef.value.contains(t)) {
        closeAppearanceDetails();
    }
}

function onGlobalKeydown(e) {
    if (e.key === 'Escape') {
        closeAppearanceDetails();
    }
}

function toggleReducedMotionPref() {
    reducedMotionOn.value = !reducedMotionOn.value;
    if (reducedMotionOn.value) {
        document.documentElement.setAttribute('data-flowos-reduced-motion', 'on');
    } else {
        document.documentElement.removeAttribute('data-flowos-reduced-motion');
    }
    try {
        localStorage.setItem('ui.forceReducedMotion', reducedMotionOn.value ? '1' : '0');
    } catch {
        //
    }
}

function setUiScale(next) {
    uiScale.value = next;
    document.documentElement.setAttribute('data-ui-scale', next);
    try {
        localStorage.setItem('ui.scale', next);
    } catch {
        //
    }
}

function syncAccentFromDom() {
    const h = document.documentElement.getAttribute('data-user-accent-h');
    if (h !== null && h !== '') {
        const n = Number(h);
        if (!Number.isNaN(n)) {
            accentHue.value = n;
        }
    }
}

function onAccentInput(e) {
    const v = e.target.valueAsNumber;
    accentHue.value = v;
    props.setAccentHue(v);
}

onMounted(() => {
    syncAccentFromDom();
    reducedMotionOn.value = document.documentElement.getAttribute('data-flowos-reduced-motion') === 'on';
    const sc = document.documentElement.getAttribute('data-ui-scale');
    if (sc === 'sm' || sc === 'md' || sc === 'lg') {
        uiScale.value = sc;
    }

    document.addEventListener('click', onDocClick, true);
    document.addEventListener('keydown', onGlobalKeydown, true);
});

onUnmounted(() => {
    document.removeEventListener('click', onDocClick, true);
    document.removeEventListener('keydown', onGlobalKeydown, true);
});
</script>

<template>
    <div
        class="admin-topbar__actions-row flex min-w-0 shrink-0 flex-nowrap items-center justify-end gap-2 sm:gap-2.5"
    >
        <div
            class="admin-topbar__actions admin-topbar__actions--primary flex min-w-0 shrink-0 flex-nowrap items-center justify-end gap-2 sm:gap-2.5"
            role="toolbar"
            aria-label="Appearance"
        >
            <div ref="appearanceRef" class="admin-topbar-popover-wrap relative">
                <details class="admin-topbar-appearance">
                    <summary
                        class="admin-topbar-btn admin-topbar-btn--icon list-none [&::-webkit-details-marker]:hidden"
                        title="Appearance and accessibility"
                        aria-label="Appearance and accessibility"
                    >
                        <i class="pi pi-sliders-h" aria-hidden="true" />
                    </summary>
                    <div class="admin-topbar-popover admin-topbar-popover--wide" @click.stop>
                        <p class="mb-3 text-[10px] font-bold uppercase tracking-wider text-[var(--muted)]">Appearance</p>
                        <div class="flex flex-wrap items-center gap-2">
                            <button
                                type="button"
                                class="admin-topbar-btn admin-topbar-btn--ghost min-h-[32px] px-2 text-[10px]"
                                @click="toggleDensity"
                            >
                                <i class="pi pi-arrows-v mr-1" aria-hidden="true" />
                                Density
                            </button>
                            <button
                                type="button"
                                class="admin-topbar-btn admin-topbar-btn--ghost min-h-[32px] px-2 text-[10px]"
                                @click="toggleTheme"
                            >
                                <i class="pi pi-palette mr-1" aria-hidden="true" />
                                Theme
                            </button>
                            <button
                                type="button"
                                class="admin-topbar-btn admin-topbar-btn--ghost min-h-[32px] px-2 text-[10px]"
                                :class="{ 'ring-1 ring-[var(--accent)]': reduceChrome }"
                                title="Solid chrome (less blur)"
                                @click="toggleReduceChrome"
                            >
                                <i class="pi pi-window-maximize mr-1" aria-hidden="true" />
                                Solid UI
                            </button>
                        </div>
                        <label class="mt-3 block text-[10px] font-bold uppercase tracking-wider text-[var(--muted)]">
                            Main backdrop
                        </label>
                        <select
                            v-model="shellTexture"
                            class="mt-1.5 w-full rounded-lg border border-[var(--border)] bg-[var(--surface)] px-2 py-2 text-[11px] text-[var(--text)]"
                            aria-label="Main content backdrop texture"
                            @change="onShellTextureChange"
                        >
                            <option v-for="opt in SHELL_CONTENT_TEXTURE_OPTIONS" :key="opt.id" :value="opt.id">
                                {{ opt.label }}
                            </option>
                        </select>
                        <p class="mt-1 text-[9px] leading-snug text-[var(--muted)]">
                            Subtle texture behind the scrollable page. Glass uses blur; others are CSS-only.
                        </p>
                        <p class="mt-3 text-[10px] font-bold uppercase tracking-wider text-[var(--muted)]">Text size</p>
                        <div class="mt-1.5 flex flex-wrap gap-1.5">
                            <button
                                type="button"
                                class="admin-topbar-btn admin-topbar-btn--ghost min-h-[28px] px-2 text-[10px]"
                                :class="{ 'ring-1 ring-[var(--accent)]': uiScale === 'sm' }"
                                @click="setUiScale('sm')"
                            >
                                Small
                            </button>
                            <button
                                type="button"
                                class="admin-topbar-btn admin-topbar-btn--ghost min-h-[28px] px-2 text-[10px]"
                                :class="{ 'ring-1 ring-[var(--accent)]': uiScale === 'md' }"
                                @click="setUiScale('md')"
                            >
                                Base
                            </button>
                            <button
                                type="button"
                                class="admin-topbar-btn admin-topbar-btn--ghost min-h-[28px] px-2 text-[10px]"
                                :class="{ 'ring-1 ring-[var(--accent)]': uiScale === 'lg' }"
                                @click="setUiScale('lg')"
                            >
                                Large
                            </button>
                        </div>
                        <button
                            type="button"
                            class="admin-topbar-btn admin-topbar-btn--ghost mt-3 min-h-[32px] w-full justify-center px-2 text-[10px]"
                            :class="{ 'ring-1 ring-[var(--accent)]': reducedMotionOn }"
                            @click="toggleReducedMotionPref"
                        >
                            <i class="pi pi-ban mr-1" aria-hidden="true" />
                            Reduce motion
                        </button>
                        <label class="mt-3 flex items-center gap-2 text-[10px] text-[var(--muted)]">
                            <span class="sr-only">Accent hue</span>
                            <span class="shrink-0">Hue</span>
                            <input
                                type="range"
                                min="0"
                                max="360"
                                :value="accentHue"
                                class="h-1.5 min-w-0 flex-1 accent-[var(--accent)]"
                                @input="onAccentInput"
                            />
                        </label>
                    </div>
                </details>
            </div>
        </div>
    </div>
</template>
