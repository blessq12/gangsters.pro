<script setup>
import { computed, unref } from "vue";
import { useAppDesign } from "../../../design/useAppDesign";
import { useCheckoutFlowContext } from "./flowContext";
import { getCheckoutWizardStep } from "./wizard";

/**
 * Оболочка визарда: владеет только выбором плагина по activeStep.
 * Состояние шага и переходы — в useCheckoutWizard (через checkout flow context).
 */
const { activeStep } = useCheckoutFlowContext();
const wizardFill = useAppDesign().components.dockPanels.shared.wizardFill;

const activeStepDefinition = computed(() => getCheckoutWizardStep(unref(activeStep)));

const ActiveStepComponent = computed(() => activeStepDefinition.value?.component ?? null);

const activeStepKey = computed(() => activeStepDefinition.value?.id ?? "unknown");
</script>

<template>
    <div :class="wizardFill">
        <component :is="ActiveStepComponent" v-if="ActiveStepComponent" :key="activeStepKey" />
    </div>
</template>
