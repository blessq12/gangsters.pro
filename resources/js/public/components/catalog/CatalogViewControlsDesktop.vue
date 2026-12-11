<script setup>
import { useAppDesign } from "../../design/useAppDesign";

defineProps({
    cardsPerRow: {
        type: Number,
        default: 3,
    },
    options: {
        type: Array,
        default: () => [2, 3, 4],
    },
});

const emit = defineEmits(["update:cardsPerRow"]);

const d = useAppDesign().components.catalog.viewControls.desktop;
</script>

<template>
    <div :class="d.wrapper">
        <span :class="d.label">Карточек:</span>
        <button
            v-for="n in options"
            :key="n"
            type="button"
            :class="[d.btn, cardsPerRow === n ? d.btnActive : d.btnInactive]"
            @click="emit('update:cardsPerRow', n)"
        >
            {{ n }}
        </button>
    </div>
</template>

<style scoped></style>
