<script setup>
import { computed, onMounted, ref } from "vue";
import { useRouter } from "vue-router";
import { storeToRefs } from "pinia";
import { getBranch } from "../../../api/company.js";
import { assignRouteSheetCourier, createRouteSheet } from "../../../api/delivery.js";
import { listOrders } from "../../../api/orders.js";
import { listEmployees } from "../../../api/staff.js";
import { useApi } from "../../../shell/composables/useApi.js";
import { useOpsListSync } from "../../../shell/composables/useOpsListSync.js";
import { useToast } from "../../../shell/composables/useToast.js";
import { matchAssembleReady } from "../../../shell/realtime/opsListMatch.js";
import { useAuthStore } from "../../../shell/store/authStore.js";
import { formatAddress, orderNumberOf } from "../../../shell/domain/orderStage.js";
import { useMobileMasterDetail } from "../../../shell/composables/useMobileMasterDetail.js";
import MobileMasterDetail from "../../../shell/components/layout/MobileMasterDetail.vue";
import UiButton from "../../../shell/components/ui/UiButton.vue";
import UiFormField from "../../../shell/components/ui/UiFormField.vue";
import RouteOrdersMap from "../../../shell/components/maps/RouteOrdersMap.vue";

const router = useRouter();
const toast = useToast();
const auth = useAuthStore();
const { employee } = storeToRefs(auth);
const loadApi = useApi();
const actionApi = useApi();
const { detailOpen: mobileMapOpen, openDetail: openMapMobile, closeDetail: closeMapMobile } =
    useMobileMasterDetail();

const readyOrders = ref(/** @type {Array<Record<string, unknown>>} */ ([]));
const couriers = ref(/** @type {Array<Record<string, unknown>>} */ ([]));
const selectedOrderIds = ref(/** @type {number[]} */ ([]));
const courierId = ref("");
const branchCity = ref("");

const branchId = computed(() => {
    const raw = employee.value?.branch_id;
    const id = Number(raw);
    return Number.isFinite(id) && id > 0 ? id : null;
});

const mapOrders = computed(() => {
    const city = String(branchCity.value || "").trim();
    return readyOrders.value.map((order) => {
        const address = order?.delivery?.address ?? order?.address ?? null;
        return {
            id: Number(order.id),
            title: orderNumberOf(order) || `Заказ #${order.id}`,
            subtitle: String(order?.client?.name ?? "").trim() || "—",
            street: address?.street ? String(address.street) : "",
            house: address?.house ? String(address.house) : "",
            // Город всегда филиала — не address.city из payload.
            city,
            latitude: address?.lat ?? address?.latitude ?? null,
            longitude: address?.lng ?? address?.longitude ?? null,
        };
    });
});

const selectedCount = computed(() => selectedOrderIds.value.length);

function asList(payload) {
    return Array.isArray(payload) ? payload : (payload?.items ?? []);
}

function isSelected(id) {
    return selectedOrderIds.value.includes(Number(id));
}

function toggleOrder(id) {
    const num = Number(id);
    if (!Number.isFinite(num) || num <= 0) {
        return;
    }
    const idx = selectedOrderIds.value.indexOf(num);
    if (idx >= 0) {
        selectedOrderIds.value = selectedOrderIds.value.filter((item) => item !== num);
        return;
    }
    selectedOrderIds.value = [...selectedOrderIds.value, num];
}

async function loadCouriers() {
    try {
        couriers.value = asList(await listEmployees({ role: "courier", offset: 0, limit: 100 }));
    } catch {
        couriers.value = [];
    }
}

async function loadReadyOrders() {
    try {
        const payload = await loadApi.run(() =>
            listOrders({ status: "packed", offset: 0, limit: 100 }),
        );
        readyOrders.value = (payload?.items ?? []).filter(
            (order) => order.delivery?.method === "courier",
        );
    } catch (err) {
        readyOrders.value = [];
        toast.error(err instanceof Error ? err.message : "Не удалось загрузить готовые заказы", { context: "delivery" });
    }
}

function goBack() {
    router.push({ name: "administrator-logistics" });
}

async function onSubmit() {
    if (selectedOrderIds.value.length === 0) {
        toast.error("Выбери хотя бы один готовый заказ", { context: "delivery" });
        return;
    }
    const courier = Number(courierId.value);
    if (!courier) {
        toast.error("Выбери курьера", { context: "delivery" });
        return;
    }

    try {
        const created = await actionApi.run(() =>
            createRouteSheet({
                order_ids: [...selectedOrderIds.value],
            }),
        );
        const sheetId = created?.id;
        if (!sheetId) {
            throw new Error("Лист создан без id");
        }
        await actionApi.run(() => assignRouteSheetCourier(sheetId, { courier_id: courier }));
        goBack();
    } catch (err) {
        toast.error(err instanceof Error ? err.message : "Не удалось выпустить лист", { context: "delivery" });
    }
}

async function loadBranchCity() {
    if (!branchId.value) {
        branchCity.value = "";
        return;
    }
    try {
        const branch = await getBranch(branchId.value);
        branchCity.value = String(branch?.city ?? "").trim();
    } catch {
        branchCity.value = "";
    }
}

useOpsListSync({
    match: matchAssembleReady,
    onSync: () => {
        loadReadyOrders();
    },
});

onMounted(async () => {
    if (!auth.bootstrapped) {
        await auth.bootstrap();
    }
    await Promise.all([loadBranchCity(), loadCouriers(), loadReadyOrders()]);
});
</script>

<template>
    <div class="bo-page bo-page--wide bo-page--fill">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="min-w-0">
                <h1 class="text-xl font-semibold tracking-tight text-bo-fg lg:text-2xl">
                    Собрать маршрутный лист
                </h1>
                <p class="mt-0.5 text-sm text-bo-muted">
                    Готовые заказы на курьера. Точки на карте — клик выбирает заказ.
                </p>
            </div>
            <div class="flex flex-wrap gap-2">
                <UiButton class="!bg-white/10 !text-bo-fg lg:hidden" @click="openMapMobile">
                    Карта
                </UiButton>
                <UiButton class="!bg-white/10 !text-bo-fg" @click="goBack">К списку листов</UiButton>
            </div>
        </div>

        <MobileMasterDetail
            :detail-open="mobileMapOpen"
            back-label="К заказам"
            @back="closeMapMobile"
        >
            <template #master>
                <aside class="flex min-h-0 flex-1 flex-col border border-bo-border bg-bo-elevated">
                    <div class="border-b border-bo-border px-3 py-2.5 sm:px-4 sm:py-3">
                        <p class="text-sm font-medium text-bo-fg">
                            Заказы
                            <span class="text-bo-muted">· выбрано {{ selectedCount }}</span>
                        </p>
                    </div>

                    <div class="min-h-0 flex-1 space-y-2 overflow-y-auto px-3 pb-2">
                        <p v-if="loadApi.loading" class="px-1 py-4 text-sm text-bo-muted">
                            Загрузка…
                        </p>
                        <p
                            v-else-if="readyOrders.length === 0"
                            class="px-1 py-4 text-sm text-bo-muted"
                        >
                            Готовых заказов на курьера нет.
                        </p>
                        <label
                            v-for="order in readyOrders"
                            :key="String(order.id)"
                            class="flex min-h-11 cursor-pointer items-start gap-3 border px-3 py-2.5 text-sm transition-colors"
                            :class="
                                isSelected(order.id)
                                    ? 'border-bo-accent bg-bo-accent/10'
                                    : 'border-bo-border hover:bg-white/[0.04]'
                            "
                        >
                            <input
                                type="checkbox"
                                class="mt-1 accent-bo-accent"
                                :checked="isSelected(order.id)"
                                @change="toggleOrder(order.id)"
                            />
                            <span class="min-w-0">
                                <span class="font-medium text-bo-fg">
                                    {{ order.number || `Заказ #${order.id}` }}
                                </span>
                                <span class="mt-0.5 block text-bo-muted">
                                    {{ order.client?.name || "—" }}
                                    <template v-if="order.client?.phone">
                                        · {{ order.client.phone }}
                                    </template>
                                </span>
                                <span class="mt-0.5 block text-xs text-bo-muted">
                                    {{ formatAddress(order.delivery?.address) || "Адрес не указан" }}
                                </span>
                            </span>
                        </label>
                    </div>

                    <div class="space-y-3 border-t border-bo-border px-3 py-3 sm:px-4 sm:py-4">
                        <UiFormField label="Курьер" required>
                            <select
                                v-model="courierId"
                                class="mt-1 w-full border border-bo-border bg-bo-field px-4 py-2.5 text-base text-bo-fg focus:border-bo-accent focus:outline-none"
                            >
                                <option value="">Выбери курьера</option>
                                <option
                                    v-for="courier in couriers"
                                    :key="String(courier.id)"
                                    :value="String(courier.id)"
                                >
                                    {{ courier.name }}
                                </option>
                            </select>
                        </UiFormField>
                        <UiButton
                            class="w-full"
                            :disabled="actionApi.loading || selectedCount === 0 || !courierId"
                            @click="onSubmit"
                        >
                            Выпустить и назначить
                        </UiButton>
                    </div>
                </aside>
            </template>

            <template #detail>
                <div class="min-h-0 flex-1 overflow-hidden border border-bo-border bg-bo-field">
                    <RouteOrdersMap
                        :orders="mapOrders"
                        :selected-ids="selectedOrderIds"
                        :bias-city="branchCity"
                        @toggle="toggleOrder"
                    />
                </div>
            </template>
        </MobileMasterDetail>
    </div>
</template>
