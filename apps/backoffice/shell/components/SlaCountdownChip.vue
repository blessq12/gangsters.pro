<script setup>
/**
 * Акцентный chip остатка SLA (order / ticket).
 * Tone задаёт экран через slaCountdownTone.
 */

/** @typedef {'ok'|'warn'|'danger'} SlaTone */
/** @typedef {'md'|'lg'} SlaSize */

const props = defineProps({
    text: { type: String, required: true },
    tone: {
        type: String,
        default: "ok",
        /** @param {string} v */
        validator: (v) => ["ok", "warn", "danger"].includes(v),
    },
    size: {
        type: String,
        default: "md",
        /** @param {string} v */
        validator: (v) => ["md", "lg"].includes(v),
    },
    title: { type: String, default: "Осталось" },
});

const toneClasses = {
    ok: "bg-white/10 text-bo-fg",
    warn: "bg-amber-500/15 text-amber-200",
    danger: "bg-bo-accent-soft text-red-300",
};

const sizeClasses = {
    md: "text-base",
    lg: "text-lg",
};
</script>

<template>
    <span
        class="inline-flex items-center rounded-sm px-2.5 py-1 font-semibold tabular-nums tracking-tight"
        :class="[toneClasses[props.tone] || toneClasses.ok, sizeClasses[props.size] || sizeClasses.md]"
        :title="title"
        role="status"
        :aria-label="`${title}: ${text}`"
    >
        {{ text }}
    </span>
</template>
