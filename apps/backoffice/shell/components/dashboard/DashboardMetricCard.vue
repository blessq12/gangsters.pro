<script setup>
defineProps({
    label: { type: String, required: true },
    value: { type: [String, Number], required: true },
    /** Короткое пояснение под названием (owner analytics и др.). */
    hint: { type: String, default: null },
    to: { type: [Object, String], default: null },
});
</script>

<template>
    <component
        :is="to ? 'RouterLink' : 'div'"
        :to="to || undefined"
        class="block border border-bo-border bg-bo-elevated px-4 py-4 transition-colors"
        :class="to ? 'hover:border-bo-accent' : ''"
        :title="hint || undefined"
    >
        <p class="text-xs uppercase tracking-[0.12em] text-bo-muted">
            {{ label }}
        </p>
        <p v-if="hint" class="mt-1 text-[11px] leading-snug text-bo-muted/90 normal-case tracking-normal">
            {{ hint }}
        </p>
        <p
            class="font-semibold tabular-nums text-bo-fg"
            :class="hint ? 'mt-2 text-xl' : 'mt-2 text-2xl'"
        >
            {{ value }}
        </p>
    </component>
</template>
