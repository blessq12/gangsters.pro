<script setup>
import { computed, onMounted, ref, watch } from "vue";
import { useRoute, useRouter } from "vue-router";
import { cancelOrder, getOrder } from "../../../api/orders.js";
import OrderFacts from "../../../shell/components/order/OrderFacts.vue";
import UiBadge from "../../../shell/components/ui/UiBadge.vue";
import UiButton from "../../../shell/components/ui/UiButton.vue";
import UiCard from "../../../shell/components/ui/UiCard.vue";
import UiConfirmDialog from "../../../shell/components/ui/UiConfirmDialog.vue";
import { useApi } from "../../../shell/composables/useApi.js";
import { useBranchChoice } from "../../../shell/composables/useBranchChoice.js";
import { useToast } from "../../../shell/composables/useToast.js";
import {
    orderNumberOf,
    orderStatusLabel,
    orderStatusVariant,
    ownerCommands,
} from "../../../shell/domain/orderStage.js";

const route = useRoute();
const router = useRouter();
const toast = useToast();
const detailApi = useApi();
const actionApi = useApi();
const { branches, load: loadBranches, labelOf } = useBranchChoice();

const order = ref(null);
const cancelOpen = ref(false);
const expandedActivityId = ref(/** @type {number|null} */ (null));
const orderId = computed(() => route.params.id);
const activity = computed(() => {
    const list = order.value?.activity;
    return Array.isArray(list) ? list : [];
});
const branchTitle = computed(() => labelOf(order.value?.branch_id));
const branchCity = computed(() => {
    const branch = branches.value.find(
        (item) => String(item.id) === String(order.value?.branch_id ?? ""),
    );
    return String(branch?.city ?? "").trim();
});
const commands = computed(() => ownerCommands(order.value));
const clientId = computed(() => {
    const id = Number(order.value?.client?.id ?? order.value?.client_id ?? 0);
    return id > 0 ? id : null;
});
const clientPhone = computed(() => String(order.value?.client?.phone ?? "").trim());
const canCancel = computed(() => commands.value.some((item) => item.id === "cancel"));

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
 * @param {{ id: number }} row
 */
function toggleActivity(row) {
    expandedActivityId.value = expandedActivityId.value === row.id ? null : row.id;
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
        year: "numeric",
        hour: "2-digit",
        minute: "2-digit",
    });
}

/**
 * @param {{ actor?: { label?: string|null, name?: string|null, type?: string|null }|null }} row
 */
function actorLabel(row) {
    const actor = row?.actor;
    if (!actor) {
        return "система";
    }
    const label = String(actor.label ?? "").trim();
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
        return "в момент создания";
    }
    return `${minutes} мин от создания`;
}

watch(orderId, () => {
    expandedActivityId.value = null;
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
            <OrderFacts :order="order" :branch-title="branchTitle" :branch-city="branchCity" />
            <UiCard title="История">
                <p v-if="!activity.length" class="text-sm text-bo-muted">Пока нет записей.</p>
                <ul v-else class="space-y-2">
                    <li
                        v-for="row in activity"
                        :key="row.id"
                        class="rounded-md border border-bo-border/60 px-3 py-2"
                    >
                        <button
                            type="button"
                            class="flex w-full flex-wrap items-baseline justify-between gap-2 text-left"
                            @click="toggleActivity(row)"
                        >
                            <span class="text-sm text-bo-fg">{{ row.summary }}</span>
                            <span class="text-xs text-bo-muted">
                                {{ formatActivityTime(row.occurred_at) }}
                                <template v-if="minutesFromCreatedLabel(row)">
                                    · {{ minutesFromCreatedLabel(row) }}
                                </template>
                                · {{ actorLabel(row) }}
                            </span>
                        </button>
                        <pre
                            v-if="expandedActivityId === row.id"
                            class="mt-2 overflow-x-auto rounded bg-black/20 p-2 text-[0.7rem] text-bo-muted"
                        >{{ JSON.stringify(row.payload ?? {}, null, 2) }}</pre>
                    </li>
                </ul>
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
