<script setup>
defineProps({
    columns: { type: Array, required: true },
    rows: { type: Array, default: () => [] },
    rowKey: { type: String, default: 'id' },
    stickyHeader: { type: Boolean, default: true },
    numericAlign: { type: Boolean, default: true },
    expandable: { type: Boolean, default: false },
    expandedKeys: { type: Object, default: () => ({}) },
    caption: { type: String, default: '' },
    rowClassFn: { type: Function, default: null },
});

const emit = defineEmits(['toggle-row']);

function cellAlign(col, numericAlign) {
    if (col.align === 'right' || (numericAlign && col.numeric)) {
        return 'text-right tabular-nums';
    }
    return 'text-left';
}

function toggleExpand(row, rowKey, expandable) {
    if (!expandable) {
        return;
    }
    emit('toggle-row', row[rowKey]);
}
</script>

<template>
    <div class="data-surface overflow-hidden rounded-[var(--radius-lg)]">
        <div class="max-h-[min(70vh,720px)] overflow-auto table-fade-bottom">
            <table class="w-full border-collapse text-[12px]">
                <caption v-if="caption" class="sr-only">
                    {{ caption }}
                </caption>
                <thead :class="stickyHeader ? 'sticky top-0 z-10 bg-[var(--surface2)] shadow-sm' : ''">
                    <tr class="border-b border-[var(--border)] text-[var(--muted)]">
                        <th
                            v-for="col in columns"
                            :key="'h-' + col.key"
                            scope="col"
                            class="px-3 py-2 text-left font-semibold"
                            :class="cellAlign(col, numericAlign)"
                        >
                            {{ col.label }}
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <template v-for="(row, ri) in rows" :key="row[rowKey] ?? ri">
                        <tr
                            class="border-b border-[var(--border)]/50 transition-colors duration-150 hover:bg-white/[0.04]"
                            :class="rowClassFn ? rowClassFn(row) : ''"
                            @click="expandable ? toggleExpand(row, rowKey, expandable) : null"
                        >
                            <td
                                v-for="col in columns"
                                :key="row[rowKey] + '-' + col.key"
                                class="px-3 py-2 text-[var(--text)]"
                                :class="cellAlign(col, numericAlign)"
                            >
                                <slot :name="'cell-' + col.key" :row="row" :col="col">
                                    {{ row[col.key] }}
                                </slot>
                            </td>
                        </tr>
                        <tr v-if="expandable && expandedKeys[row[rowKey]]" class="bg-black/10">
                            <td :colspan="columns.length" class="px-3 py-2">
                                <slot name="expanded" :row="row" />
                            </td>
                        </tr>
                    </template>
                </tbody>
            </table>
        </div>
        <div
            v-if="$slots.summary"
            class="border-t border-[var(--border)] bg-[var(--surface2)] px-3 py-2 text-[12px] font-semibold text-[var(--text)]"
        >
            <slot name="summary" />
        </div>
    </div>
</template>
