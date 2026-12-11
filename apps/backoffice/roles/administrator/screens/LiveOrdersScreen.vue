<script setup>
import { computed, nextTick, onMounted, onUnmounted, reactive, ref, watch } from "vue";
import { useRoute, useRouter } from "vue-router";
import {
    acceptOrder,
    completePickup,
    getOrder,
    listOrders,
    verifyPreorder,
} from "../../../api/orders.js";
import { useApi } from "../../../shell/composables/useApi.js";
import { useOpsListSync } from "../../../shell/composables/useOpsListSync.js";
import { usePagedList } from "../../../shell/composables/usePagedList.js";
import { useToast } from "../../../shell/composables/useToast.js";
import { matchLiveOrders } from "../../../shell/realtime/opsListMatch.js";
import PeriodRangePicker from "../../../shell/components/PeriodRangePicker.vue";
import ShellIcon from "../../../shell/components/ShellIcon.vue";
import UiBadge from "../../../shell/components/ui/UiBadge.vue";
import UiButton from "../../../shell/components/ui/UiButton.vue";
import UiCard from "../../../shell/components/ui/UiCard.vue";
import UiConfirmDialog from "../../../shell/components/ui/UiConfirmDialog.vue";
import UiFormField from "../../../shell/components/ui/UiFormField.vue";
import UiModal from "../../../shell/components/ui/UiModal.vue";
import UiPagination from "../../../shell/components/ui/UiPagination.vue";
import UiTable from "../../../shell/components/ui/UiTable.vue";
import {
    ORDER_STATUSES,
    administratorCommands,
    deliveryMethodLabel,
    formatRubles,
    orderNumberOf,
    orderStatusLabel,
    orderStatusVariant,
    paymentStatusLabel,
    paymentStatusVariant,
    shortStage,
} from "../../../shell/domain/orderStage.js";
import SlaCountdownChip from "../../../shell/components/SlaCountdownChip.vue";
import { formatSlaRemaining, slaCountdownTone, SLA_TICK_MS } from "../../../shell/domain/slaClock.js";

const route = useRoute();
const router = useRouter();
const toast = useToast();
const listApi = useApi();
const actionApi = useApi();
const { page, perPage, total, items: rows, offset, resetPage, applyPayload } = usePagedList();

/** @typedef {'now'|'day'} ListMode */
/** @type {import('vue').Ref<ListMode>} */
const listMode = ref("now");
const LIST_MODE_CHIPS = [
    { value: "now", label: "Все" },
    { value: "day", label: "Текущие" },
];
const statusFilter = ref("");
const searchOpen = ref(false);
const searchInput = ref("");
const q = ref("");
/** @type {import('vue').Ref<HTMLElement | null>} */
const searchWrapRef = ref(null);
const period = reactive({ from: "", to: "" });
const isNowMode = computed(() => listMode.value === "now");
const TERMINAL_STATUSES = new Set(["delivered", "written_off", "cancelled"]);
/** @type {import('vue').Ref<Record<string, number>>} */
const statusCounts = ref({});
/** Тик для пересчёта «через N» у предзаказов. */
const nowTick = ref(Date.now());
/** @type {ReturnType<typeof setInterval> | null} */
let tickTimer = null;
/** @type {ReturnType<typeof setTimeout> | null} */
let searchTimer = null;
/** @type {ReturnType<typeof setTimeout> | null} */
let countsTimer = null;

/** Чипы статусов: «Все» + полный список этапов. */
const STATUS_CHIPS = [
    { value: "", label: "Все" },
    ...ORDER_STATUSES.map((status) => ({
        value: status,
        label: orderStatusLabel(status),
    })),
];

function statusFromQuery() {
    const raw = route.query.status;
    const value = Array.isArray(raw) ? raw[0] : raw;
    if (typeof value !== "string" || value === "") {
        return "";
    }
    return ORDER_STATUSES.includes(value) ? value : "";
}

const PICKUP_PAYMENT_OPTIONS = [
    { value: "cash", label: "Наличные" },
    { value: "card_courier", label: "Карта курьеру" },
    { value: "card_online", label: "Карта онлайн" },
];

/** @type {import('vue').Ref<'confirm'|'pickup'|null>} */
const pendingAction = ref(null);
/** @type {import('vue').Ref<number|string|null>} */
const pendingOrderId = ref(null);
/** @type {import('vue').Ref<string>} */
const pendingOrderStatus = ref("");
const pickupPaymentMethod = ref("cash");

const confirmDialogTitle = computed(() =>
    pendingOrderStatus.value === "preorder" ? "Верифицировать предзаказ?" : "Подтвердить заказ?",
);

const confirmDialogMessage = computed(() =>
    pendingOrderStatus.value === "preorder"
        ? "После звонка клиенту заказ станет подтверждённым предзаказом. На кухню он уйдёт автоматически по расписанию."
        : "Филиал уже на заказе. Появятся тикет в очереди и платёж в ожидании.",
);

const columns = [
    { key: "number", label: "Заказ", width: "132px" },
    { key: "order_sla", label: "Осталось", width: "110px" },
    { key: "status", label: "Этап", width: "148px" },
    { key: "next", label: "Дальше", truncate: true },
    { key: "client", label: "Клиент", truncate: true },
    { key: "delivery_method", label: "Тип", width: "52px", align: "center" },
    { key: "payment", label: "Платёж", width: "110px" },
    { key: "total", label: "Сумма", width: "88px", align: "right" },
    { key: "actions", label: "Действия", width: "168px" },
];

const allCount = computed(() => {
    const counts = statusCounts.value;
    return Object.values(counts).reduce((sum, value) => sum + Number(value || 0), 0);
});

/**
 * @param {string} value
 */
function chipCount(value) {
    if (value === "") {
        return allCount.value;
    }
    return Number(statusCounts.value[value] || 0);
}

function clientLine(order) {
    const name = String(order?.client?.name ?? "").trim();
    const phone = String(order?.client?.phone ?? "").trim();
    if (name && phone) {
        return `${name} · ${phone}`;
    }
    return name || phone || "—";
}

function deliveryIcon(method) {
    return method === "pickup" ? "pickup" : "delivery";
}

/**
 * Только подтверждение и выдача самовывоза — остальное на полной карточке.
 * @param {{ status?: string, delivery_method?: string }} row
 */
function quickActionsFor(row) {
    return administratorCommands({
        status: row.status,
        delivery: { method: row.delivery_method },
    }).filter((command) => command.id === "confirm" || command.id === "pickup");
}

/**
 * @param {number|null|undefined} baseSeconds
 * @param {number} anchorMs
 * @param {number} nowMs
 */
function liveOrderRemainingSeconds(baseSeconds, anchorMs, nowMs) {
    if (baseSeconds === null || baseSeconds === undefined) {
        return null;
    }
    const base = Number(baseSeconds);
    if (!Number.isFinite(base)) {
        return null;
    }
    const elapsed = Math.floor((nowMs - anchorMs) / 1000);
    return base - elapsed;
}

/**
 * @param {Record<string, unknown>} row
 * @param {number} nowMs
 */
function applyOrderSlaFields(row, nowMs) {
    const remaining = liveOrderRemainingSeconds(row.order_sla_base_seconds, row.order_sla_anchor, nowMs);
    if (remaining === null) {
        row.order_sla_text = "";
        row.order_sla_tone = "ok";
        row.order_sla_sort = null;
        return;
    }
    const overdue = remaining < 0;
    row.order_sla_text = formatSlaRemaining(remaining);
    row.order_sla_tone = slaCountdownTone(remaining, overdue);
    row.order_sla_sort = remaining;
}

/**
 * @param {Array<Record<string, unknown>>} list
 * @param {number} nowMs
 */
function sortRowsByOrderSla(list, nowMs) {
    for (const row of list) {
        applyOrderSlaFields(row, nowMs);
    }
    list.sort((a, b) => {
        const ra = a.order_sla_sort;
        const rb = b.order_sla_sort;
        if (ra == null && rb == null) {
            return 0;
        }
        if (ra == null) {
            return 1;
        }
        if (rb == null) {
            return -1;
        }
        return ra - rb;
    });
}

/**
 * @param {Record<string, unknown>} order
 */
function mapListRow(order) {
    const scheduledAt = order.scheduled_at ?? null;
    const sla = /** @type {{ order_remaining_seconds?: number|null }} */ (order.sla ?? {});
    const anchor = Date.now();
    const baseSeconds = sla.order_remaining_seconds ?? null;
    /** @type {Record<string, unknown>} */
    const row = {
        id: order.id,
        number: orderNumberOf(order),
        status: order.status,
        scheduled_at: scheduledAt,
        order_sla_anchor: anchor,
        order_sla_base_seconds: baseSeconds,
        order_sla_text: "",
        order_sla_tone: "ok",
        order_sla_sort: null,
        next: shortStage(order, nowTick.value),
        client: clientLine(order),
        delivery_method: order.delivery?.method ?? "",
        payment: order.payment?.status ?? "",
        total: formatRubles(order),
    };
    applyOrderSlaFields(row, anchor);
    return row;
}

function pad(n) {
    return String(n).padStart(2, "0");
}

function toDateInput(date) {
    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
}

async function toggleSearch() {
    searchOpen.value = !searchOpen.value;
    if (searchOpen.value) {
        await nextTick();
        const input = searchWrapRef.value?.querySelector("input");
        input?.focus();
    }
}

function listQuery() {
    if (isNowMode.value) {
        return {
            offset: offset.value,
            limit: perPage,
            status: statusFilter.value || undefined,
            scope: "open",
            q: q.value.trim() || undefined,
        };
    }
    return {
        offset: offset.value,
        limit: perPage,
        status: statusFilter.value || undefined,
        from: period.from || undefined,
        to: period.to || undefined,
        q: q.value.trim() || undefined,
    };
}

async function load() {
    try {
        const payload = await listApi.run(() => listOrders(listQuery()));
        const counts = payload?.status_counts;
        statusCounts.value = counts && typeof counts === "object" ? counts : {};
        applyPayload(payload, mapListRow);
        sortRowsByOrderSla(rows.value, nowTick.value);
    } catch (err) {
        toast.error(err instanceof Error ? err.message : "Не удалось загрузить заказы", { context: "orders" });
    }
}

/**
 * @param {string|null|undefined} status
 */
function matchesStatusFilter(status) {
    const value = String(status || "");
    if (isNowMode.value && TERMINAL_STATUSES.has(value)) {
        return false;
    }
    if (!statusFilter.value) {
        return true;
    }
    return value === statusFilter.value;
}

/**
 * @param {number|string} id
 */
function findRowIndex(id) {
    const target = Number(id);
    return rows.value.findIndex((row) => Number(row.id) === target);
}

/**
 * @param {Record<string, unknown>|null|undefined} payload
 * @returns {number[]}
 */
function collectSoftOrderIds(payload) {
    /** @type {Set<number>} */
    const ids = new Set();
    if (!payload || typeof payload !== "object") {
        return [];
    }
    const single = Number(payload.order_id);
    if (Number.isFinite(single) && single > 0) {
        ids.add(single);
    }
    const rootIds = Array.isArray(payload.order_ids) ? payload.order_ids : [];
    for (const raw of rootIds) {
        const id = Number(raw);
        if (Number.isFinite(id) && id > 0) {
            ids.add(id);
        }
    }
    const data = payload.data;
    if (data && typeof data === "object") {
        const nested = /** @type {Record<string, unknown>} */ (data).order_ids;
        if (Array.isArray(nested)) {
            for (const raw of nested) {
                const id = Number(raw);
                if (Number.isFinite(id) && id > 0) {
                    ids.add(id);
                }
            }
        }
    }
    return [...ids];
}

/**
 * In-place merge: сохраняем identity строк с тем же id.
 * @param {{ items?: unknown[], total?: number }|null|undefined} payload
 */
function mergeRowsFromList(payload) {
    const serverRows = (Array.isArray(payload?.items) ? payload.items : []).map((item) =>
        mapListRow(/** @type {Record<string, unknown>} */ (item)),
    );
    /** @type {Map<number, Record<string, unknown>>} */
    const oldById = new Map(
        rows.value.map((row) => [Number(row.id), /** @type {Record<string, unknown>} */ (row)]),
    );
    const merged = serverRows.map((fresh) => {
        const prev = oldById.get(Number(fresh.id));
        if (prev) {
            Object.assign(prev, fresh);
            return prev;
        }
        return fresh;
    });
    const sameRefs =
        merged.length === rows.value.length && merged.every((row, index) => row === rows.value[index]);
    sortRowsByOrderSla(merged, nowTick.value);
    if (!sameRefs) {
        rows.value = merged;
    } else {
        rows.value = [...merged];
    }
    total.value = Number(payload?.total ?? 0);
}

/**
 * @param {ReturnType<typeof mapListRow>} mapped
 * @param {string} [type]
 */
function applyMappedOrder(mapped, type = "") {
    const onPage = findRowIndex(mapped.id) >= 0;
    const inFilter = matchesStatusFilter(mapped.status);
    const searching = q.value.trim() !== "";

    if (onPage) {
        if (inFilter) {
            const idx = findRowIndex(mapped.id);
            Object.assign(rows.value[idx], mapped);
        } else {
            const idx = findRowIndex(mapped.id);
            if (idx >= 0) {
                rows.value.splice(idx, 1);
                total.value = Math.max(0, total.value - 1);
            }
        }
        sortRowsByOrderSla(rows.value, nowTick.value);
        return;
    }

    if (
        type === "order.placed" &&
        inFilter &&
        !searching &&
        page.value === 1 &&
        (statusFilter.value === "" || statusFilter.value === "new")
    ) {
        rows.value.unshift(mapped);
        if (rows.value.length > perPage) {
            rows.value.splice(perPage);
        }
        total.value += 1;
    }
    sortRowsByOrderSla(rows.value, nowTick.value);
}

/**
 * @param {number} orderId
 * @param {string} [type]
 */
async function patchOrderById(orderId, type = "") {
    try {
        const order = await getOrder(orderId);
        applyMappedOrder(mapListRow(order), type);
    } catch {
        /* точечный fail — без full replace */
    }
}

async function refreshCountsSilent() {
    try {
        const payload = await listOrders(listQuery());
        const counts = payload?.status_counts;
        statusCounts.value = counts && typeof counts === "object" ? counts : {};
    } catch {
        /* noop */
    }
}

function scheduleCountsRefresh() {
    if (countsTimer) {
        clearTimeout(countsTimer);
    }
    countsTimer = setTimeout(() => {
        countsTimer = null;
        void refreshCountsSilent();
    }, 400);
}

/**
 * Тихий listOrders без listApi.loading. applyRows → mergeById, не слепая замена.
 * @param {{ applyRows?: boolean }} [options]
 */
async function silentReload(options = {}) {
    const applyRows = options.applyRows !== false;
    try {
        const payload = await listOrders(listQuery());
        const counts = payload?.status_counts;
        statusCounts.value = counts && typeof counts === "object" ? counts : {};
        if (applyRows) {
            mergeRowsFromList(payload);
        }
    } catch {
        /* soft path — без toast-спама */
    }
}

/**
 * Soft path Echo: точечный upsert / merge без «Загрузка…».
 * @param {Record<string, unknown>|undefined} payload
 */
async function softSync(payload) {
    const type = String(payload?.type || "");
    const ids = collectSoftOrderIds(payload);

    if (ids.length === 0) {
        // sheet_taken и т.п. без id — редкий merge, не applyPayload.
        await silentReload({ applyRows: true });
        return;
    }

    await Promise.all(ids.map((id) => patchOrderById(id, type)));
    scheduleCountsRefresh();
}

function refreshSlaLabels() {
    const nowMs = Date.now();
    nowTick.value = nowMs;
    const nextRows = rows.value.map((row) => {
        const copy = { ...row };
        applyOrderSlaFields(copy, nowMs);
        copy.next = shortStage(
            {
                status: copy.status,
                scheduled_at: copy.scheduled_at,
                delivery: { method: copy.delivery_method },
            },
            nowMs,
        );
        return copy;
    });
    sortRowsByOrderSla(nextRows, nowMs);
    rows.value = nextRows;
}

function openFull(row) {
    router.push({ name: "administrator-order", params: { id: String(row.id) } });
}

function openCreate() {
    router.push({ name: "administrator-order-new" });
}

/**
 * @param {MouseEvent} event
 * @param {{ id: number|string, payment_method?: string, payment?: { method?: string } }} row
 * @param {'confirm'|'pickup'} actionId
 */
function askQuickAction(event, row, actionId) {
    event.stopPropagation();
    pendingOrderId.value = row.id;
    pendingOrderStatus.value = String(row.status ?? "");
    pendingAction.value = actionId;
    if (actionId === "pickup") {
        const current = String(row.payment_method ?? row.payment?.method ?? "cash");
        pickupPaymentMethod.value = PICKUP_PAYMENT_OPTIONS.some((option) => option.value === current)
            ? current
            : "cash";
    }
}

function closePending() {
    pendingAction.value = null;
    pendingOrderId.value = null;
    pendingOrderStatus.value = "";
}

async function submitConfirmPending() {
    const orderId = pendingOrderId.value;
    const status = pendingOrderStatus.value;
    closePending();
    if (!orderId) {
        return;
    }
    try {
        const run =
            status === "preorder"
                ? () => verifyPreorder(orderId)
                : () => acceptOrder(orderId);
        await actionApi.run(run);
        await patchOrderById(Number(orderId), "");
        scheduleCountsRefresh();
    } catch (err) {
        toast.error(err instanceof Error ? err.message : "Не удалось выполнить действие", {
            context: "orders",
        });
    }
}

async function submitPickupPending() {
    const orderId = pendingOrderId.value;
    if (!orderId) {
        return;
    }
    if (!pickupPaymentMethod.value) {
        toast.error("Выбери способ оплаты", { context: "orders" });
        return;
    }
    const method = pickupPaymentMethod.value;
    closePending();
    try {
        await actionApi.run(() =>
            completePickup(orderId, {
                payment_method: method,
            }),
        );
        await patchOrderById(Number(orderId), "");
        scheduleCountsRefresh();
    } catch (err) {
        toast.error(err instanceof Error ? err.message : "Не удалось выдать самовывоз", {
            context: "orders",
        });
    }
}

watch(listMode, () => {
    resetPage();
    load();
});
watch(statusFilter, () => {
    resetPage();
    load();
});
watch(page, load);
watch(
    () => [period.from, period.to],
    () => {
        if (isNowMode.value) {
            return;
        }
        resetPage();
        load();
    },
);
watch(searchInput, () => {
    if (searchTimer) {
        clearTimeout(searchTimer);
    }
    searchTimer = setTimeout(() => {
        q.value = searchInput.value.trim();
        resetPage();
        load();
    }, 300);
});
watch(
    () => route.query.status,
    () => {
        const next = statusFromQuery();
        if (statusFilter.value !== next) {
            statusFilter.value = next;
        }
    },
);
useOpsListSync({
    match: matchLiveOrders,
    onSync: (payload) => {
        void softSync(payload);
    },
});

onMounted(() => {
    const now = new Date();
    const today = new Date(now.getFullYear(), now.getMonth(), now.getDate());
    period.from = toDateInput(today);
    period.to = toDateInput(today);
    listMode.value = "now";
    const next = statusFromQuery();
    if (statusFilter.value !== next) {
        statusFilter.value = next;
    }
    tickTimer = setInterval(refreshSlaLabels, SLA_TICK_MS);
    void load();
});
onUnmounted(() => {
    if (tickTimer) {
        clearInterval(tickTimer);
        tickTimer = null;
    }
    if (searchTimer) {
        clearTimeout(searchTimer);
        searchTimer = null;
    }
    if (countsTimer) {
        clearTimeout(countsTimer);
        countsTimer = null;
    }
});
</script>

<template>
    <div class="bo-page space-y-4 lg:space-y-8">
        <UiCard title="Заказы">
            <template #actions>
                <UiButton @click="openCreate">+ Заказ</UiButton>
            </template>
            <div class="mb-3 flex min-w-0 flex-wrap items-center gap-2 lg:mb-4">
                <div class="bo-chip-scroll min-w-0">
                    <button
                        v-for="item in LIST_MODE_CHIPS"
                        :key="item.value"
                        type="button"
                        class="inline-flex h-11 items-center px-4 text-sm font-medium transition-colors duration-150"
                        :class="
                            listMode === item.value
                                ? 'bg-bo-accent text-white'
                                : 'bg-white/[0.04] text-bo-muted hover:bg-white/[0.08] hover:text-bo-fg'
                        "
                        @click="listMode = item.value"
                    >
                        {{ item.label }}
                    </button>
                </div>
                <div
                    v-if="!isNowMode"
                    class="min-w-0 w-full max-w-full sm:w-auto sm:min-w-[14rem] sm:max-w-sm"
                >
                    <PeriodRangePicker
                        v-model:from="period.from"
                        v-model:to="period.to"
                        empty-label="Период"
                    />
                </div>
                <div class="ml-auto flex shrink-0 items-center gap-1">
                    <div
                        ref="searchWrapRef"
                        class="overflow-hidden transition-[max-width,opacity] duration-200 ease-out"
                        :class="searchOpen ? 'max-w-[16rem] opacity-100' : 'max-w-0 opacity-0'"
                    >
                        <input
                            v-model="searchInput"
                            type="text"
                            class="h-11 min-w-[14rem] border border-bo-border bg-bo-field px-4 text-base text-bo-fg transition-colors placeholder:text-bo-muted/60 hover:border-bo-border-strong focus:border-bo-accent focus:outline-none"
                            placeholder="Номер заказа (ORD-…)"
                        />
                    </div>
                    <button
                        type="button"
                        class="inline-flex h-11 w-11 shrink-0 items-center justify-center border border-bo-border bg-bo-field text-bo-muted transition-colors hover:border-bo-border-strong hover:text-bo-fg"
                        :class="searchOpen || q ? 'border-bo-accent text-bo-accent' : ''"
                        :aria-expanded="searchOpen"
                        aria-label="Поиск по номеру заказа"
                        @click="toggleSearch"
                    >
                        <ShellIcon name="search" class="h-5 w-5" />
                    </button>
                </div>
            </div>

            <div class="bo-chip-scroll mb-4 lg:mb-6">
                <button
                    v-for="item in STATUS_CHIPS"
                    :key="item.value || 'all'"
                    type="button"
                    class="inline-flex h-11 items-center gap-2 px-4 text-sm font-medium transition-colors duration-150"
                    :class="
                        statusFilter === item.value
                            ? 'bg-bo-accent text-white'
                            : 'bg-white/[0.04] text-bo-muted hover:bg-white/[0.08] hover:text-bo-fg'
                    "
                    @click="statusFilter = item.value"
                >
                    <span>{{ item.label }}</span>
                    <span
                        class="min-w-[1.25rem] rounded-sm px-1.5 text-center text-xs font-semibold tabular-nums"
                        :class="
                            statusFilter === item.value
                                ? 'bg-white/20 text-white'
                                : 'bg-white/10 text-bo-fg'
                        "
                    >
                        {{ chipCount(item.value) }}
                    </span>
                </button>
            </div>

            <div class="overflow-hidden">
                <UiTable
                    :columns="columns"
                    :rows="rows"
                    :loading="listApi.loading"
                    empty-text="Заказов нет"
                    @row-click="openFull"
                >
                    <template #cell-order_sla="{ row }">
                        <SlaCountdownChip
                            v-if="row.order_sla_text"
                            :text="row.order_sla_text"
                            :tone="row.order_sla_tone || 'ok'"
                            title="Осталось по заказу"
                        />
                        <span v-else class="text-bo-muted">—</span>
                    </template>
                    <template #cell-status="{ value }">
                        <UiBadge
                            :variant="orderStatusVariant(value)"
                            :text="orderStatusLabel(value)"
                        />
                    </template>
                    <template #cell-delivery_method="{ value }">
                        <span
                            v-if="value"
                            class="inline-flex text-bo-muted"
                            :title="deliveryMethodLabel(value)"
                        >
                            <ShellIcon :name="deliveryIcon(value)" class="h-5 w-5" />
                        </span>
                        <span v-else class="text-bo-muted">—</span>
                    </template>
                    <template #cell-payment="{ value }">
                        <UiBadge
                            v-if="value"
                            :variant="paymentStatusVariant(value)"
                            :text="paymentStatusLabel(value)"
                        />
                        <span v-else class="text-bo-muted">—</span>
                    </template>
                    <template #cell-actions="{ row }">
                        <div class="flex min-h-9 flex-wrap items-center gap-2">
                            <UiButton
                                v-for="command in quickActionsFor(row)"
                                :key="command.id"
                                class="!h-9 !px-3 !text-xs"
                                :disabled="actionApi.loading"
                                @click="askQuickAction($event, row, command.id)"
                            >
                                {{ command.label }}
                            </UiButton>
                            <span
                                v-if="quickActionsFor(row).length === 0"
                                class="text-bo-muted"
                            >—</span>
                        </div>
                    </template>
                </UiTable>
            </div>

            <div class="mt-4 lg:mt-6">
                <UiPagination
                    :page="page"
                    :per-page="perPage"
                    :total="total"
                    @update:page="page = $event"
                />
            </div>
        </UiCard>

        <UiConfirmDialog
            :open="pendingAction === 'confirm'"
            :title="confirmDialogTitle"
            :message="confirmDialogMessage"
            @confirm="submitConfirmPending"
            @cancel="closePending"
        />

        <UiModal
            :open="pendingAction === 'pickup'"
            title="Способ оплаты"
            @close="closePending"
        >
            <p class="mb-3 text-sm text-bo-muted">
                Заказ станет выданным, платёж — оплаченным. В маршрутный лист он не попадёт.
            </p>
            <UiFormField label="Факт оплаты" required>
                <select
                    v-model="pickupPaymentMethod"
                    class="mt-1 h-11 w-full border border-bo-border bg-bo-field px-4 text-sm focus:border-bo-accent focus:outline-none"
                >
                    <option
                        v-for="option in PICKUP_PAYMENT_OPTIONS"
                        :key="option.value"
                        :value="option.value"
                    >
                        {{ option.label }}
                    </option>
                </select>
            </UiFormField>
            <template #footer>
                <UiButton class="!h-11 !bg-white/10 !text-bo-fg" @click="closePending">
                    Закрыть
                </UiButton>
                <UiButton
                    class="!h-11 !bg-emerald-600"
                    :disabled="actionApi.loading"
                    @click="submitPickupPending"
                >
                    Выдать
                </UiButton>
            </template>
        </UiModal>
    </div>
</template>
