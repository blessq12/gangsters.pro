<script setup>
import { computed } from "vue";
import { useAppDesign } from "../../design/useAppDesign";

const props = defineProps({
    title: {
        type: String,
        default: "",
    },
    /**
     * default — accent heading;
     * quiet — muted overline без рамки;
     * form — одна тяжёлая рамка (primary cluster);
     * inset — nested card.
     */
    variant: {
        type: String,
        default: "default",
    },
});

const s = useAppDesign().components.checkout.shared;

const normalizedVariant = computed(() => {
    if (props.variant === "form") {
        return "form";
    }
    if (props.variant === "quiet") {
        return "quiet";
    }
    if (props.variant === "muted" || props.variant === "inset") {
        return "inset";
    }
    return "default";
});

const sectionClass = computed(() => {
    if (normalizedVariant.value === "form") {
        return s.sectionForm;
    }
    if (normalizedVariant.value === "inset") {
        return s.sectionInset;
    }
    if (normalizedVariant.value === "quiet") {
        return s.sectionQuiet;
    }
    return "space-y-2";
});

const titleClass = computed(() => {
    if (
        normalizedVariant.value === "quiet" ||
        normalizedVariant.value === "form" ||
        normalizedVariant.value === "inset"
    ) {
        return s.sectionOverline;
    }
    return s.headingSm;
});
</script>

<template>
    <section :class="sectionClass">
        <p v-if="title" :class="titleClass">
            {{ title }}
        </p>
        <slot />
    </section>
</template>
