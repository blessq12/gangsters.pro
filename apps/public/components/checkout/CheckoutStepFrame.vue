<script setup>
import { computed, onBeforeUnmount, onMounted, onUpdated, useSlots } from "vue";
import { useAppDesign } from "../../design/useAppDesign";
import { useCheckoutFlowContext } from "../../modules/checkout/application/flowContext";
import { useCheckoutSheetNav } from "../../modules/checkout/application/checkoutSheetNav";
import { useCheckoutNavTotal } from "../../modules/checkout/application/preview";
import { CHECKOUT_WAITER_LINES } from "../../modules/checkout/application/session";

const props = defineProps({
    /** @type {'cart'|'upsell'|'fulfillment'|'confirm'|'success'} */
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
const sheetNav = useCheckoutSheetNav();
const { navTotalLabel } = useCheckoutNavTotal();
const useHostFooterNav = computed(() => Boolean(sheetNav));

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

const showHeaderTotal = computed(
    () => props.group !== "success" && Boolean(String(navTotalLabel.value || "").trim()),
);

const showHeader = computed(
    () => showProgress.value || Boolean(waiterLine.value) || showHeaderTotal.value,
);

const hasNavSlot = computed(() => Boolean(slots.nav));

function syncSheetNav() {
    if (!sheetNav) return;
    if (slots.nav) {
        sheetNav.setNavSlot(() => slots.nav());
        return;
    }
    sheetNav.clearNavSlot();
}

onMounted(syncSheetNav);
onUpdated(syncSheetNav);
onBeforeUnmount(() => {
    sheetNav?.clearNavSlot();
});
</script>

<template>
    <div :class="s.flowBody">
        <div v-if="showHeader" :class="[s.storyHeader, 'shrink-0']">
            <div :class="s.storyHeaderRow">
                <div class="min-w-0 flex-1 space-y-1">
                    <p v-if="showProgress" :class="s.storyProgress">
                        Шаг {{ stepMeta.n }} из {{ stepMeta.total }}
                    </p>
                    <p v-if="waiterLine" :class="s.storyWaiterLine">
                        {{ waiterLine }}
                    </p>
                </div>
                <p v-if="showHeaderTotal" :class="s.storyTotal">
                    {{ navTotalLabel }}
                </p>
            </div>
        </div>

        <div :class="s.flowContent">
            <slot />
        </div>

        <!-- Fallback: без host footer (не cart dock). -->
        <div v-if="hasNavSlot && !useHostFooterNav" :class="s.flowNav">
            <slot name="nav" />
        </div>
    </div>
</template>
