<script setup>
import { computed, ref, watch } from "vue";
import { storeToRefs } from "pinia";
import { useAppDesign } from "../../../design/useAppDesign";
import {
    formatDeliveryMethodRu,
} from "../../../modules/client/application/orderDisplay";
import {
    getOrderJourneySteps,
    resolveOrderJourneyStepIndex,
} from "../../../modules/client/application/orderJourney";
import { useOrderStore } from "../../../modules/client/store/orderStore";

const os = useAppDesign().components.orderStatus;
const orderStore = useOrderStore();
const { activeOrderUi, stripExpanded, statusPulseAt, terminalFlash } = storeToRefs(orderStore);

const pulsing = ref(false);
/** @type {ReturnType<typeof setTimeout>|null} */
let pulseTimer = null;

watch(statusPulseAt, (at) => {
    if (!at) {
        return;
    }
    pulsing.value = true;
    if (pulseTimer != null) {
        clearTimeout(pulseTimer);
    }
    pulseTimer = setTimeout(() => {
        pulseTimer = null;
        pulsing.value = false;
    }, 650);
});

const journeySteps = computed(() => {
    const active = activeOrderUi.value;
    if (!active) {
        return [];
    }
    return getOrderJourneySteps(active.deliveryMethod);
});

const currentStepIndex = computed(() => {
    const active = activeOrderUi.value;
    if (!active) {
        return -1;
    }
    return resolveOrderJourneyStepIndex(active.status, active.deliveryMethod);
});

const deliveryHint = computed(() => {
    const method = activeOrderUi.value?.deliveryMethod;
    if (!method) {
        return "";
    }
    return formatDeliveryMethodRu(method);
});

const surfaceClasses = computed(() => [os.surface, pulsing.value ? os.surfacePulse : ""]);

function toggleExpanded() {
    if (!activeOrderUi.value) {
        return;
    }
    orderStore.setStripExpanded(!stripExpanded.value);
}

function stepDotClass(index) {
    const current = currentStepIndex.value;
    if (index < current) {
        return [os.trackDot, os.trackDotDone];
    }
    if (index === current) {
        return [os.trackDot, os.trackDotCurrent];
    }
    return [os.trackDot];
}

function stepLabelClass(index) {
    return [
        os.trackLabel,
        index === currentStepIndex.value ? os.trackLabelActive : "",
    ];
}
</script>

<template>
    <div v-if="terminalFlash && !activeOrderUi" :class="os.wrap">
        <div :class="[os.surface, os.terminal]">
            <span :class="os.terminalAccent">{{ terminalFlash.number }}</span>
            · {{ terminalFlash.label }}
        </div>
    </div>

    <div v-else-if="activeOrderUi" :class="os.wrap">
        <div :class="surfaceClasses">
            <button type="button" :class="os.collapsedBtn" @click="toggleExpanded">
                <div :class="os.collapsedMain">
                    <p :class="os.number">
                        {{ activeOrderUi.number }}
                    </p>
                    <p :class="os.step">
                        {{ activeOrderUi.stepLabel || "В работе" }}
                    </p>
                    <p v-if="deliveryHint" :class="os.hint">
                        {{ deliveryHint }}
                    </p>
                </div>
                <i
                    :class="[
                        os.chevron,
                        stripExpanded ? 'mdi-chevron-down' : 'mdi-chevron-up',
                    ]"
                    aria-hidden="true"
                />
            </button>

            <div v-if="stripExpanded" :class="os.expanded">
                <div :class="os.track" role="list">
                    <div
                        v-for="(step, index) in journeySteps"
                        :key="step.id"
                        :class="os.trackStep"
                        role="listitem"
                    >
                        <span :class="stepDotClass(index)" aria-hidden="true" />
                        <span :class="stepLabelClass(index)">{{ step.label }}</span>
                    </div>
                </div>
                <p :class="os.expandedMeta">
                    <span>{{ activeOrderUi.number }}</span>
                    <span v-if="deliveryHint" aria-hidden="true">·</span>
                    <span v-if="deliveryHint">{{ deliveryHint }}</span>
                </p>
            </div>
        </div>
    </div>
</template>

<style scoped></style>
