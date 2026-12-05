<script setup>
import ShellIcon from "./ShellIcon.vue";

/** @typedef {'orders'|'packing'|'kitchen'|'delivery'|'system'} ToastContext */

const props = defineProps({
    message: { type: String, default: "" },
    context: { type: String, default: "system" },
    variant: { type: String, default: "success" },
});

/** @type {Record<ToastContext, { icon: string, label: string }>} */
const CONTEXT_UI = {
    orders: { icon: "live", label: "Заказы" },
    packing: { icon: "pack", label: "Сборка" },
    kitchen: { icon: "production", label: "Кухня" },
    delivery: { icon: "logistics", label: "Доставка" },
    system: { icon: "dot", label: "Система" },
};

/**
 * @param {string} context
 */
function contextMeta(context) {
    if (Object.prototype.hasOwnProperty.call(CONTEXT_UI, context)) {
        return CONTEXT_UI[/** @type {ToastContext} */ (context)];
    }
    return CONTEXT_UI.system;
}

const meta = contextMeta(props.context);
</script>

<template>
    <div class="bo-toast-message" :data-variant="variant" :data-context="context">
        <ShellIcon :name="meta.icon" class="bo-toast-message__icon" />
        <div class="bo-toast-message__body">
            <p v-if="context !== 'system'" class="bo-toast-message__label">
                {{ meta.label }}
            </p>
            <p class="bo-toast-message__text">{{ message }}</p>
        </div>
    </div>
</template>
