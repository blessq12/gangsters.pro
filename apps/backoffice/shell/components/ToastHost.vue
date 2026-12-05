<script setup>
import { useToast } from "../composables/useToast.js";
import ShellIcon from "./ShellIcon.vue";

/** @typedef {'orders'|'packing'|'kitchen'|'delivery'|'system'} ToastContext */

const toast = useToast();

/** @type {Record<ToastContext, { icon: string, label: string }>} */
const CONTEXT_UI = {
    orders: { icon: "live", label: "Заказы" },
    packing: { icon: "pack", label: "Сборка" },
    kitchen: { icon: "production", label: "Кухня" },
    delivery: { icon: "logistics", label: "Доставка" },
    system: { icon: "dot", label: "Система" },
};

/**
 * @param {ToastContext|string|undefined} context
 */
function contextMeta(context) {
    const key =
        context && Object.prototype.hasOwnProperty.call(CONTEXT_UI, context)
            ? /** @type {ToastContext} */ (context)
            : "system";
    return CONTEXT_UI[key];
}

/**
 * @param {number} id
 */
function onDismiss(id) {
    toast.dismiss(id);
}

/**
 * @param {number} id
 */
function onEnter(id) {
    toast.pause(id);
}

/**
 * @param {number} id
 */
function onLeave(id) {
    toast.resume(id);
}
</script>

<template>
    <!--
      z-40: выше topbar (z-20) и контента; ниже UiModal (z-50) / OrderNotes (z-60).
      pointer-events только на плашках — угол экрана не блокируется.
    -->
    <div
        class="pointer-events-none fixed right-4 top-[calc(4rem+0.75rem)] z-40 flex w-80 max-w-[calc(100vw-2rem)] flex-col gap-2 sm:right-6 lg:right-10"
        aria-live="polite"
    >
        <div
            v-for="item in toast.items"
            :key="item.id"
            role="status"
            class="pointer-events-auto flex cursor-pointer items-start gap-2.5 border border-bo-border border-l-2 bg-bo-elevated px-3 py-2.5 text-sm text-bo-fg shadow-bo"
            :class="
                item.variant === 'success' ? 'border-l-emerald-500' : 'border-l-bo-accent'
            "
            @click="onDismiss(item.id)"
            @mouseenter="onEnter(item.id)"
            @mouseleave="onLeave(item.id)"
        >
            <ShellIcon
                :name="contextMeta(item.context).icon"
                class="mt-0.5 h-4 w-4 shrink-0 text-bo-muted"
            />
            <div class="min-w-0 flex-1">
                <p
                    v-if="item.context !== 'system'"
                    class="mb-0.5 text-[11px] font-medium uppercase tracking-wide text-bo-muted"
                >
                    {{ contextMeta(item.context).label }}
                </p>
                <p class="leading-snug">{{ item.message }}</p>
            </div>
            <button
                type="button"
                class="shrink-0 leading-none text-bo-muted transition-colors hover:text-bo-fg"
                aria-label="Закрыть"
                @click.stop="onDismiss(item.id)"
            >
                ×
            </button>
        </div>
    </div>
</template>
