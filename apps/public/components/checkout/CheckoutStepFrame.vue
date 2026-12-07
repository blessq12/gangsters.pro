<script setup>
import { computed, useSlots } from "vue";
import { useAppDesign } from "../../design/useAppDesign";
import { useCheckoutDockNav } from "../../modules/checkout/application/checkoutDockNav";
import { useCheckoutFlowContext } from "../../modules/checkout/application/flowContext";
import { CHECKOUT_WAITER_LINES } from "../../modules/checkout/application/session";

const props = defineProps({
    /** @type {'cart'|'upsell'|'guest'|'fulfillment'|'confirm'|'success'} */
    group: {
        type: String,
        required: true,
    },
    /** Переопределение реплики официанта */
    line: {
        type: String,
        default: null,
    },
});

const slots = useSlots();
const s = useAppDesign().components.checkout.shared;
const { checkoutState } = useCheckoutFlowContext();
const dockNav = useCheckoutDockNav();

const waiterLine = computed(() => {
    if (props.line != null && String(props.line).trim() !== "") {
        return String(props.line).trim();
    }
    return CHECKOUT_WAITER_LINES[props.group] ?? null;
});

const stepMeta = computed(() => {
    const bag = checkoutState.checkoutStepMeta;
    if (!bag || typeof bag !== "object") return null;
    return bag[props.group] ?? null;
});

const showProgress = computed(() => {
    const meta = stepMeta.value;
    return meta && Number(meta.n) >= 1 && Number(meta.total) >= 1;
});

const hasNavSlot = computed(() => Boolean(slots.nav));
const useDockFooterNav = computed(() => Boolean(dockNav) && hasNavSlot.value);
</script>

<template>
    <div :class="s.flowBody">
        <div v-if="showProgress || waiterLine" :class="[s.storyHeader, 'shrink-0']">
            <p v-if="showProgress" :class="s.storyProgress">
                Шаг {{ stepMeta.n }} из {{ stepMeta.total }}
            </p>
            <p v-if="waiterLine" :class="s.storyWaiterLine">
                {{ waiterLine }}
            </p>
        </div>

        <div :class="s.flowContent">
            <slot />
        </div>

        <!-- Cart dock: CTA в #footer панели (вне scroll). Иначе — inline fallback. -->
        <Teleport v-if="useDockFooterNav" :to="dockNav.selector">
            <div :class="s.flowNav" data-checkout-dock-nav>
                <slot name="nav" />
            </div>
        </Teleport>
        <div v-else-if="hasNavSlot" :class="s.flowNav">
            <slot name="nav" />
        </div>
    </div>
</template>
