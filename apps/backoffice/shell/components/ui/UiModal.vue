<script setup>
import { computed, watch } from "vue";

const props = defineProps({
    open: { type: Boolean, default: false },
    title: { type: String, default: "" },
    /** md — узкое, lg — шире, xl — двухколоночные карточки */
    size: {
        type: String,
        default: "md",
        validator: (value) => ["md", "lg", "xl"].includes(value),
    },
    /**
     * Фиксированная высота диалога (не сжимается под контент).
     * Слот получает flex-колонку с overflow внутри.
     */
    fixed: { type: Boolean, default: false },
});

const emit = defineEmits(["close"]);

const sizeClass = computed(() => {
    if (props.size === "xl") {
        return "max-w-6xl";
    }
    if (props.size === "lg") {
        return "max-w-4xl";
    }
    return "max-w-xl";
});

const shellClass = computed(() => {
    if (props.fixed) {
        return "flex h-dvh max-h-dvh w-full flex-col overflow-hidden border-0 bg-bo-elevated text-bo-fg shadow-bo-lg sm:h-[min(52rem,90dvh)] sm:max-h-[90dvh] sm:border sm:border-bo-border-strong lg:border-bo-border-strong";
    }
    return "max-h-dvh w-full overflow-auto border-0 bg-bo-elevated text-bo-fg shadow-bo-lg sm:max-h-[90dvh] sm:border sm:border-bo-border-strong";
});

watch(
    () => props.open,
    (isOpen) => {
        document.body.style.overflow = isOpen ? "hidden" : "";
    },
);
</script>

<template>
    <Teleport to="body">
        <div
            v-if="open"
            class="fixed inset-0 z-50 flex items-stretch justify-center bg-black/60 p-0 backdrop-blur-md sm:items-center sm:p-6"
            style="padding-top: env(safe-area-inset-top, 0px); padding-bottom: env(safe-area-inset-bottom, 0px)"
            @click.self="emit('close')"
        >
            <div
                :class="[shellClass, sizeClass, 'sm:mx-auto']"
                class="min-h-0 flex-1 sm:flex-none"
                role="dialog"
                aria-modal="true"
            >
                <header
                    class="flex shrink-0 items-center justify-between px-4 pb-2 pt-4 sm:px-6 sm:pt-6"
                >
                    <h3 class="text-lg font-semibold tracking-tight text-bo-fg">
                        {{ title }}
                    </h3>
                    <button
                        type="button"
                        class="flex h-11 w-11 items-center justify-center text-xl text-bo-muted transition-colors hover:bg-white/[0.06] hover:text-bo-fg sm:h-9 sm:w-9"
                        aria-label="Закрыть"
                        @click="emit('close')"
                    >
                        ×
                    </button>
                </header>
                <div
                    class="min-h-0 px-4 py-4 sm:px-6 sm:py-5"
                    :class="fixed ? 'flex flex-1 flex-col overflow-hidden' : ''"
                >
                    <slot />
                </div>
                <footer
                    v-if="$slots.footer"
                    class="flex shrink-0 justify-end gap-3 border-t border-bo-border px-4 py-3 sm:px-6 sm:py-4"
                    style="padding-bottom: max(0.75rem, env(safe-area-inset-bottom, 0px))"
                >
                    <slot name="footer" />
                </footer>
            </div>
        </div>
    </Teleport>
</template>
