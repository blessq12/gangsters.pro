<script setup>
import { computed } from "vue";
import { useAppDesign } from "../../design/useAppDesign";

const props = defineProps({
    product: {
        type: Object,
        required: true,
    },
    variant: {
        type: String,
        default: "desktop",
        validator: (value) => ["desktop", "mobileGrid"].includes(value),
    },
});

const tokens =
    useAppDesign().components.catalog.cards[props.variant === "desktop" ? "desktop" : "mobileGrid"];

const displayWeight = computed(() => {
    const grams = Number(props.product?.weight);
    if (!Number.isFinite(grams) || grams <= 0) return null;
    return Math.round(grams);
});
</script>

<template>
    <div :class="tokens.badgesCol">
        <div v-if="displayWeight != null" :class="tokens.weightPill">
            {{ displayWeight }}&nbsp;г
        </div>
    </div>
</template>
