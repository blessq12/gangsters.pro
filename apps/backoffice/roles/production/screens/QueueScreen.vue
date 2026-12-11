<script setup>
import { computed, onMounted, onUnmounted, ref, watch } from "vue";
import { useRouter } from "vue-router";
import { storeToRefs } from "pinia";
import { getQueue, markTicketLineDone, startTicketLine } from "../../../api/production.js";
import { useApi } from "../../../shell/composables/useApi.js";
import { useOpsListSync } from "../../../shell/composables/useOpsListSync.js";
import { usePagedList } from "../../../shell/composables/usePagedList.js";
import { useToast } from "../../../shell/composables/useToast.js";
import { matchQueue } from "../../../shell/realtime/opsListMatch.js";
import { useAuthStore } from "../../../shell/store/authStore.js";
import UiBadge from "../../../shell/components/ui/UiBadge.vue";
import UiButton from "../../../shell/components/ui/UiButton.vue";
import UiCard from "../../../shell/components/ui/UiCard.vue";
import UiPagination from "../../../shell/components/ui/UiPagination.vue";
import UiTable from "../../../shell/components/ui/UiTable.vue";
import { formatTicketLinesPreview } from "../../../shell/domain/groupTicketLinesBySet.js";
import {
    orderStatusLabel,
    orderStatusVariant,
    ticketHint,
    ticketStatusLabel,
    ticketStatusVariant,
} from "../../../shell/domain/orderStage.js";
import SlaCountdownChip from "../../../shell/components/SlaCountdownChip.vue";
import { formatSlaRemaining, slaCountdownTone, SLA_TICK_MS } from "../../../shell/domain/slaClock.js";

const router = useRouter();
const toast = useToast();
const auth = useAuthStore();
const { employee } = storeToRefs(auth);
const listApi = useApi();
const actionApi = useApi();

const { page, perPage, total, items: rows, offset, applyPayload, clearItems } = usePagedList();

/** @type {import('vue').Ref<"orders"|"hot"|"cold">} */
const tab = ref("orders");

const tabs = [
    { id: "orders", label: "Заказы" },
    { id: "hot", label: "Горячее" },
    { id: "cold", label: "Холодное" },
];

const branchId = computed(() => {
    const raw = employee.value?.branch_id;
    const id = Number(raw);
    return Number.isFinite(id) && id > 0 ? id : null;
});

const employeeId = computed(() => {
    const id = Number(employee.value?.id);
    return Number.isFinite(id) && id > 0 ? id : null;
});

const isOrdersTab = computed(() => tab.value === "orders");

const orderColumns = [
    { key: "order_number", label: "Заказ", width: "150px" },
    { key: "cook_sla", label: "Готовка", width: "110px" },
    { key: "order_status", label: "Заказ · этап", width: "140px" },
    { key: "status", label: "Тикет", width: "140px" },
    { key: "lines_preview", label: "Позиции", truncate: true },
    { key: "next", label: "Дальше", truncate: true },
];

const lineColumns = [
    { key: "order_number", label: "Заказ", width: "140px" },
    { key: "name", label: "Позиция", truncate: true },
    { key: "quantity", label: "Кол-во", width: "80px" },
    { key: "status", label: "Статус", width: "140px" },
    { key: "action", label: "", width: "140px" },
];

/** @type {ReturnType<typeof setInterval>|null} */
let pollTimer = null;
/** @type {ReturnType<typeof setInterval>|null} */
let slaTickTimer = null;
const nowTick = ref(Date.now());
/** Safety-net: realtime primary; poll реже. */
/** Fallback, если realtime временно молчит. */
const POLL_MS = 90_000;

/**
 * @param {string|undefined} status
 */
function lineStatusLabel(status) {
    if (status === "in_progress") {
        return "В работе";
    }
    if (status === "queued") {
        return "В очереди";
    }
    return status || "—";
}

/**
 * @param {string|undefined} status
 */
function lineStatusVariant(status) {
    if (status === "in_progress") {
        return "warning";
    }
    return "neutral";
}

/**
 * @param {number|null|undefined} baseSeconds
 * @param {number} anchorMs
 * @param {number} nowMs
 */
function liveTicketRemainingSeconds(baseSeconds, anchorMs, nowMs) {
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
function applyTicketSlaFields(row, nowMs) {
    const remaining = liveTicketRemainingSeconds(row.ticket_sla_base_seconds, row.ticket_sla_anchor, nowMs);
    if (remaining === null) {
        row.cook_sla_text = "";
        row.cook_sla_tone = "ok";
        row.ticket_sla_sort = null;
        return;
    }
    const overdue = remaining < 0;
    row.cook_sla_text = formatSlaRemaining(remaining);
    row.cook_sla_tone = slaCountdownTone(remaining, overdue);
    row.ticket_sla_sort = remaining;
}

/**
 * @param {Array<Record<string, unknown>>} list
 * @param {number} nowMs
 */
function sortRowsByTicketSla(list, nowMs) {
    for (const row of list) {
        applyTicketSlaFields(row, nowMs);
    }
    list.sort((a, b) => {
        const ra = a.ticket_sla_sort;
        const rb = b.ticket_sla_sort;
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
 * @param {Record<string, unknown>} ticket
 */
function mapOrdersRow(ticket) {
    const sla = /** @type {{ ticket_remaining_seconds?: number|null }} */ (ticket.sla ?? {});
    const anchor = Date.now();
    const baseSeconds = sla.ticket_remaining_seconds ?? null;
    /** @type {Record<string, unknown>} */
    const row = {
        order_id: ticket.order_id,
        order_number: ticket.order_number || ticket.order?.number || `#${ticket.order_id}`,
        order_status: String(ticket.order?.status || "").trim(),
        status: ticket.status,
        ticket_sla_anchor: anchor,
        ticket_sla_base_seconds: baseSeconds,
        cook_sla_text: "",
        cook_sla_tone: "ok",
        ticket_sla_sort: null,
        lines_preview: formatTicketLinesPreview(ticket.lines),
        next: ticketHint(ticket.status),
        _raw: ticket,
    };
    applyTicketSlaFields(row, anchor);
    return row;
}

/**
 * @param {Record<string, unknown>} line
 */
function mapLineRow(line) {
    return {
        id: line.id,
        order_id: line.order_id,
        order_number: line.order_number || `#${line.order_id}`,
        name: line.name || `Позиция #${line.id}`,
        set_name: line.set_name || null,
        set_ref: line.set_ref || null,
        quantity: line.quantity ?? 1,
        status: line.status,
        in_progress_by: line.in_progress_by ?? null,
        is_hot: line.is_hot === true,
        ticket_status: line.ticket_status,
        _raw: line,
    };
}

function rowKeyField() {
    return tab.value === "orders" ? "order_id" : "id";
}

/**
 * @param {Record<string, unknown>|null|undefined} payload
 */
function pageFromQueuePayload(payload) {
    if (tab.value === "orders") {
        return payload?.pool && typeof payload.pool === "object" ? payload.pool : payload;
    }
    return payload?.lines && typeof payload.lines === "object" ? payload.lines : payload;
}

/**
 * @param {unknown} item
 */
function mapQueueItem(item) {
    const row = /** @type {Record<string, unknown>} */ (item);
    return tab.value === "orders" ? mapOrdersRow(row) : mapLineRow(row);
}

/**
 * In-place merge: сохраняем identity строк с тем же ключом.
 * @param {{ items?: unknown[], total?: number }|null|undefined} pagePayload
 * @param {string} keyField
 */
function mergeByKey(pagePayload, keyField) {
    const serverRows = (Array.isArray(pagePayload?.items) ? pagePayload.items : []).map(mapQueueItem);
    /** @type {Map<number, Record<string, unknown>>} */
    const oldByKey = new Map(
        rows.value.map((row) => [Number(row[keyField]), /** @type {Record<string, unknown>} */ (row)]),
    );
    const merged = serverRows.map((fresh) => {
        const prev = oldByKey.get(Number(fresh[keyField]));
        if (prev) {
            Object.assign(prev, fresh);
            return prev;
        }
        return fresh;
    });
    const sameRefs =
        merged.length === rows.value.length && merged.every((row, index) => row === rows.value[index]);
    if (tab.value === "orders") {
        sortRowsByTicketSla(merged, nowTick.value);
    }
    if (!sameRefs) {
        rows.value = merged;
    } else if (tab.value === "orders") {
        rows.value = [...merged];
    }
    total.value = Number(pagePayload?.total ?? 0);
}

async function silentMerge() {
    if (!branchId.value) {
        return;
    }
    try {
        const payload = await getQueue(branchId.value, {
            offset: offset.value,
            limit: perPage,
            type: tab.value,
            scope: tab.value === "orders" ? "active" : undefined,
        });
        mergeByKey(pageFromQueuePayload(payload), rowKeyField());
    } catch {
        /* soft path — без toast */
    }
}

/** User-driven: tab/page/branch/mount — с loading. */
async function load() {
    if (!branchId.value) {
        clearItems();
        return;
    }
    try {
        const payload = await listApi.run(() =>
            getQueue(branchId.value, {
                offset: offset.value,
                limit: perPage,
                type: tab.value,
                scope: tab.value === "orders" ? "active" : undefined,
            }),
        );
        applyPayload(pageFromQueuePayload(payload), mapQueueItem);
        if (tab.value === "orders") {
            sortRowsByTicketSla(rows.value, nowTick.value);
        }
    } catch (err) {
        toast.error(err instanceof Error ? err.message : "Не удалось загрузить очередь", { context: "kitchen" });
    }
}

/**
 * @param {Record<string, unknown>|undefined} _payload
 */
async function softSync(_payload) {
    // line API нет — silent getQueue + merge (payload ids копятся в useOpsListSync).
    await silentMerge();
}

/**
 * @param {{ order_id: number|string }} row
 */
function goTicket(row) {
    router.push({ name: "production-ticket", params: { orderId: String(row.order_id) } });
}

/**
 * @param {{ id?: number|string, status?: string, in_progress_by?: number|null }} line
 */
function canStartLine(line) {
    return Boolean(line?.id) && line.status === "queued";
}

/**
 * @param {{ id?: number|string, status?: string, in_progress_by?: number|null }} line
 */
function canFinishLine(line) {
    return (
        Boolean(line?.id) &&
        line.status === "in_progress" &&
        employeeId.value !== null &&
        Number(line.in_progress_by) === employeeId.value
    );
}

/**
 * @param {{ id?: number|string, status?: string, in_progress_by?: number|null }} line
 */
function isForeignInProgress(line) {
    return (
        line?.status === "in_progress" &&
        employeeId.value !== null &&
        Number(line.in_progress_by) !== employeeId.value
    );
}

/**
 * @param {{ id: number|string, order_id: number|string }} line
 */
async function onStartLine(line) {
    if (!canStartLine(line)) {
        return;
    }
    try {
        await actionApi.run(() => startTicketLine(line.order_id, line.id));
        // optimistic: строка остаётся, статус в работе
        Object.assign(line, {
            status: "in_progress",
            in_progress_by: employeeId.value,
        });
        await silentMerge();
    } catch (err) {
        toast.error(err instanceof Error ? err.message : "Не удалось взять в работу", { context: "kitchen" });
        await silentMerge();
    }
}

/**
 * @param {{ id: number|string, order_id: number|string }} line
 */
async function onDoneLine(line) {
    if (!canFinishLine(line)) {
        return;
    }
    try {
        await actionApi.run(() => markTicketLineDone(line.order_id, line.id));
        await silentMerge();
    } catch (err) {
        toast.error(err instanceof Error ? err.message : "Не удалось отметить позицию", { context: "kitchen" });
        await silentMerge();
    }
}

function restartPoll() {
    if (pollTimer) {
        clearInterval(pollTimer);
    }
    pollTimer = setInterval(() => {
        void silentMerge();
    }, POLL_MS);
}

function refreshTicketSlaLabels() {
    if (tab.value !== "orders") {
        return;
    }
    const nowMs = Date.now();
    nowTick.value = nowMs;
    const nextRows = rows.value.map((row) => {
        const copy = { ...row };
        applyTicketSlaFields(copy, nowMs);
        return copy;
    });
    sortRowsByTicketSla(nextRows, nowMs);
    rows.value = nextRows;
}

function restartSlaTick() {
    if (slaTickTimer) {
        clearInterval(slaTickTimer);
    }
    slaTickTimer = setInterval(refreshTicketSlaLabels, SLA_TICK_MS);
}

watch(page, () => {
    load();
});

watch(branchId, () => {
    load();
});

watch(tab, () => {
    page.value = 1;
    clearItems();
    load();
    restartPoll();
});

useOpsListSync({
    match: matchQueue,
    onSync: (payload) => {
        void softSync(payload);
    },
});

onMounted(async () => {
    if (!auth.bootstrapped) {
        await auth.bootstrap();
    }
    await load();
    restartPoll();
    restartSlaTick();
});

onUnmounted(() => {
    if (pollTimer) {
        clearInterval(pollTimer);
        pollTimer = null;
    }
    if (slaTickTimer) {
        clearInterval(slaTickTimer);
        slaTickTimer = null;
    }
});
</script>

<template>
    <div class="bo-page space-y-4 lg:space-y-8">
        <UiCard title="Кухня">
            <div class="bo-chip-scroll mb-4 lg:mb-6">
                <button
                    v-for="item in tabs"
                    :key="item.id"
                    type="button"
                    class="h-10 px-4 text-sm font-medium transition-colors duration-150"
                    :class="
                        tab === item.id
                            ? 'bg-bo-accent text-white'
                            : 'bg-white/[0.04] text-bo-muted hover:bg-white/[0.08] hover:text-bo-fg'
                    "
                    @click="tab = item.id"
                >
                    {{ item.label }}
                </button>
            </div>

            <p class="mb-4 text-sm text-bo-muted">
                <template v-if="isOrdersTab">
                    Активные тикеты филиала (в очереди и в работе) — пока не закрыты.
                </template>
                <template v-else-if="tab === 'hot'">
                    Горячие позиции в очереди и в работе. Номер заказа открывает тикет.
                </template>
                <template v-else>
                    Холодные позиции в очереди и в работе. Номер заказа открывает тикет.
                </template>
            </p>

            <p v-if="!branchId" class="text-sm text-bo-muted">
                У сотрудника не указан филиал смены — очередь недоступна.
            </p>

            <template v-else-if="isOrdersTab">
                <UiTable
                    :columns="orderColumns"
                    :rows="rows"
                    :loading="listApi.loading"
                    empty-text="Пул пуст"
                    row-key="order_id"
                    @row-click="goTicket"
                >
                    <template #cell-cook_sla="{ row }">
                        <SlaCountdownChip
                            v-if="row.cook_sla_text"
                            :text="row.cook_sla_text"
                            :tone="row.cook_sla_tone || 'ok'"
                            title="Осталось на готовку"
                        />
                        <span v-else class="text-bo-muted">—</span>
                    </template>
                    <template #cell-order_status="{ value }">
                        <UiBadge
                            v-if="value"
                            :variant="orderStatusVariant(value)"
                            :text="orderStatusLabel(value)"
                        />
                        <span v-else class="text-bo-muted">—</span>
                    </template>
                    <template #cell-status="{ value }">
                        <UiBadge
                            :variant="ticketStatusVariant(value)"
                            :text="ticketStatusLabel(value)"
                        />
                    </template>
                </UiTable>
            </template>

            <template v-else>
                <UiTable
                    :columns="lineColumns"
                    :rows="rows"
                    :loading="listApi.loading"
                    empty-text="Нет позиций"
                    row-key="id"
                >
                    <template #cell-order_number="{ row }">
                        <button
                            type="button"
                            class="text-left font-medium text-bo-accent underline-offset-2 hover:underline"
                            @click.stop="goTicket(row)"
                        >
                            {{ row.order_number }}
                        </button>
                    </template>
                    <template #cell-name="{ row }">
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="truncate text-bo-fg">{{ row.name }}</span>
                                <UiBadge
                                    v-if="row.set_ref || row.set_name"
                                    variant="warning"
                                    text="Набор"
                                />
                            </div>
                            <p
                                v-if="row.set_name"
                                class="mt-0.5 truncate text-xs text-bo-muted"
                            >
                                {{ row.set_name }}
                            </p>
                        </div>
                    </template>
                    <template #cell-status="{ row }">
                        <UiBadge
                            :variant="lineStatusVariant(row.status)"
                            :text="lineStatusLabel(row.status)"
                        />
                        <span
                            v-if="isForeignInProgress(row)"
                            class="ml-2 text-xs text-bo-muted"
                        >
                            · #{{ row.in_progress_by }}
                        </span>
                    </template>
                    <template #cell-action="{ row }">
                        <div class="flex min-h-9 flex-wrap items-center gap-2">
                            <UiButton
                                v-if="canStartLine(row)"
                                :disabled="actionApi.loading"
                                @click.stop="onStartLine(row)"
                            >
                                В работу
                            </UiButton>
                            <UiButton
                                v-else-if="canFinishLine(row)"
                                :disabled="actionApi.loading"
                                @click.stop="onDoneLine(row)"
                            >
                                Готово
                            </UiButton>
                            <span
                                v-else-if="isForeignInProgress(row)"
                                class="text-xs text-bo-muted"
                            >
                                занято
                            </span>
                            <span v-else class="text-bo-muted">—</span>
                        </div>
                    </template>
                </UiTable>
            </template>

            <div v-if="branchId" class="mt-4 lg:mt-6">
                <UiPagination
                    :page="page"
                    :per-page="perPage"
                    :total="total"
                    @update:page="page = $event"
                />
            </div>
        </UiCard>
    </div>
</template>
