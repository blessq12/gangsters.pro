<script setup>
import { computed, defineAsyncComponent, defineComponent, watch } from "vue";
import { useAppDesign } from "../../../../design/useAppDesign";
import {
    getCheckoutWizardStep,
    resolveCheckoutDockTitle,
    useCheckout,
} from "../../../../modules/checkout/application/wizard";
import { provideCheckoutFlow } from "../../../../modules/checkout/application/flowContext";
import { provideCheckoutSheetNav } from "../../../../modules/checkout/application/checkoutSheetNav";
import { useUiStore } from "../../../../modules/shell/store/uiStore";
import DockPanelLayout from "../DockPanelLayout.vue";
import DockPanelAsyncError from "./DockPanelAsyncError.vue";
import DockPanelAsyncLoading from "./DockPanelAsyncLoading.vue";

const CheckoutWizardHost = defineAsyncComponent({
    loader: () => import("../../../../modules/checkout/application/CheckoutWizardHost.vue"),
    loadingComponent: DockPanelAsyncLoading,
    errorComponent: DockPanelAsyncError,
    delay: 0,
    timeout: 15000,
});

const uiStore = useUiStore();
const panels = useAppDesign().components.dockPanels;
const flowNavClass = useAppDesign().components.checkout.shared.flowNav;

const flow = useCheckout();
provideCheckoutFlow(flow);
const sheetNav = provideCheckoutSheetNav();
const { renderFn, revision } = sheetNav;

const hasSheetNav = computed(() => renderFn.value != null);

const SheetNavOutlet = defineComponent({
    name: "CheckoutSheetNavOutlet",
    setup() {
        return () => {
            void revision.value;
            return renderFn.value?.() ?? null;
        };
    },
});

const { activeStep, handleStartCheckout } = flow;

const dockTitle = computed(
    () =>
        getCheckoutWizardStep(activeStep.value)?.title ??
        resolveCheckoutDockTitle(activeStep.value),
);

function tryConsumeCheckoutStart() {
    if (!uiStore.pendingCheckoutStart) return;
    if (uiStore.dockActiveId !== "cart") return;
    uiStore.consumeCheckoutStart();
    handleStartCheckout();
}

watch(
    () => uiStore.pendingCheckoutStart,
    (pending) => {
        if (pending) tryConsumeCheckoutStart();
    },
);

watch(
    () => uiStore.dockActiveId,
    () => {
        tryConsumeCheckoutStart();
    },
);
</script>

<template>
    <DockPanelLayout :title="dockTitle" footer-variant="bare">
        <div :class="panels.shared.fillColumn">
            <CheckoutWizardHost />
        </div>

        <template #footer>
            <div v-if="hasSheetNav" :class="flowNavClass">
                <SheetNavOutlet />
            </div>
        </template>
    </DockPanelLayout>
</template>
