<script setup>
import { defineAsyncComponent } from "vue";
import DockPanelAsyncError from "./DockPanelAsyncError.vue";
import DockPanelAsyncLoading from "./DockPanelAsyncLoading.vue";

/**
 * Outer cart panel — лёгкий eager stub для dockKit.
 * Checkout/wizard graph только через async body (inner loader ok, не eternal outer).
 */
const CartCheckoutBody = defineAsyncComponent({
    loader: () => import("./CartCheckoutBody.vue"),
    loadingComponent: DockPanelAsyncLoading,
    errorComponent: DockPanelAsyncError,
    delay: 0,
    timeout: 15000,
});
</script>

<template>
    <CartCheckoutBody />
</template>
