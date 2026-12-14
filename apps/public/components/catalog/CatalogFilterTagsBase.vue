<script setup>
import { computed } from "vue";

const props = defineProps({
    tags: {
        type: Array,
        default: () => [],
    },
    modelValue: {
        type: [Number, String, null],
        default: null,
    },
});

const emit = defineEmits(["update:modelValue", "change"]);

const items = computed(() => (Array.isArray(props.tags) ? props.tags : []).filter(Boolean));

/**
 * @param {number|string} id
 */
function isActive(id) {
    if (props.modelValue == null || props.modelValue === "") {
        return false;
    }
    return Number(props.modelValue) === Number(id);
}

/**
 * @param {number|string} id
 */
function select(id) {
    const next =
        props.modelValue != null && Number(props.modelValue) === Number(id) ? null : id;
    emit("update:modelValue", next);
    emit("change", next);
}
</script>

<template>
    <div
        v-if="items.length > 0"
        class="mb-4 flex gap-2 overflow-x-auto pb-1 [-ms-overflow-style:none] [scrollbar-width:none] [&::-webkit-scrollbar]:hidden"
        role="listbox"
        aria-label="Теги меню"
    >
        <button
            v-for="tag in items"
            :key="tag.id"
            type="button"
            role="option"
            class="inline-flex h-9 shrink-0 items-center border px-3 text-sm transition-colors"
            :class="
                isActive(tag.id)
                    ? 'border-black bg-black text-white'
                    : 'border-black/15 bg-white/70 text-black/80 hover:border-black/40'
            "
            :aria-selected="isActive(tag.id)"
            @click="select(tag.id)"
        >
            {{ tag.name }}
        </button>
    </div>
</template>
