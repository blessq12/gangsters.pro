<script setup>
import { computed, ref, watch } from "vue";
import { storeToRefs } from "pinia";
import { useAppDesign } from "../../../design/useAppDesign";
import { progressPercentForOrderStatus } from "../../../modules/client/application/orderJourney";
import { useOrderStore } from "../../../modules/client/store/orderStore";

const os = useAppDesign().components.orderStatus;
const orderStore = useOrderStore();
const { activeOrderUi, statusPulseAt } = storeToRefs(orderStore);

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

const surfaceClasses = computed(() => [os.surface, pulsing.value ? os.surfacePulse : ""]);

const progressPercent = computed(() => {
    const active = activeOrderUi.value;
    if (!active) {
        return 0;
    }
    return progressPercentForOrderStatus(active.status, active.deliveryMethod);
});

const progressStyle = computed(() => ({
    width: `${progressPercent.value}%`,
}));
</script>

<template>
    <div v-if="activeOrderUi" :class="os.wrap">
        <div
            :class="surfaceClasses"
            role="status"
            :aria-label="`${activeOrderUi.number}: ${activeOrderUi.statusLabel}`"
        >
            <div
                :class="os.progress"
                :style="progressStyle"
                aria-hidden="true"
            />
            <div :class="os.content">
                <span :class="os.number">{{ activeOrderUi.number }}</span>
                <span :class="os.status">{{ activeOrderUi.statusLabel }}</span>
            </div>
        </div>
    </div>
</template>

<style scoped></style>
