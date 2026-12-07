<script setup>
/**
 * Split master–detail: на <lg один фокус (list | detail), на lg+ обе колонки.
 */
defineProps({
    detailOpen: { type: Boolean, default: false },
    backLabel: { type: String, default: "К списку" },
    /** Показать полосу «назад» над detail на mobile */
    showBackBar: { type: Boolean, default: true },
    /** lg:grid-cols-N — только 2 | 3 | 5 (purge-safe) */
    cols: {
        type: Number,
        default: 3,
        validator: (value) => [2, 3, 5].includes(Number(value)),
    },
    masterSpan: { type: Number, default: 1 },
    detailSpan: { type: Number, default: 2 },
});

defineEmits(["back"]);

function gridColsClass(cols) {
    if (cols === 2) {
        return "lg:grid-cols-2";
    }
    if (cols === 5) {
        return "lg:grid-cols-5";
    }
    return "lg:grid-cols-3";
}

function spanClass(span) {
    if (span === 2) {
        return "lg:col-span-2";
    }
    if (span === 3) {
        return "lg:col-span-3";
    }
    return "lg:col-span-1";
}
</script>

<template>
    <div class="grid min-h-0 flex-1 gap-3 lg:gap-4" :class="gridColsClass(cols)">
        <aside
            class="flex min-h-0 flex-col"
            :class="[spanClass(masterSpan), detailOpen ? 'hidden lg:flex' : 'flex']"
        >
            <slot name="master" />
        </aside>

        <section
            class="flex min-h-0 flex-col"
            :class="[spanClass(detailSpan), detailOpen ? 'flex' : 'hidden lg:flex']"
        >
            <div
                v-if="showBackBar"
                class="mb-2 flex shrink-0 items-center lg:hidden"
            >
                <button
                    type="button"
                    class="inline-flex min-h-11 items-center px-3 text-sm text-bo-muted underline transition-colors hover:text-bo-fg"
                    @click="$emit('back')"
                >
                    {{ backLabel }}
                </button>
            </div>
            <slot name="detail" />
        </section>
    </div>
</template>
