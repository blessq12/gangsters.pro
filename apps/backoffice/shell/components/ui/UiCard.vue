<script setup>
defineProps({
    title: { type: String, default: "" },
});
</script>

<template>
    <section class="min-w-0 max-w-full border border-bo-border bg-bo-elevated shadow-bo">
        <header
            v-if="title || $slots.actions"
            class="flex min-w-0 flex-wrap items-center justify-between gap-3 px-4 pb-2 pt-4 sm:gap-4 sm:px-6 sm:pt-6"
        >
            <h2
                v-if="title"
                class="min-w-0 truncate text-lg font-semibold tracking-tight text-bo-fg"
            >
                {{ title }}
            </h2>
            <div
                v-if="$slots.actions"
                class="flex shrink-0 flex-wrap items-center gap-2 sm:gap-3"
            >
                <slot name="actions" />
            </div>
        </header>
        <div class="min-w-0 max-w-full p-4 sm:p-6">
            <slot />
        </div>
    </section>
</template>
