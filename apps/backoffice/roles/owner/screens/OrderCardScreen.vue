<script setup>
import { computed, onMounted, ref, watch } from "vue";
import { useRoute, useRouter } from "vue-router";
import { cancelOrder, getOrder } from "../../../api/orders.js";
import UiBadge from "../../../shell/components/ui/UiBadge.vue";
import UiButton from "../../../shell/components/ui/UiButton.vue";
import UiCard from "../../../shell/components/ui/UiCard.vue";
import UiConfirmDialog from "../../../shell/components/ui/UiConfirmDialog.vue";
import { useApi } from "../../../shell/composables/useApi.js";
import { useBranchChoice } from "../../../shell/composables/useBranchChoice.js";
import { useToast } from "../../../shell/composables/useToast.js";
import {
    deliveryMethodLabel,
    formatAddress,
    formatKopecks,
    formatRubles,
    orderNumberOf,
    orderStatusLabel,
    orderStatusVariant,
    ownerCommands,
    paymentMethodLabel,
    paymentStatusLabel,
    paymentStatusVariant,
} from "../../../shell/domain/orderStage.js";

const route = useRoute();
const router = useRouter();
const toast = useToast();
const detailApi = useApi();
const actionApi = useApi();
const { branches, load: loadBranches, labelOf } = useBranchChoice();

const order = ref(null);
const cancelOpen = ref(false);
const showComposition = ref(false);
const orderId = computed(() => route.params.id);

const activity = computed(() => {
    const list = order.value?.activity;
    return Array.isArray(list) ? list : [];
});

const timing = computed(() => order.value?.timing ?? null);

const visiblePhases = computed(() => {
    const phases = Array.isArray(timing.value?.phases) ? timing.value.phases : [];
    return phases.filter((phase) => phase?.state !== "skipped");
});

const branchTitle = computed(() => labelOf(order.value?.branch_id));
const commands = computed(() => ownerCommands(order.value));
const clientId = computed(() => {
    const id = Number(order.value?.client?.id ?? order.value?.client_id ?? 0);
    return id > 0 ? id : null;
});
const clientPhone = computed(() => String(order.value?.client?.phone ?? "").trim());
const clientName = computed(() => String(order.value?.client?.name ?? "").trim() || "Без имени");
const canCancel = computed(() => commands.value.some((item) => item.id === "cancel"));

const isCourier = computed(() => String(order.value?.delivery?.method ?? "") === "courier");
const address = computed(() => formatAddress(order.value?.delivery?.address));
const linesCount = computed(() => {
    const lines = order.value?.cart?.lines;
    return Array.isArray(lines) ? lines.length : 0;
});

async function load() {
    if (!orderId.value) {
        return;
    }
    try {
        order.value = await detailApi.run(() => getOrder(orderId.value));
    } catch (err) {
        order.value = null;
        toast.error(err instanceof Error ? err.message : "Не удалось загрузить заказ");
    }
}

async function copyPhone() {
    if (!clientPhone.value) {
        toast.error("Телефон не указан");
        return;
    }
    try {
        await navigator.clipboard.writeText(clientPhone.value);
        toast.success("Телефон скопирован");
    } catch {
        toast.error("Не удалось скопировать");
    }
}

function openClient() {
    if (!clientId.value) {
        toast.error("Клиент не привязан к аккаунту");
        return;
    }
    router.push({ name: "owner-client", params: { id: String(clientId.value) } });
}

async function submitCancel() {
    cancelOpen.value = false;
    if (!order.value?.id) {
        return;
    }
    try {
        order.value = await actionApi.run(() => cancelOrder(order.value.id));
    } catch (err) {
        toast.error(err instanceof Error ? err.message : "Не удалось отменить");
    }
}

/**
 * @param {unknown} value
 */
function formatActivityTime(value) {
    const raw = String(value ?? "").trim();
    if (!raw) {
        return "—";
    }
    const date = new Date(raw);
    if (Number.isNaN(date.getTime())) {
        return raw;
    }
    return date.toLocaleString("ru-RU", {
        day: "2-digit",
        month: "2-digit",
        hour: "2-digit",
        minute: "2-digit",
    });
}

/**
 * @param {{ actor?: { label?: string|null, name?: string|null, type?: string|null }|null }} row
 */
function actorLine(row) {
    const actor = row?.actor;
    if (!actor) {
        return "система";
    }
    const label = String(actor.label ?? "").trim();
    const name = String(actor.name ?? "").trim();
    if (label && name) {
        return `${label} · ${name}`;
    }
    if (label) {
        return label;
    }
    const type = String(actor.type ?? "").trim();
    const byType = {
        client: "клиент",
        administrator: "администратор",
        employee: "администратор",
        owner: "владелец",
        kitchen: "кухня",
        courier: "курьер",
        system: "система",
    };
    return byType[type] || "система";
}

/**
 * @param {{ minutes_from_created?: number|null }} row
 */
function minutesFromCreatedLabel(row) {
    const minutes = Number(row?.minutes_from_created);
    if (!Number.isFinite(minutes) || minutes < 0) {
        return null;
    }
    if (minutes === 0) {
        return "сразу";
    }
    return `+${minutes} мин`;
}

/**
 * Человекочитаемая строка события без сырого payload / английских кодов.
 * @param {{ action?: string, summary?: string, payload?: Record<string, unknown>, actor?: object|null }} row
 */
function activityTitle(row) {
    const action = String(row?.action ?? "");
    const payload = row?.payload && typeof row.payload === "object" ? row.payload : {};
    const actor = actorLine(row);

    if (action === "order.status_changed") {
        const from =
            payload?.before && typeof payload.before === "object"
                ? orderStatusLabel(payload.before.status)
                : null;
        const to =
            payload?.after && typeof payload.after === "object"
                ? orderStatusLabel(payload.after.status)
                : payload?.consequences && typeof payload.consequences === "object"
                  ? orderStatusLabel(payload.consequences.status)
                  : null;
        if (from && to) {
            return `Статус: ${from} → ${to} · ${actor}`;
        }
        if (to) {
            return `Статус: ${to} · ${actor}`;
        }
    }

    const raw = String(row?.summary ?? "").trim();
    if (!raw) {
        return actor;
    }
    // Уже есть «…: роль» в summary — не дублируем актора, если он уже в тексте.
    if (raw.includes(":")) {
        return localizeStatusTokens(raw);
    }
    return `${localizeStatusTokens(raw)} · ${actor}`;
}

/**
 * Подстраховка: заменить английские коды статусов в готовой строке.
 * @param {string} text
 */
function localizeStatusTokens(text) {
    return String(text)
        .replaceAll("confirmed_preorder", "подтверждённый предзаказ")
        .replaceAll("assigned_to_route", "в маршрутном листе")
        .replaceAll("written_off", "списан")
        .replaceAll("in_transit", "в пути")
        .replaceAll("preorder", "предзаказ")
        .replaceAll("confirmed", "подтверждён")
        .replaceAll("preparing", "готовится")
        .replaceAll("ready", "готов")
        .replaceAll("packed", "собран")
        .replaceAll("delivered", "выдан")
        .replaceAll("cancelled", "отменён")
        .replaceAll(/\bnew\b/g, "новый");
}

/**
 * @param {{ minutes?: number|null, seconds?: number|null, state?: string }} phase
 */
function phaseDurationLabel(phase) {
    if (phase?.state === "pending") {
        return "ещё не началось";
    }
    const minutes = Number(phase?.minutes);
    const seconds = Number(phase?.seconds);
    if (!Number.isFinite(minutes) || minutes < 0) {
        if (Number.isFinite(seconds) && seconds >= 0 && seconds < 60) {
            return "< 1 мин";
        }
        return "—";
    }
    if (minutes === 0) {
        return Number.isFinite(seconds) && seconds > 0 ? "< 1 мин" : "0 мин";
    }
    const suffix = phase?.state === "active" ? " (сейчас)" : "";
    return `${minutes} мин${suffix}`;
}

/**
 * @param {string|undefined} state
 */
function phaseStateClass(state) {
    if (state === "active") {
        return "border-bo-accent/50 bg-bo-accent/10";
    }
    if (state === "done") {
        return "border-bo-border/60 bg-black/10";
    }
    return "border-bo-border/40 bg-transparent opacity-70";
}

watch(orderId, () => {
    showComposition.value = false;
    load();
});
onMounted(async () => {
    await loadBranches();
    await load();
});
</script>

<template>
    <div class="mx-auto w-full max-w-7xl space-y-4 px-4 py-5 sm:px-6 lg:px-10 lg:py-7">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-3">
                <UiButton
                    class="!bg-white/10 !text-bo-fg"
                    @click="router.push({ name: 'owner-orders' })"
                >
                    К списку заказов
                </UiButton>
                <h1 class="text-lg font-semibold tracking-tight text-bo-fg">
                    {{ order ? orderNumberOf(order) : `Заказ #${orderId}` }}
                </h1>
                <UiBadge
                    v-if="order"
                    :variant="orderStatusVariant(order.status)"
                    :text="orderStatusLabel(order.status)"
                />
            </div>
            <div class="flex flex-wrap gap-2">
                <UiButton
                    class="!bg-white/10 !text-bo-fg"
                    :disabled="!clientPhone || detailApi.loading"
                    @click="copyPhone"
                >
                    Копировать телефон
                </UiButton>
                <UiButton
                    class="!bg-white/10 !text-bo-fg"
                    :disabled="!clientId || detailApi.loading"
                    @click="openClient"
                >
                    К клиенту
                </UiButton>
                <UiButton
                    v-if="canCancel"
                    :disabled="actionApi.loading || detailApi.loading"
                    @click="cancelOpen = true"
                >
                    Отменить
                </UiButton>
            </div>
        </div>

        <p v-if="detailApi.loading" class="text-sm text-bo-muted">Загрузка…</p>
        <p v-else-if="!order" class="text-sm text-bo-muted">Заказ не найден.</p>
        <template v-else>
            <UiCard title="Этапы заказа">
                <template #actions>
                    <span class="text-sm text-bo-muted">
                        Всего
                        <span class="font-semibold text-bo-fg">
                            {{
                                timing?.total_minutes != null
                                    ? `${timing.total_minutes} мин`
                                    : "—"
                            }}
                        </span>
                        <template v-if="timing && !timing.is_complete"> · в работе</template>
                    </span>
                </template>
                <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                    <div
                        v-for="phase in visiblePhases"
                        :key="phase.id"
                        class="rounded-md border px-3 py-3"
                        :class="phaseStateClass(phase.state)"
                    >
                        <p class="text-xs uppercase tracking-wide text-bo-muted">
                            {{ phase.label }}
                        </p>
                        <p class="mt-1 text-lg font-semibold tracking-tight text-bo-fg">
                            {{ phaseDurationLabel(phase) }}
                        </p>
                    </div>
                </div>
            </UiCard>

            <div class="grid gap-4 lg:grid-cols-3">
                <UiCard title="Клиент" class="lg:col-span-1">
                    <p class="text-lg font-semibold text-bo-fg">
                        {{ clientPhone || "Телефон не указан" }}
                    </p>
                    <p class="mt-1 text-sm text-bo-muted">{{ clientName }}</p>
                </UiCard>

                <UiCard :title="isCourier ? 'Доставка' : 'Самовывоз'" class="lg:col-span-1">
                    <p class="text-sm text-bo-fg">
                        {{ deliveryMethodLabel(order.delivery?.method) }}
                        · {{ branchTitle || (order.branch_id ? `Филиал #${order.branch_id}` : "—") }}
                    </p>
                    <p v-if="isCourier" class="mt-2 text-sm text-bo-muted">
                        {{ address || "Адрес не указан" }}
                    </p>
                    <p v-if="order.delivery?.fee_kopecks != null" class="mt-1 text-xs text-bo-muted">
                        Доставка {{ formatKopecks(order.delivery.fee_kopecks) }}
                    </p>
                </UiCard>

                <UiCard title="Оплата" class="lg:col-span-1">
                    <template #actions>
                        <UiBadge
                            v-if="order.payment"
                            :variant="paymentStatusVariant(order.payment.status)"
                            :text="paymentStatusLabel(order.payment.status)"
                        />
                        <UiBadge v-else variant="neutral" text="Нет платежа" />
                    </template>
                    <p class="text-xl font-semibold text-bo-accent">{{ formatRubles(order) }}</p>
                    <p v-if="order.payment" class="mt-1 text-sm text-bo-muted">
                        {{ paymentMethodLabel(order.payment.method) }}
                        · {{ formatKopecks(order.payment.amount_kopecks) }}
                    </p>
                    <p class="mt-2 text-xs text-bo-muted">
                        Позиций в заказе: {{ linesCount }}
                        <button
                            type="button"
                            class="ml-2 underline decoration-bo-border underline-offset-2"
                            @click="showComposition = !showComposition"
                        >
                            {{ showComposition ? "скрыть состав" : "состав" }}
                        </button>
                    </p>
                </UiCard>
            </div>

            <UiCard v-if="showComposition" title="Состав">
                <ul
                    v-if="Array.isArray(order.cart?.lines) && order.cart.lines.length"
                    class="space-y-1.5 text-sm"
                >
                    <li
                        v-for="(line, idx) in order.cart.lines"
                        :key="`line-${idx}`"
                        class="flex justify-between gap-3 text-bo-fg"
                    >
                        <span class="min-w-0">
                            {{ line.name || `Позиция #${line.product_id}` }}
                            <span class="text-bo-muted">× {{ line.quantity }}</span>
                        </span>
                    </li>
                </ul>
                <p v-else class="text-sm text-bo-muted">Пусто</p>
            </UiCard>

            <UiCard title="История">
                <p v-if="!activity.length" class="text-sm text-bo-muted">Пока нет записей.</p>
                <ol v-else class="relative space-y-0 border-l border-bo-border/70 pl-4">
                    <li
                        v-for="row in activity"
                        :key="row.id"
                        class="relative pb-4 last:pb-0"
                    >
                        <span
                            class="absolute -left-[1.125rem] top-1.5 h-2.5 w-2.5 rounded-full border border-bo-border bg-bo-elevated"
                            aria-hidden="true"
                        />
                        <p class="text-xs text-bo-muted">
                            {{ formatActivityTime(row.occurred_at) }}
                            <template v-if="minutesFromCreatedLabel(row)">
                                · {{ minutesFromCreatedLabel(row) }}
                            </template>
                        </p>
                        <p class="mt-0.5 text-sm leading-snug text-bo-fg">
                            {{ activityTitle(row) }}
                        </p>
                    </li>
                </ol>
            </UiCard>
        </template>

        <UiConfirmDialog
            :open="cancelOpen"
            title="Отменить заказ"
            message="Отменить заказ? Тикет, остановка и платёж закроются вместе с отменой."
            @confirm="submitCancel"
            @cancel="cancelOpen = false"
        />
    </div>
</template>
