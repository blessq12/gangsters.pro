<script setup>
import { computed, onMounted, ref, watch } from "vue";
import { storeToRefs } from "pinia";
import { useRouter } from "vue-router";
import { listOrders } from "../../../api/orders.js";
import { getTicket, markTicketLinePacked } from "../../../api/production.js";
import OrderPackChecklist from "../components/order/OrderPackChecklist.vue";
import { useApi } from "../../../shell/composables/useApi.js";
import { useOpsListSync } from "../../../shell/composables/useOpsListSync.js";
import { usePagedList } from "../../../shell/composables/usePagedList.js";
import { useToast } from "../../../shell/composables/useToast.js";
import { matchPacking } from "../../../shell/realtime/opsListMatch.js";
import MobileMasterDetail from "../../../shell/components/layout/MobileMasterDetail.vue";
import UiBadge from "../../../shell/components/ui/UiBadge.vue";
import UiButton from "../../../shell/components/ui/UiButton.vue";
import UiPagination from "../../../shell/components/ui/UiPagination.vue";
import {
    deliveryMethodLabel,
    orderNumberOf,
    orderStatusLabel,
    orderStatusVariant,
} from "../../../shell/domain/orderStage.js";
import { useAuthStore } from "../../../shell/store/authStore.js";

const router = useRouter();
const toast = useToast();
const auth = useAuthStore();
const { employee } = storeToRefs(auth);
const listApi = useApi();
const detailApi = useApi();
const actionApi = useApi();
const { page, perPage, total, items: rows, offset, resetPage, applyPayload } = usePagedList();

const selectedOrderId = ref(/** @type {number|null} */ (null));
const ticket = ref(/** @type {Record<string, unknown>|null} */ (null));
/** Mobile: детали поверх списка после выбора. */
const mobileDetailOpen = ref(false);
/** orderId → { packed, total } */
const progressByOrder = ref(/** @type {Record<number, { packed: number, total: number }>} */ ({}));

const branchId = computed(() => {
    const id = Number(employee.value?.branch_id);
    return Number.isFinite(id) && id > 0 ? id : null;
});

const selectedOrder = computed(
    () => rows.value.find((row) => Number(row.id) === Number(selectedOrderId.value)) ?? null,
);

/**
 * @param {Record<string, unknown>|null|undefined} ticketRow
 */
function progressOf(ticketRow) {
    const lines = Array.isArray(ticketRow?.lines) ? ticketRow.lines : [];
    const active = lines.filter((line) => String(line?.status) !== "cancelled");
    const packed = active.filter((line) => Boolean(line?.packed_by)).length;
    return { packed, total: active.length };
}

async function load() {
    if (!branchId.value) {
        applyPayload({ items: [], total: 0 });
        return;
    }
    try {
        const payload = await listApi.run(() =>
            listOrders({
                offset: offset.value,
                limit: perPage,
                status: "ready",
                branch_id: branchId.value,
            }),
        );
        applyPayload(payload);
        await prefetchProgress(Array.isArray(payload?.items) ? payload.items : []);
    } catch (err) {
        toast.error(err instanceof Error ? err.message : "Не удалось загрузить сборку", { context: "packing" });
    }
}

/**
 * @param {Array<Record<string, unknown>>} orders
 */
async function prefetchProgress(orders) {
    /** @type {Record<number, { packed: number, total: number }>} */
    const next = { ...progressByOrder.value };
    await Promise.all(
        orders.slice(0, 20).map(async (order) => {
            const id = Number(order.id);
            if (!Number.isFinite(id) || id < 1) {
                return;
            }
            try {
                const t = await getTicket(id);
                next[id] = progressOf(t);
            } catch {
                next[id] = { packed: 0, total: 0 };
            }
        }),
    );
    progressByOrder.value = next;
}

/**
 * @param {Record<string, unknown>} order
 */
async function openOrder(order) {
    const id = Number(order.id);
    if (!Number.isFinite(id) || id < 1) {
        return;
    }
    selectedOrderId.value = id;
    mobileDetailOpen.value = true;
    ticket.value = null;
    try {
        ticket.value = await detailApi.run(() => getTicket(id));
        progressByOrder.value = {
            ...progressByOrder.value,
            [id]: progressOf(ticket.value),
        };
    } catch (err) {
        toast.error(err instanceof Error ? err.message : "Не удалось загрузить тикет", { context: "packing" });
        selectedOrderId.value = null;
        mobileDetailOpen.value = false;
    }
}

function closeDetail() {
    selectedOrderId.value = null;
    ticket.value = null;
    mobileDetailOpen.value = false;
}

function backToListMobile() {
    mobileDetailOpen.value = false;
}

/**
 * @param {Record<string, unknown>} line
 */
async function onPack(line) {
    if (!selectedOrderId.value || !line?.id) {
        return;
    }
    try {
        ticket.value = await actionApi.run(() =>
            markTicketLinePacked(selectedOrderId.value, line.id),
        );
        progressByOrder.value = {
            ...progressByOrder.value,
            [selectedOrderId.value]: progressOf(ticket.value),
        };
        const progress = progressOf(ticket.value);
        if (progress.total > 0 && progress.packed >= progress.total) {
            closeDetail();
            await load();
        }
    } catch (err) {
        toast.error(err instanceof Error ? err.message : "Не удалось отметить сборку", { context: "packing" });
    }
}

/**
 * @param {number} orderId
 */
function progressLabel(orderId) {
    const progress = progressByOrder.value[orderId];
    if (!progress || progress.total < 1) {
        return "—";
    }
    return `${progress.packed}/${progress.total}`;
}

const selectedProgress = computed(() => {
    if (!selectedOrderId.value) {
        return null;
    }
    if (ticket.value) {
        return progressOf(ticket.value);
    }
    return progressByOrder.value[selectedOrderId.value] ?? null;
});

const selectedProgressHint = computed(() => {
    const progress = selectedProgress.value;
    if (!progress || progress.total < 1) {
        return "";
    }
    return `На месте: ${progress.packed} / ${progress.total} · кухня после готово, комплектные сразу`;
});

function goWorkspace(orderId) {
    router.push({ name: "administrator-order", params: { id: String(orderId) } });
}

watch([page], () => {
    load();
});

useOpsListSync({
    match: matchPacking,
    onSync: () => {
        load();
    },
});

onMounted(() => {
    resetPage();
    load();
});
</script>

<template>
    <div class="bo-page bo-page--fill">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <h1 class="text-xl font-semibold tracking-tight text-bo-fg lg:text-2xl">Сборка</h1>
                <p class="mt-0.5 text-sm text-bo-muted">
                    Ready: кухня done→pack, комплектные сразу на сборке.
                </p>
            </div>
            <UiButton class="!bg-white/10 !text-bo-fg" :disabled="listApi.loading" @click="load">
                Обновить
            </UiButton>
        </div>

        <p v-if="!branchId" class="text-sm text-amber-300">Нет филиала у сотрудника.</p>

        <MobileMasterDetail
            v-else
            :detail-open="mobileDetailOpen"
            :show-back-bar="false"
            @back="backToListMobile"
        >
            <template #master>
                <aside class="flex min-h-0 flex-1 flex-col border border-bo-border bg-bo-elevated">
                    <div class="border-b border-bo-border px-3 py-2.5 sm:px-4 sm:py-3">
                        <p class="text-sm font-medium text-bo-fg">Ready-заказы</p>
                    </div>

                    <div class="min-h-0 flex-1 overflow-y-auto">
                        <p
                            v-if="listApi.loading && rows.length === 0"
                            class="px-4 py-6 text-sm text-bo-muted"
                        >
                            Загрузка…
                        </p>
                        <p
                            v-else-if="!listApi.loading && rows.length === 0"
                            class="px-4 py-8 text-center text-sm text-bo-muted"
                        >
                            Нет заказов в статусе «готов». Когда кухня закроет тикет — они появятся
                            здесь.
                        </p>
                        <ul v-else class="divide-y divide-bo-border">
                            <li
                                v-for="order in rows"
                                :key="order.id"
                                class="flex min-h-11 cursor-pointer items-center justify-between gap-3 px-3 py-3 transition-colors hover:bg-white/[0.04] sm:px-4"
                                :class="
                                    Number(selectedOrderId) === Number(order.id)
                                        ? 'border-l-2 border-l-bo-accent bg-bo-accent/10'
                                        : 'border-l-2 border-l-transparent'
                                "
                                @click="openOrder(order)"
                            >
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="font-medium text-bo-fg">{{
                                            orderNumberOf(order)
                                        }}</span>
                                        <UiBadge
                                            :variant="orderStatusVariant(order.status)"
                                            :text="orderStatusLabel(order.status)"
                                        />
                                    </div>
                                    <p class="mt-1 truncate text-xs text-bo-muted">
                                        {{
                                            deliveryMethodLabel(
                                                order.delivery?.method || order.delivery_method,
                                            )
                                        }}
                                        ·
                                        {{ order.client?.name || "Клиент" }}
                                    </p>
                                </div>
                                <div class="shrink-0 text-right text-sm">
                                    <p class="text-bo-fg">{{ progressLabel(Number(order.id)) }}</p>
                                    <p class="text-xs text-bo-muted">собрано</p>
                                </div>
                            </li>
                        </ul>
                    </div>

                    <div v-if="total > perPage" class="border-t border-bo-border px-3 py-3">
                        <UiPagination
                            :page="page"
                            :per-page="perPage"
                            :total="total"
                            @update:page="page = $event"
                        />
                    </div>
                </aside>
            </template>

            <template #detail>
                <section class="flex min-h-0 flex-1 flex-col border border-bo-border bg-bo-elevated">
                    <div class="shrink-0 border-b border-bo-border px-3 py-2.5 sm:px-4">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div class="min-w-0">
                                <p class="truncate text-sm font-medium text-bo-fg">
                                    <template v-if="selectedOrder">{{
                                        orderNumberOf(selectedOrder)
                                    }}</template>
                                    <template v-else>Деталь сборки</template>
                                </p>
                                <p
                                    v-if="selectedOrder"
                                    class="mt-0.5 truncate text-xs text-bo-muted"
                                >
                                    {{
                                        deliveryMethodLabel(
                                            selectedOrder.delivery?.method ||
                                                selectedOrder.delivery_method,
                                        )
                                    }}
                                    ·
                                    {{ selectedOrder.client?.name || "Клиент" }}
                                </p>
                            </div>
                            <div class="flex flex-wrap gap-2">
                                <UiButton
                                    class="!h-11 !bg-white/10 !px-3 !text-sm !text-bo-fg lg:hidden"
                                    @click="backToListMobile"
                                >
                                    К списку
                                </UiButton>
                                <UiButton
                                    v-if="selectedOrderId"
                                    class="!h-11 !bg-white/10 !px-3 !text-sm !text-bo-fg lg:!h-8 lg:!px-2.5 lg:!text-xs"
                                    @click="goWorkspace(selectedOrderId)"
                                >
                                    Карточка
                                </UiButton>
                            </div>
                        </div>
                        <p
                            v-if="selectedOrderId && selectedProgressHint"
                            class="mt-1.5 text-xs text-bo-muted"
                        >
                            {{ selectedProgressHint }}
                        </p>
                    </div>

                    <div class="min-h-0 flex-1 overflow-y-auto">
                        <template v-if="!selectedOrderId">
                            <p class="px-3 py-10 text-center text-sm text-bo-muted">
                                Выбери заказ слева — здесь чеклист сборки.
                            </p>
                        </template>
                        <OrderPackChecklist
                            v-else
                            :lines="ticket?.lines ?? []"
                            :loading="detailApi.loading"
                            :action-loading="actionApi.loading"
                            :active="true"
                            :dropdown="false"
                            :hide-progress="true"
                            @pack="onPack"
                        />
                    </div>
                </section>
            </template>
        </MobileMasterDetail>
    </div>
</template>
