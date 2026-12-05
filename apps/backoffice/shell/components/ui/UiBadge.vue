<script>
/** @typedef {'success'|'warning'|'danger'|'neutral'|'info'|'violet'|'cyan'|'orange'|'lime'|'indigo'|'teal'|'rose'} BadgeVariant */

const BADGE_VARIANTS = [
    "success",
    "warning",
    "danger",
    "neutral",
    "info",
    "violet",
    "cyan",
    "orange",
    "lime",
    "indigo",
    "teal",
    "rose",
];

export default {
    props: {
        variant: {
            type: String,
            default: "neutral",
            /** @param {string} v */
            validator: (v) => BADGE_VARIANTS.includes(v),
        },
        text: { type: String, required: true },
    },
};
</script>

<script setup>
/** Тёмный BO: soft bg + читаемый text. */
const classes = {
    success: "bg-emerald-500/12 text-emerald-300",
    warning: "bg-amber-500/12 text-amber-300",
    danger: "bg-bo-accent-soft text-red-300",
    neutral: "bg-white/[0.06] text-bo-muted",
    info: "bg-sky-500/12 text-sky-300",
    violet: "bg-violet-500/12 text-violet-300",
    cyan: "bg-cyan-500/12 text-cyan-300",
    orange: "bg-orange-500/12 text-orange-300",
    lime: "bg-lime-500/12 text-lime-300",
    indigo: "bg-indigo-500/12 text-indigo-300",
    teal: "bg-teal-500/12 text-teal-300",
    rose: "bg-rose-500/12 text-rose-300",
};
</script>

<template>
    <span
        class="inline-flex items-center px-2.5 py-1 text-xs font-medium"
        :class="classes[variant] || classes.neutral"
    >
        {{ text }}
    </span>
</template>
