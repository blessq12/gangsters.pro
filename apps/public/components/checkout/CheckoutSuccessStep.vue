<script setup>
import { computed } from "vue";
import { useAppDesign } from "../../design/useAppDesign";
import { useCheckoutFlowContext } from "../../modules/checkout/application/flowContext";
import { CHECKOUT_NAV_LABELS } from "../../modules/checkout/application/session";
import { useOrderStore } from "../../modules/client/store/orderStore";
import { useUserStore } from "../../modules/client/store/userStore";
import { useUiStore } from "../../modules/shell/store/uiStore";
import CheckoutStepFrame from "./CheckoutStepFrame.vue";
import CheckoutStepNav from "./CheckoutStepNav.vue";

const s = useAppDesign().components.checkout.shared;
const su = useAppDesign().components.checkout.success;

const { goToCart, lastCreatedOrder, successSummary, checkoutState } = useCheckoutFlowContext();
const { formatPrice } = checkoutState;
const userStore = useUserStore();
const orderStore = useOrderStore();
const uiStore = useUiStore();

const isAuthed = computed(() => Boolean(userStore.token && userStore.profile?.id));

const orderNumber = computed(() => {
    const fromSummary = successSummary.value?.orderNumber;
    if (typeof fromSummary === "string" && fromSummary.trim() !== "") {
        return fromSummary.trim();
    }
    const order = lastCreatedOrder.value;
    if (order?.number) {
        return String(order.number);
    }
    const id = successSummary.value?.orderId ?? order?.id;
    if (id == null || id === "") {
        return null;
    }
    const padded = String(id).padStart(4, "0");
    const createdAt = order?.created_at;
    if (createdAt) {
        try {
            const year = new Date(createdAt).getFullYear() % 100;
            if (!Number.isNaN(year)) {
                return `ORD-${padded}-${String(year).padStart(2, "0")}`;
            }
        } catch {
            /* noop */
        }
    }
    return `ORD-${padded}`;
});

const recapLines = computed(() => {
    const summary = successSummary.value;
    if (!summary) {
        return [];
    }

    return [
        summary.deliveryLine ? { label: "Получение", value: summary.deliveryLine } : null,
        summary.paymentLine ? { label: "Оплата", value: summary.paymentLine } : null,
        summary.totalRubles != null
            ? { label: "Сумма", value: `${formatPrice(summary.totalRubles)} ₽` }
            : null,
    ].filter(Boolean);
});

async function trackOrder() {
    await orderStore.focusActiveOrderStrip();
    uiStore.setDockActive(null);
}
</script>

<template>
    <CheckoutStepFrame group="success">
        <h2 v-if="orderNumber" :class="su.orderTitle">Заказ №{{ orderNumber }}</h2>

        <ul v-if="recapLines.length" class="space-y-2">
            <li v-for="line in recapLines" :key="line.label" :class="s.offerCard">
                <div class="min-w-0 flex-1">
                    <p :class="s.offerCardMeta">
                        {{ line.label }}
                    </p>
                    <p :class="s.offerCardTitle">
                        {{ line.value }}
                    </p>
                </div>
            </li>
        </ul>

        <p v-if="orderNumber && isAuthed" :class="su.supportHint">
            Статус заказа будет на полоске над меню внизу — можно следить, не открывая ЛК.
        </p>
        <p v-else-if="orderNumber" :class="su.supportHint">
            Сохрани номер — назови его и телефон, если захочешь уточнить статус. В ЛК статус
            виден сразу после входа.
        </p>

        <button
            v-if="isAuthed"
            type="button"
            :class="s.btnSecondaryOutline"
            @click="trackOrder"
        >
            Следить за заказом
        </button>

        <template #nav>
            <CheckoutStepNav
                :show-back="false"
                :primary-label="CHECKOUT_NAV_LABELS.success"
                @primary="goToCart"
            />
        </template>
    </CheckoutStepFrame>
</template>
