<script setup>
import { computed, onMounted, onUnmounted, ref, watch } from "vue";
import { useRoute, useRouter } from "vue-router";
import { storeToRefs } from "pinia";
import { getTicket, markTicketLineDone, startTicketLine } from "../../../api/production.js";
import { useApi } from "../../../shell/composables/useApi.js";
import { useOpsListSync } from "../../../shell/composables/useOpsListSync.js";
import { useToast } from "../../../shell/composables/useToast.js";
import { matchTicketForOrder } from "../../../shell/realtime/opsListMatch.js";
import { useAuthStore } from "../../../shell/store/authStore.js";
import { OrderNotesTrigger } from "../../../shell/modules/orderNotes/index.js";
import { groupTicketLinesBySet } from "../../../shell/domain/groupTicketLinesBySet.js";
import UiBadge from "../../../shell/components/ui/UiBadge.vue";
import UiButton from "../../../shell/components/ui/UiButton.vue";
import UiCard from "../../../shell/components/ui/UiCard.vue";
import {
    orderStatusLabel,
    orderStatusVariant,
    ticketHint,
    ticketStatusLabel,
    ticketStatusVariant,
} from "../../../shell/domain/orderStage.js";
import SlaCountdownChip from "../../../shell/components/SlaCountdownChip.vue";
import { formatSlaRemaining, slaCountdownTone, SLA_TICK_MS } from "../../../shell/domain/slaClock.js";

const route = useRoute();
const router = useRouter();
const toast = useToast();
const auth = useAuthStore();
const { employee } = storeToRefs(auth);
const detailApi = useApi();
const actionApi = useApi();

const ticket = ref(null);
/** @type {import('vue').Ref<number|null>} */
const ticketSlaBaseSeconds = ref(null);
const ticketSlaAnchor = ref(Date.now());
const nowTick = ref(Date.now());
/** @type {ReturnType<typeof setInterval>|null} */
let slaTickTimer = null;

const orderId = computed(() => route.params.orderId);
const lines = computed(() => ticket.value?.lines ?? []);
const sections = computed(() => groupTicketLinesBySet(lines.value));
const canWorkLines = computed(() => {
    const status = ticket.value?.status;
    return status === "queued" || status === "started";
});
const orderNumber = computed(
    () => ticket.value?.order_number || ticket.value?.order?.number || `#${ticket.value?.order_id}`,
);
const orderStatus = computed(() => String(ticket.value?.order?.status || "").trim());
const employeeId = computed(() => {
    const id = Number(employee.value?.id);
    return Number.isFinite(id) && id > 0 ? id : null;
});

const ticketSlaText = computed(() => {
    void nowTick.value;
    const base = ticketSlaBaseSeconds.value;
    if (base === null || base === undefined) {
        return "";
    }
    const elapsed = Math.floor((Date.now() - ticketSlaAnchor.value) / 1000);
    return formatSlaRemaining(base - elapsed);
});

const ticketSlaTone = computed(() => {
    void nowTick.value;
    const base = ticketSlaBaseSeconds.value;
    if (base === null || base === undefined) {
        return "ok";
    }
    const elapsed = Math.floor((Date.now() - ticketSlaAnchor.value) / 1000);
    const remaining = base - elapsed;
    return slaCountdownTone(remaining, remaining < 0);
});

/**
 * @param {Record<string, unknown>|null|undefined} next
 */
function syncTicketSlaAnchor(next) {
    const sla = /** @type {{ ticket_remaining_seconds?: number|null }} */ (next?.sla ?? {});
    const secs = sla.ticket_remaining_seconds ?? null;
    ticketSlaBaseSeconds.value = secs === null || secs === undefined ? null : Number(secs);
    ticketSlaAnchor.value = Date.now();
    nowTick.value = Date.now();
}

/**
 * Soft Echo: без detailApi.loading, merge lines по id.
 * @param {Record<string, unknown>} next
 */
function mergeTicket(next) {
    if (!ticket.value) {
        ticket.value = next;
        syncTicketSlaAnchor(next);
        return;
    }
    const prevLines = Array.isArray(ticket.value.lines) ? ticket.value.lines : [];
    /** @type {Map<number, Record<string, unknown>>} */
    const byId = new Map(
        prevLines.map((line) => [Number(line.id), /** @type {Record<string, unknown>} */ (line)]),
    );
    const mergedLines = (Array.isArray(next.lines) ? next.lines : []).map((fresh) => {
        const row = /** @type {Record<string, unknown>} */ (fresh);
        const prev = byId.get(Number(row.id));
        if (prev) {
            Object.assign(prev, row);
            return prev;
        }
        return row;
    });
    Object.assign(ticket.value, next);
    ticket.value.lines = mergedLines;
    syncTicketSlaAnchor(ticket.value);
}

async function load() {
    if (!orderId.value) {
        return;
    }
    try {
        const next = await detailApi.run(() => getTicket(orderId.value));
        ticket.value = next;
        syncTicketSlaAnchor(next);
    } catch (err) {
        toast.error(err instanceof Error ? err.message : "Не удалось открыть тикет", { context: "kitchen" });
        ticket.value = null;
    }
}

async function softReload() {
    if (!orderId.value) {
        return;
    }
    try {
        const next = await getTicket(orderId.value);
        mergeTicket(next);
    } catch {
        /* soft — без toast */
    }
}

function goQueue() {
    router.push({ name: "production-queue" });
}

/**
 * @param {{ id?: number|string, status?: string }} line
 */
function canStartLine(line) {
    return canWorkLines.value && line?.id && line.status === "queued";
}

/**
 * @param {{ id?: number|string, status?: string, in_progress_by?: number|null }} line
 */
function canFinishLine(line) {
    return (
        canWorkLines.value &&
        line?.id &&
        line.status === "in_progress" &&
        employeeId.value !== null &&
        Number(line.in_progress_by) === employeeId.value
    );
}

/**
 * @param {{ status?: string, in_progress_by?: number|null }} line
 */
function isForeignInProgress(line) {
    return (
        line?.status === "in_progress" &&
        employeeId.value !== null &&
        Number(line.in_progress_by) !== employeeId.value
    );
}

/**
 * @param {{ id?: number|string, status?: string }} line
 */
async function onLineStart(line) {
    if (!canStartLine(line)) {
        return;
    }
    try {
        const next = await actionApi.run(() => startTicketLine(orderId.value, line.id));
        ticket.value = next;
        syncTicketSlaAnchor(next);
    } catch (err) {
        toast.error(err instanceof Error ? err.message : "Не удалось взять в работу", { context: "kitchen" });
    }
}

/**
 * @param {{ id?: number|string, status?: string, in_progress_by?: number|null }} line
 */
async function onLineDone(line) {
    if (!canFinishLine(line)) {
        return;
    }
    try {
        const next = await actionApi.run(() => markTicketLineDone(orderId.value, line.id));
        ticket.value = next;
        syncTicketSlaAnchor(next);
        if (ticket.value?.status === "completed") {
            goQueue();
        }
    } catch (err) {
        toast.error(err instanceof Error ? err.message : "Не удалось отметить позицию", { context: "kitchen" });
    }
}

watch(orderId, load);

useOpsListSync({
    match: (payload) => matchTicketForOrder(orderId.value)(payload),
    onSync: () => {
        void softReload();
    },
});

onMounted(async () => {
    if (!auth.bootstrapped) {
        await auth.bootstrap();
    }
    await load();
    slaTickTimer = setInterval(() => {
        nowTick.value = Date.now();
    }, SLA_TICK_MS);
});

onUnmounted(() => {
    if (slaTickTimer) {
        clearInterval(slaTickTimer);
        slaTickTimer = null;
    }
});
</script>

<template>
    <div class="bo-page space-y-4 lg:space-y-6">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <UiButton @click="goQueue">К очереди</UiButton>
            <OrderNotesTrigger
                v-if="ticket?.order_id"
                :order-id="ticket.order_id"
                :order-status="ticket.order?.status || ''"
                :initial-notes="ticket.order?.notes ?? []"
                :notes-count="Number(ticket.order?.notes_count ?? 0)"
            />
        </div>

        <p v-if="detailApi.loading && !ticket" class="text-sm text-bo-muted">Загрузка…</p>

        <UiCard v-else-if="ticket" :title="String(orderNumber)">
            <template #actions>
                <SlaCountdownChip
                    v-if="ticketSlaText"
                    :text="ticketSlaText"
                    :tone="ticketSlaTone"
                    title="Осталось на готовку тикета"
                />
                <UiBadge
                    v-if="orderStatus"
                    :variant="orderStatusVariant(orderStatus)"
                    :text="orderStatusLabel(orderStatus)"
                />
                <UiBadge
                    :variant="ticketStatusVariant(ticket.status)"
                    :text="ticketStatusLabel(ticket.status)"
                />
            </template>

            <p class="mb-4 text-sm text-bo-muted">
                {{ ticketHint(ticket.status) }}
            </p>

            <div v-if="sections.length" class="space-y-3 text-sm">
                <template v-for="section in sections" :key="section.key">
                    <div
                        v-if="section.type === 'set'"
                        class="space-y-2 border border-bo-border bg-black/10 p-3"
                    >
                        <div class="flex flex-wrap items-center gap-2">
                            <UiBadge variant="warning" text="Набор" />
                            <span class="font-medium text-bo-fg">{{ section.set_name }}</span>
                        </div>
                        <ul class="space-y-2">
                            <li
                                v-for="line in section.lines"
                                :key="line.id ?? `${line.product_id}-${line.name}`"
                                class="flex flex-wrap items-center justify-between gap-3 border border-bo-border bg-black/20 px-3 py-2"
                            >
                                <div>
                                    <span class="text-bo-fg">
                                        {{ line.name || `Позиция #${line.product_id}` }}
                                    </span>
                                    <span class="ml-2 text-bo-muted">× {{ line.quantity }}</span>
                                    <span
                                        v-if="line.is_hot"
                                        class="ml-2 text-xs uppercase tracking-wide text-amber-300"
                                    >
                                        горячее
                                    </span>
                                    <span
                                        v-else
                                        class="ml-2 text-xs uppercase tracking-wide text-sky-300"
                                    >
                                        холодное
                                    </span>
                                    <span
                                        v-if="line.status === 'done'"
                                        class="ml-2 text-emerald-300"
                                    >
                                        готово
                                        <template v-if="line.done_by"
                                            >· #{{ line.done_by }}</template
                                        >
                                    </span>
                                    <span
                                        v-else-if="line.status === 'in_progress'"
                                        class="ml-2 text-amber-200"
                                    >
                                        в работе
                                        <template v-if="line.in_progress_by"
                                            >· #{{ line.in_progress_by }}</template
                                        >
                                    </span>
                                    <span
                                        v-else-if="line.status === 'cancelled'"
                                        class="ml-2 text-bo-muted"
                                    >
                                        отменена
                                    </span>
                                </div>
                                <div class="flex items-center gap-2">
                                    <UiButton
                                        v-if="canStartLine(line)"
                                        :disabled="actionApi.loading"
                                        @click="onLineStart(line)"
                                    >
                                        В работу
                                    </UiButton>
                                    <UiButton
                                        v-else-if="canFinishLine(line)"
                                        :disabled="actionApi.loading"
                                        @click="onLineDone(line)"
                                    >
                                        Готово
                                    </UiButton>
                                    <span
                                        v-else-if="isForeignInProgress(line)"
                                        class="text-xs text-bo-muted"
                                    >
                                        занято
                                    </span>
                                </div>
                            </li>
                        </ul>
                    </div>

                    <div
                        v-else
                        class="flex flex-wrap items-center justify-between gap-3 border border-bo-border bg-black/20 px-3 py-2"
                    >
                        <div>
                            <span class="text-bo-fg">
                                {{
                                    section.line.name || `Позиция #${section.line.product_id}`
                                }}
                            </span>
                            <span class="ml-2 text-bo-muted">× {{ section.line.quantity }}</span>
                            <span
                                v-if="section.line.is_hot"
                                class="ml-2 text-xs uppercase tracking-wide text-amber-300"
                            >
                                горячее
                            </span>
                            <span
                                v-else
                                class="ml-2 text-xs uppercase tracking-wide text-sky-300"
                            >
                                холодное
                            </span>
                            <span
                                v-if="section.line.status === 'done'"
                                class="ml-2 text-emerald-300"
                            >
                                готово
                                <template v-if="section.line.done_by"
                                    >· #{{ section.line.done_by }}</template
                                >
                            </span>
                            <span
                                v-else-if="section.line.status === 'in_progress'"
                                class="ml-2 text-amber-200"
                            >
                                в работе
                                <template v-if="section.line.in_progress_by"
                                    >· #{{ section.line.in_progress_by }}</template
                                >
                            </span>
                            <span
                                v-else-if="section.line.status === 'cancelled'"
                                class="ml-2 text-bo-muted"
                            >
                                отменена
                            </span>
                        </div>
                        <div class="flex items-center gap-2">
                            <UiButton
                                v-if="canStartLine(section.line)"
                                :disabled="actionApi.loading"
                                @click="onLineStart(section.line)"
                            >
                                В работу
                            </UiButton>
                            <UiButton
                                v-else-if="canFinishLine(section.line)"
                                :disabled="actionApi.loading"
                                @click="onLineDone(section.line)"
                            >
                                Готово
                            </UiButton>
                            <span
                                v-else-if="isForeignInProgress(section.line)"
                                class="text-xs text-bo-muted"
                            >
                                занято
                            </span>
                        </div>
                    </div>
                </template>
            </div>
            <p v-else class="text-sm text-bo-muted">Нет позиций</p>

            <p v-if="canWorkLines" class="mt-6 text-sm text-bo-muted">
                Возьми позицию в работу, затем отметь «Готово». Чужую позицию закрыть нельзя.
            </p>
        </UiCard>
    </div>
</template>
