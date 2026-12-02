<script setup>
import { computed, onMounted, onUnmounted, ref, watch } from "vue";
import { storeToRefs } from "pinia";
import { listKitchenOrders } from "../../../api/kitchen.js";
import { useApi } from "../../../shell/composables/useApi.js";
import { useToast } from "../../../shell/composables/useToast.js";
import { useAuthStore } from "../../../shell/store/authStore.js";
import UiBadge from "../../../shell/components/ui/UiBadge.vue";
import UiCard from "../../../shell/components/ui/UiCard.vue";
import { isKitchenToBeDisabled } from "../stationSession.js";

const toast = useToast();
const auth = useAuthStore();
const { employee } = storeToRefs(auth);
const listApi = useApi();

const items = ref(/** @type {Array<Record<string, unknown>>} */ ([]));
const featureDisabled = ref(false);
const featureMessage = ref("");

/** @type {ReturnType<typeof setInterval>|null} */
let pollTimer = null;
const POLL_MS = 10000;

const branchId = computed(() => {
    const raw = employee.value?.branch_id;
    const id = Number(raw);
    return Number.isFinite(id) && id > 0 ? id : null;
});

/**
 * @param {unknown} err
 * @param {string} fallback
 */
function handleKitchenError(err, fallback) {
    if (isKitchenToBeDisabled(err)) {
        featureDisabled.value = true;
        featureMessage.value =
            err instanceof Error && err.message
                ? err.message
                : "Кухня станций выключена (KITCHEN_TOBE_MODE=off).";
        items.value = [];
        stopPoll();
        return;
    }
    toast.error(err instanceof Error ? err.message : fallback);
}

/**
 * @param {unknown} units
 * @returns {Record<string, number>}
 */
function countByStatus(units) {
    /** @type {Record<string, number>} */
    const counts = {};
    const list = Array.isArray(units) ? units : [];
    for (const unit of list) {
        const status = String(unit?.status ?? "unknown");
        counts[status] = (counts[status] ?? 0) + 1;
    }
    return counts;
}

/**
 * @param {Record<string, number>} counts
 */
function statusSummary(counts) {
    const keys = Object.keys(counts);
    if (keys.length === 0) {
        return "нет единиц";
    }
    return keys.map((key) => `${key}: ${counts[key]}`).join(" · ");
}

/**
 * @param {boolean} [silent]
 */
async function load(silent = false) {
    if (!branchId.value) {
        items.value = [];
        return;
    }
    try {
        const payload = await listApi.run(() => listKitchenOrders(branchId.value));
        const rawItems = Array.isArray(payload?.items) ? payload.items : [];
        items.value = rawItems.map((row) => {
            const counts = countByStatus(row.units);
            return {
                order_id: row.order_id,
                opened_at: row.opened_at ?? null,
                cancelled: !!row.cancelled,
                cutting_gate_open: !!row.cutting_gate_open,
                assembly_gate_open: !!row.assembly_gate_open,
                units_total: Array.isArray(row.units) ? row.units.length : 0,
                status_counts: counts,
                status_summary: statusSummary(counts),
            };
        });
        featureDisabled.value = false;
        featureMessage.value = "";
    } catch (err) {
        if (!silent) {
            handleKitchenError(err, "Не удалось загрузить заказы кухни");
        } else if (isKitchenToBeDisabled(err)) {
            handleKitchenError(err, "");
        }
    }
}

function stopPoll() {
    if (pollTimer) {
        clearInterval(pollTimer);
        pollTimer = null;
    }
}

function restartPoll() {
    stopPoll();
    if (!featureDisabled.value && branchId.value) {
        pollTimer = setInterval(() => load(true), POLL_MS);
    }
}

/**
 * @param {boolean} open
 */
function gateVariant(open) {
    return open ? "success" : "neutral";
}

/**
 * @param {boolean} open
 * @param {string} label
 */
function gateText(open, label) {
    return `${label}: ${open ? "открыт" : "закрыт"}`;
}

watch(branchId, () => {
    load().then(() => restartPoll());
});

onMounted(async () => {
    if (!auth.bootstrapped) {
        await auth.bootstrap();
    }
    await load();
    restartPoll();
});

onUnmounted(() => {
    stopPoll();
});
</script>

<template>
    <div class="mx-auto w-full max-w-7xl space-y-8 px-4 py-6 sm:px-6 lg:px-10 lg:py-10">
        <div
            v-if="featureDisabled"
            class="border border-amber-500/40 bg-amber-500/10 px-4 py-3 text-sm text-amber-100"
            role="status"
        >
            <p class="font-medium">Заказы кухни (to-be) недоступны</p>
            <p class="mt-1 text-amber-100/80">
                {{
                    featureMessage ||
                    "Режим as-is тикетов (KITCHEN_TOBE_MODE=off). Включи parallel|instead."
                }}
            </p>
            <p class="mt-2 text-amber-100/70">
                Классическая очередь тикетов — в разделе «Очередь».
            </p>
        </div>

        <UiCard title="Заказы кухни">
            <p v-if="!branchId" class="text-sm text-bo-muted">
                У сотрудника не указан филиал смены — обзор недоступен.
            </p>

            <template v-else-if="!featureDisabled">
                <p class="mb-4 text-sm text-bo-muted">
                    Обзор to-be: гейты Cutting / Assembly и сводка единиц по статусам. Только
                    просмотр. Готовка — на «Станции (пилот)», тикеты as-is — в «Очередь».
                </p>

                <p v-if="listApi.loading && items.length === 0" class="text-sm text-bo-muted">
                    Загрузка…
                </p>

                <ul v-else-if="items.length > 0" class="space-y-3">
                    <li
                        v-for="row in items"
                        :key="String(row.order_id)"
                        class="border border-bo-border bg-black/20 px-4 py-3"
                    >
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <div class="text-sm text-bo-fg">
                                Заказ #{{ row.order_id }}
                                <span v-if="row.cancelled" class="ml-2 text-bo-muted">(отменён)</span>
                            </div>
                            <div class="flex flex-wrap gap-2">
                                <UiBadge
                                    :variant="gateVariant(row.cutting_gate_open)"
                                    :text="gateText(row.cutting_gate_open, 'CuttingGate')"
                                />
                                <UiBadge
                                    :variant="gateVariant(row.assembly_gate_open)"
                                    :text="gateText(row.assembly_gate_open, 'AssemblyGate')"
                                />
                            </div>
                        </div>
                        <p class="mt-2 text-sm text-bo-muted">
                            Единиц: {{ row.units_total }} · {{ row.status_summary }}
                        </p>
                        <p v-if="row.opened_at" class="mt-1 text-xs text-bo-muted">
                            opened {{ row.opened_at }}
                        </p>
                    </li>
                </ul>

                <p v-else class="text-sm text-bo-muted">Активных заказов кухни нет</p>
            </template>
        </UiCard>
    </div>
</template>
