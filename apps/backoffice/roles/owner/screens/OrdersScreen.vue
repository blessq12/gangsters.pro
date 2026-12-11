<script setup>
import { computed, nextTick, onMounted, onUnmounted, reactive, ref, watch } from "vue";
import { useRoute, useRouter } from "vue-router";
import { getOrder, listOrders, ownerForceCloseOrders } from "../../../api/orders.js";
import { useApi } from "../../../shell/composables/useApi.js";
import { useBranchChoice } from "../../../shell/composables/useBranchChoice.js";
import { useOpsListSync } from "../../../shell/composables/useOpsListSync.js";
import { usePagedList } from "../../../shell/composables/usePagedList.js";
import { useToast } from "../../../shell/composables/useToast.js";
import { matchLiveOrders } from "../../../shell/realtime/opsListMatch.js";
import OrderQuickPreview from "../../../shell/components/order/OrderQuickPreview.vue";
import PeriodRangePicker from "../../../shell/components/PeriodRangePicker.vue";
import ShellIcon from "../../../shell/components/ShellIcon.vue";
import SlaCountdownChip from "../../../shell/components/SlaCountdownChip.vue";
import UiBadge from "../../../shell/components/ui/UiBadge.vue";
import UiButton from "../../../shell/components/ui/UiButton.vue";
import UiCard from "../../../shell/components/ui/UiCard.vue";
import UiFormField from "../../../shell/components/ui/UiFormField.vue";
import UiModal from "../../../shell/components/ui/UiModal.vue";
import UiPagination from "../../../shell/components/ui/UiPagination.vue";
import UiTable from "../../../shell/components/ui/UiTable.vue";
import {
    ORDER_STATUSES,
    deliveryMethodLabel,
    formatRubles,
    orderNumberOf,
    orderStatusLabel,
    orderStatusVariant,
    paymentStatusLabel,
    paymentStatusVariant,
    shortStage,
} from "../../../shell/domain/orderStage.js";
import { formatSlaRemaining, slaCountdownTone, SLA_TICK_MS } from "../../../shell/domain/slaClock.js";

defineProps({
    /** Без внешней рамки страницы — для хаба «Заказы». */
    embedded: { type: Boolean, default: false },
});

const route = useRoute();
const router = useRouter();
const toast = useToast();
const listApi = useApi();
const actionApi = useApi();
const { page, perPage, total, items: rows, offset, resetPage, applyPayload } = usePagedList();
const { branches, load: loadBranches, branchLabel, labelOf } = useBranchChoice();

/** @typedef {'now'|'day'} ListMode */
/** @type {import('vue').Ref<ListMode>} */
const listMode = ref("now");
const LIST_MODE_CHIPS = [
    { value: "now", label: "Все" },
    { value: "day", label: "Текущие" },
];
const statusFilter = ref("");
const branchFilter = ref("");
const methodFilter = ref("");
const searchOpen = ref(false);
const searchInput = ref("");
const q = ref("");
/** @type {import('vue').Ref<HTMLElement | null>} */
const searchWrapRef = ref(null);
const period = reactive({ from: "", to: "" });
const isNowMode = computed(() => listMode.value === "now");
const TERMINAL_STATUSES = new Set(["delivered", "written_off", "cancelled"]);
const FORCE_CLOSE_STATUSES = new Set(["new", "confirmed"]);
/** @type {import('vue').Ref<Record<string, number>>} */
const statusCounts = ref({});
const nowTick = ref(Date.now());
/** @type {ReturnType<typeof setInterval> | null} */
let tickTimer = null;
/** @type {ReturnType<typeof setTimeout> | null} */
let searchTimer = null;
/** @type {ReturnType<typeof setTimeout> | null} */
let countsTimer = null;

/** @type {import('vue').Ref<Set<number>>} */
const selectedIds = ref(new Set());
const forceOpen = ref(false);
/** @type {import('vue').Ref<'delivered'|'cancelled'>} */
const forceOutcome = ref("cancelled");
const forceReason = ref("");

const previewOpen = ref(false);
const previewOrderId = ref(/** @type {number|string|null} */ (null));

const STATUS_CHIPS = [
    { value: "", label: "Все" },
    ...ORDER_STATUSES.map((status) => ({
        value: status,
        label: orderStatusLabel(status),
    })),
];

const columns = [
    { key: "select", label: "", width: "44px" },
    { key: "number", label: "Заказ", width: "132px" },
    { key: "order_sla", label: "Осталось", width: "110px" },
    { key: "status", label: "Этап", width: "148px" },
    { key: "next", label: "Дальше", truncate: true },
    { key: "client", label: "Клиент", truncate: true },
    { key: "branch", label: "Филиал", width: "120px", truncate: true },
    { key: "delivery_method", label: "Тип", width: "52px", align: "center" },
    { key: "payment", label: "Платёж", width: "110px" },
    { key: "total", label: "Сумма", width: "88px", align: "right" },
];

const allCount = computed(() =>
    Object.values(statusCounts.value).reduce((sum, value) => sum + Number(value || 0), 0),
);

const selectedCount = computed(() => selectedIds.value.size);

const selectedForceableCount = computed(() => {
    let n = 0;
    for (const row of rows.value) {
        if (selectedIds.value.has(Number(row.id)) && FORCE_CLOSE_STATUSES.has(String(row.status))) {
            n += 1;
        }
    }
    return n;
});

function chipCount(value) {
    if (value === "") {
        return allCount.value;
    }
    return Number(statusCounts.value[value] || 0);
}

function statusFromQuery() {
    const raw = route.query.status;
    const value = Array.isArray(raw) ? raw[0] : raw;
    if (typeof value !== "string" || value === "") {
        return "";
    }
    return ORDER_STATUSES.includes(value) ? value : "";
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

function pad(n) {
    return String(n).padStart(2, "0");
}

function toDateInput(date) {
    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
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
    return base - Math.floor((nowMs - anchorMs) / 1000);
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
    row.order_sla_text = formatSlaRemaining(remaining);
    row.order_sla_tone = slaCountdownTone(remaining, remaining < 0);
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
    const sla = /** @type {{ order_remaining_seconds?: number|null }} */ (order.sla ?? {});
    const anchor = Date.now();
    /** @type {Record<string, unknown>} */
    const row = {
        id: order.id,
        number: orderNumberOf(order),
        status: order.status,
        scheduled_at: order.scheduled_at ?? null,
        order_sla_anchor: anchor,
        order_sla_base_seconds: sla.order_remaining_seconds ?? null,
        order_sla_text: "",
        order_sla_tone: "ok",
        order_sla_sort: null,
        next: shortStage(order, nowTick.value),
        client: clientLine(order),
        branch: labelOf(order.branch_id),
        delivery_method: order.delivery?.method ?? "",
        payment: order.payment?.status ?? "",
        total: formatRubles(order),
    };
    applyOrderSlaFields(row, anchor);
    return row;
}

function listQuery() {
    const base = {
        offset: offset.value,
        limit: perPage,
        status: statusFilter.value || undefined,
        q: q.value.trim() || undefined,
        branch_id: branchFilter.value || undefined,
        delivery_method: methodFilter.value || undefined,
    };
    if (isNowMode.value) {
        return { ...base, scope: "open" };
    }
    return {
        ...base,
        from: period.from || undefined,
        to: period.to || undefined,
    };
}

async function load() {
    try {
        const payload = await listApi.run(() => listOrders(listQuery()));
        const counts = payload?.status_counts;
        statusCounts.value = counts && typeof counts === "object" ? counts : {};
        applyPayload(payload, mapListRow);
        sortRowsByOrderSla(rows.value, nowTick.value);
        pruneSelection();
    } catch (err) {
        toast.error(err instanceof Error ? err.message : "Не удалось загрузить заказы");
    }
}

function pruneSelection() {
    const next = new Set();
    for (const row of rows.value) {
        const id = Number(row.id);
        if (selectedIds.value.has(id)) {
            next.add(id);
        }
    }
    selectedIds.value = next;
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

function findRowIndex(id) {
    const target = Number(id);
    return rows.value.findIndex((row) => Number(row.id) === target);
}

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

function mergeRowsFromList(payload) {
    const serverRows = (Array.isArray(payload?.items) ? payload.items : []).map((item) =>
        mapListRow(/** @type {Record<string, unknown>} */ (item)),
    );
    const oldById = new Map(rows.value.map((row) => [Number(row.id), row]));
    const merged = serverRows.map((fresh) => {
        const prev = oldById.get(Number(fresh.id));
        if (prev) {
            Object.assign(prev, fresh);
            return prev;
        }
        return fresh;
    });
    sortRowsByOrderSla(merged, nowTick.value);
    rows.value = merged;
    total.value = Number(payload?.total ?? 0);
    pruneSelection();
}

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
                selectedIds.value.delete(Number(mapped.id));
                selectedIds.value = new Set(selectedIds.value);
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

async function patchOrderById(orderId, type = "") {
    try {
        const order = await getOrder(orderId);
        applyMappedOrder(mapListRow(order), type);
    } catch {
        /* soft */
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
        /* soft */
    }
}

async function softSync(payload) {
    const type = String(payload?.type || "");
    const ids = collectSoftOrderIds(payload);
    if (ids.length === 0) {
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

async function toggleSearch() {
    searchOpen.value = !searchOpen.value;
    if (searchOpen.value) {
        await nextTick();
        searchWrapRef.value?.querySelector("input")?.focus();
    }
}

function isSelected(row) {
    return selectedIds.value.has(Number(row.id));
}

function toggleSelect(row, event) {
    event?.stopPropagation?.();
    const id = Number(row.id);
    const next = new Set(selectedIds.value);
    if (next.has(id)) {
        next.delete(id);
    } else {
        next.add(id);
    }
    selectedIds.value = next;
}

function openForceClose(outcome) {
    if (selectedForceableCount.value < 1) {
        toast.error("Выбери заказы в статусе «Новый» или «Подтверждён»");
        return;
    }
    forceOutcome.value = outcome;
    forceReason.value = "";
    forceOpen.value = true;
}

function closeForce() {
    forceOpen.value = false;
    forceReason.value = "";
}

async function submitForceClose() {
    const reason = forceReason.value.trim();
    if (!reason) {
        toast.error("Укажи причину");
        return;
    }
    const ids = rows.value
        .filter(
            (row) =>
                selectedIds.value.has(Number(row.id)) && FORCE_CLOSE_STATUSES.has(String(row.status)),
        )
        .map((row) => Number(row.id));
    if (ids.length < 1) {
        closeForce();
        return;
    }
    try {
        const result = await actionApi.run(() =>
            ownerForceCloseOrders({
                order_ids: ids,
                outcome: forceOutcome.value,
                reason,
            }),
        );
        closeForce();
        selectedIds.value = new Set();
        const closed = Number(result?.closed_count ?? 0);
        const skipped = Number(result?.skipped_count ?? 0);
        toast.success(`Закрыто: ${closed}${skipped ? `, пропущено: ${skipped}` : ""}`);
        await load();
    } catch (err) {
        toast.error(err instanceof Error ? err.message : "Не удалось закрыть заказы");
    }
}

function openPreview(row) {
    previewOrderId.value = row.id;
    previewOpen.value = true;
}

function closePreview() {
    previewOpen.value = false;
    previewOrderId.value = null;
}

function openFull(orderId) {
    closePreview();
    router.push({ name: "owner-order", params: { id: String(orderId) } });
}

watch(listMode, () => {
    resetPage();
    load();
});
watch(statusFilter, () => {
    resetPage();
    load();
});
watch([branchFilter, methodFilter], () => {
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

onMounted(async () => {
    const now = new Date();
    const today = new Date(now.getFullYear(), now.getMonth(), now.getDate());
    period.from = toDateInput(today);
    period.to = toDateInput(today);
    listMode.value = "now";
    const next = statusFromQuery();
    if (statusFilter.value !== next) {
        statusFilter.value = next;
    }
    await loadBranches();
    tickTimer = setInterval(refreshSlaLabels, SLA_TICK_MS);
    await load();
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
    <div
        :class="
            embedded
                ? 'space-y-4 lg:space-y-8'
                : 'mx-auto w-full max-w-7xl space-y-4 px-4 py-6 sm:px-6 lg:space-y-8 lg:px-10 lg:py-10'
        "
    >
        <UiCard :title="embedded ? '' : 'Заказы'">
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
                <div class="ml-auto flex shrink-0 flex-wrap items-center gap-2">
                    <select
                        v-model="branchFilter"
                        class="h-11 max-w-[10rem] border border-bo-border bg-bo-field px-3 text-sm text-bo-fg"
                    >
                        <option value="">Все филиалы</option>
                        <option
                            v-for="branch in branches"
                            :key="branch.id"
                            :value="String(branch.id)"
                        >
                            {{ branchLabel(branch) }}
                        </option>
                    </select>
                    <select
                        v-model="methodFilter"
                        class="h-11 max-w-[9rem] border border-bo-border bg-bo-field px-3 text-sm text-bo-fg"
                    >
                        <option value="">Любое получение</option>
                        <option value="pickup">Самовывоз</option>
                        <option value="courier">Курьер</option>
                    </select>
                    <div
                        ref="searchWrapRef"
                        class="overflow-hidden transition-[max-width,opacity] duration-200 ease-out"
                        :class="searchOpen ? 'max-w-[16rem] opacity-100' : 'max-w-0 opacity-0'"
                    >
                        <input
                            v-model="searchInput"
                            type="text"
                            class="h-11 min-w-[14rem] border border-bo-border bg-bo-field px-4 text-base text-bo-fg transition-colors placeholder:text-bo-muted/60 hover:border-bo-border-strong focus:border-bo-accent focus:outline-none"
                            placeholder="ORD / телефон / имя"
                        />
                    </div>
                    <button
                        type="button"
                        class="inline-flex h-11 w-11 shrink-0 items-center justify-center border border-bo-border bg-bo-field text-bo-muted transition-colors hover:border-bo-border-strong hover:text-bo-fg"
                        :class="searchOpen || q ? 'border-bo-accent text-bo-accent' : ''"
                        :aria-expanded="searchOpen"
                        aria-label="Поиск"
                        @click="toggleSearch"
                    >
                        <ShellIcon name="search" class="h-5 w-5" />
                    </button>
                </div>
            </div>

            <div
                v-if="selectedCount > 0"
                class="mb-3 flex flex-wrap items-center gap-2 rounded-sm border border-bo-border bg-white/[0.03] px-3 py-2"
            >
                <span class="text-sm text-bo-muted">
                    Выбрано: {{ selectedCount }} (force-close: {{ selectedForceableCount }})
                </span>
                <UiButton
                    class="!h-9"
                    :disabled="selectedForceableCount < 1 || actionApi.loading"
                    @click="openForceClose('cancelled')"
                >
                    Отменить
                </UiButton>
                <UiButton
                    class="!h-9"
                    :disabled="selectedForceableCount < 1 || actionApi.loading"
                    @click="openForceClose('delivered')"
                >
                    Выдать
                </UiButton>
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
                    @row-click="openPreview"
                >
                    <template #cell-select="{ row }">
                        <input
                            type="checkbox"
                            class="h-4 w-4 accent-[var(--bo-accent,#c62424)]"
                            :checked="isSelected(row)"
                            @click="toggleSelect(row, $event)"
                        />
                    </template>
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
                </UiTable>
            </div>
            <div class="mt-6">
                <UiPagination
                    :page="page"
                    :per-page="perPage"
                    :total="total"
                    @update:page="page = $event"
                />
            </div>
        </UiCard>

        <OrderQuickPreview
            :open="previewOpen"
            :order-id="previewOrderId"
            @close="closePreview"
            @open-full="openFull"
        />

        <UiModal
            :open="forceOpen"
            :title="forceOutcome === 'delivered' ? 'Выдать выбранные?' : 'Отменить выбранные?'"
            @close="closeForce"
        >
            <p class="mb-3 text-sm text-bo-muted">
                Только new/confirmed без kitchen ticket. Будет записана причина.
            </p>
            <UiFormField label="Причина">
                <textarea
                    v-model="forceReason"
                    rows="3"
                    class="w-full border border-bo-border bg-bo-field px-3 py-2 text-sm text-bo-fg"
                    placeholder="Миграционный leftover / cleanup…"
                />
            </UiFormField>
            <div class="mt-4 flex flex-wrap justify-end gap-2">
                <UiButton class="!bg-white/10 !text-bo-fg" @click="closeForce">Отмена</UiButton>
                <UiButton :disabled="actionApi.loading" @click="submitForceClose">
                    Подтвердить
                </UiButton>
            </div>
        </UiModal>
    </div>
</template>
