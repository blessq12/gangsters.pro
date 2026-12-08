<script setup>
import { computed } from "vue";

const props = defineProps({
    columns: { type: Array, required: true },
    rows: { type: Array, default: () => [] },
    loading: { type: Boolean, default: false },
    emptyText: { type: String, default: "Нет данных" },
    rowKey: { type: String, default: "id" },
});

defineEmits(["row-click"]);

/** Сумма width колонок → min-width таблицы; скролл остаётся в .bo-table-scroll, не на page. */
const tableMinWidthStyle = computed(() => {
    let sumPx = 0;
    for (const col of props.columns) {
        if (!col?.width) {
            continue;
        }
        const match = String(col.width).match(/^(\d+(?:\.\d+)?)px$/);
        if (match) {
            sumPx += Number(match[1]);
        }
    }
    if (sumPx < 1) {
        return undefined;
    }

    return { minWidth: `${sumPx}px`, width: "100%" };
});
</script>

<template>
    <!-- Единый mobile-подход ops: horizontal scroll + sticky primary col -->
    <div
        class="bo-table-scroll min-w-0 w-full max-w-full overflow-x-auto border border-bo-border"
    >
        <div v-if="loading" class="px-4 py-8 text-center text-sm text-bo-muted sm:px-6 sm:py-12">
            Загрузка…
        </div>
        <table v-else class="bo-table table-fixed text-sm" :style="tableMinWidthStyle">
            <thead class="border-b border-bo-border bg-white/[0.02]">
                <tr>
                    <th
                        v-for="(col, colIndex) in columns"
                        :key="col.key"
                        class="px-3 py-3 text-[11px] font-medium uppercase tracking-[0.12em] text-bo-muted sm:px-4"
                        :class="[
                            col.align === 'right'
                                ? 'text-right'
                                : col.align === 'center'
                                  ? 'text-center'
                                  : 'text-left',
                            col.truncate ? 'truncate' : 'whitespace-nowrap',
                            colIndex === 0 ? 'bo-table-sticky' : '',
                        ]"
                        :style="col.width ? { width: col.width } : undefined"
                    >
                        {{ col.label }}
                    </th>
                </tr>
            </thead>
            <tbody class="divide-y divide-bo-border">
                <tr v-if="rows.length === 0">
                    <td :colspan="columns.length" class="px-4 py-12 text-center text-bo-muted">
                        {{ emptyText }}
                    </td>
                </tr>
                <tr
                    v-for="(row, index) in rows"
                    :key="row[rowKey] ?? index"
                    class="bo-table-row cursor-pointer transition-colors duration-150 hover:bg-white/[0.03]"
                    @click="$emit('row-click', row)"
                >
                    <td
                        v-for="(col, colIndex) in columns"
                        :key="col.key"
                        class="px-3 py-3.5 align-middle text-bo-fg sm:px-4"
                        :class="[
                            col.align === 'right'
                                ? 'text-right'
                                : col.align === 'center'
                                  ? 'text-center'
                                  : 'text-left',
                            col.truncate ? 'max-w-0 truncate' : 'whitespace-nowrap',
                            colIndex === 0 ? 'bo-table-sticky' : '',
                        ]"
                        :title="col.truncate ? String(row[col.key] ?? '') : undefined"
                    >
                        <slot :name="`cell-${col.key}`" :row="row" :value="row[col.key]">
                            {{ row[col.key] }}
                        </slot>
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
</template>

<style scoped>
.bo-table-row {
    min-height: 2.75rem;
}

@media (max-width: 1023px) {
    .bo-table-sticky {
        position: sticky;
        left: 0;
        z-index: 1;
        background-color: var(--bo-elevated);
        box-shadow: 1px 0 0 var(--bo-border);
    }

    thead .bo-table-sticky {
        z-index: 2;
        background-color: var(--bo-surface);
    }

    .bo-table-row td {
        min-height: 2.75rem;
        padding-top: 0.875rem;
        padding-bottom: 0.875rem;
    }
}
</style>
