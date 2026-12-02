<script setup>
import { computed, onMounted, onUnmounted, reactive, ref, watch } from "vue";
import { RouterLink } from "vue-router";
import { storeToRefs } from "pinia";
import {
    claimStation,
    getStationBoard,
    markUnitCooked,
    markUnitPacked,
    releaseStation,
} from "../../../api/kitchen.js";
import { useApi } from "../../../shell/composables/useApi.js";
import { useToast } from "../../../shell/composables/useToast.js";
import { useAuthStore } from "../../../shell/store/authStore.js";
import UiBadge from "../../../shell/components/ui/UiBadge.vue";
import UiButton from "../../../shell/components/ui/UiButton.vue";
import UiCard from "../../../shell/components/ui/UiCard.vue";
import UiFormField from "../../../shell/components/ui/UiFormField.vue";
import UiInput from "../../../shell/components/ui/UiInput.vue";
import {
    clearStationSession,
    isKitchenToBeDisabled,
    loadStationSession,
    saveStationSession,
    validateStationClaim,
} from "../stationSession.js";

const toast = useToast();
const auth = useAuthStore();
const { employee } = storeToRefs(auth);

const claimApi = useApi();
const boardApi = useApi();
const actionApi = useApi();

const session = ref(loadStationSession());
const board = ref(null);
const featureDisabled = ref(false);
const featureMessage = ref("");
const releasePending = ref(false);

const claimForm = reactive({
    account_number: "",
    station_id: "",
    category: "ordinary",
});

/** @type {ReturnType<typeof setInterval>|null} */
let pollTimer = null;
const POLL_MS = 8000;

const branchId = computed(() => {
    const raw = employee.value?.branch_id;
    const id = Number(raw);
    return Number.isFinite(id) && id > 0 ? id : null;
});

const isCutter = computed(() => session.value?.category === "cutter");

const categoryLabel = computed(() => {
    const map = {
        ordinary: "Обычный",
        hot: "Горячий",
        cutter: "Нарезчик",
    };
    return map[session.value?.category] ?? session.value?.category ?? "";
});

/** Заголовок доски по категории смены (S2–S4). */
const boardTitle = computed(() => {
    const map = {
        ordinary: "Доска Ordinary — обычные",
        hot: "Доска Hot — горячие",
        cutter: "Доска Cutter — нарезка",
    };
    const key = session.value?.category;
    return map[key] ?? `Доска · ${categoryLabel.value}`;
});

const assignedSectionTitle = computed(() =>
    isCutter.value ? "На нарезке у меня" : "Назначено мне",
);

const queueSectionTitle = computed(() =>
    isCutter.value ? "Очередь нарезки" : "Очередь дораздачи",
);

const assigned = computed(() => (Array.isArray(board.value?.assigned) ? board.value.assigned : []));
const queue = computed(() => (Array.isArray(board.value?.queue) ? board.value.queue : []));

const assignedEmptyText = computed(() => {
    if (isCutter.value) {
        return "Нет единиц в нарезке на этой станции — ждём раздачу после CuttingGate.";
    }
    return "Нет назначенных единиц — ждём автораздачу FAIR/CHUNK.";
});

const queueEmptyText = computed(() => {
    if (isCutter.value) {
        // Board не отдаёт top-level gate: Cooked с закрытым CuttingGate просто не попадают в queue.
        return "Нет единиц к нарезке. Если Ordinary ещё готовит — CuttingGate закрыт; гейты смотри в «Заказы кухни».";
    }
    return "Нет ожидающих единиц этого класса — пул Waiting пуст.";
});

const claimFormLocked = computed(
    () => featureDisabled.value || claimApi.loading || !branchId.value,
);

/**
 * Сброс локальной сессии при OFF / уходе — без «залипания» доски.
 */
function resetLocalSession() {
    clearStationSession();
    session.value = null;
    board.value = null;
    releasePending.value = false;
    stopPoll();
}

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
        resetLocalSession();
        return;
    }
    toast.error(err instanceof Error ? err.message : fallback);
}

async function onClaim() {
    if (claimFormLocked.value) {
        return;
    }
    const validated = validateStationClaim({
        branchId: branchId.value,
        accountNumber: claimForm.account_number,
        stationId: claimForm.station_id,
        category: claimForm.category,
    });
    if (!validated.ok) {
        toast.error(validated.message);
        return;
    }

    try {
        const result = await claimApi.run(() =>
            claimStation({
                branch_id: branchId.value,
                station_id: validated.station_id,
                category: validated.category,
                account_number: validated.account_number,
            }),
        );
        const next = {
            branch_id: Number(result.branch_id),
            station_id: Number(result.station_id),
            category: result.category,
            account_number: validated.account_number,
        };
        saveStationSession(next);
        session.value = next;
        featureDisabled.value = false;
        featureMessage.value = "";
        toast.success("Станция занята");
        await loadBoard();
        restartPoll();
    } catch (err) {
        handleKitchenError(err, "Не удалось занять станцию");
    }
}

async function onRelease() {
    if (!session.value || !branchId.value || releasePending.value || actionApi.loading) {
        return;
    }
    const ok = window.confirm(
        "Уйти со станции? Незавершённые единицы вернутся в очередь (автовозврат).",
    );
    if (!ok) {
        return;
    }
    releasePending.value = true;
    try {
        await actionApi.run(() =>
            releaseStation({
                branch_id: session.value.branch_id,
                station_id: session.value.station_id,
            }),
        );
        resetLocalSession();
        toast.success("Станция освобождена");
    } catch (err) {
        releasePending.value = false;
        handleKitchenError(err, "Не удалось освободить станцию");
    }
}

async function loadBoard(silent = false) {
    if (!session.value || !branchId.value) {
        board.value = null;
        return;
    }
    try {
        board.value = await boardApi.run(() =>
            getStationBoard(session.value.station_id, {
                branch_id: session.value.branch_id,
                category: session.value.category,
            }),
        );
        featureDisabled.value = false;
        featureMessage.value = "";
    } catch (err) {
        if (!silent) {
            handleKitchenError(err, "Не удалось загрузить доску станции");
        } else if (isKitchenToBeDisabled(err)) {
            handleKitchenError(err, "");
        }
    }
}

/**
 * @param {{ order_id: number|string, unit: { id: string, status?: string } }} row
 */
async function onCooked(row) {
    if (!session.value || isCutter.value) {
        return;
    }
    try {
        await actionApi.run(() =>
            markUnitCooked(row.order_id, row.unit.id, session.value.station_id),
        );
        toast.success("Приготовлено");
        await loadBoard(true);
    } catch (err) {
        handleKitchenError(err, "Не удалось отметить приготовление");
    }
}

/**
 * @param {{ order_id: number|string, unit: { id: string, status?: string } }} row
 */
async function onPacked(row) {
    if (!session.value || !isCutter.value) {
        return;
    }
    try {
        await actionApi.run(() =>
            markUnitPacked(row.order_id, row.unit.id, session.value.station_id),
        );
        toast.success("Упаковано");
        await loadBoard(true);
    } catch (err) {
        handleKitchenError(err, "Не удалось отметить упаковку");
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
    pollTimer = setInterval(() => loadBoard(true), POLL_MS);
}

/**
 * @param {string|undefined} status
 */
function statusVariant(status) {
    if (status === "assigned" || status === "cutting") {
        return "warning";
    }
    if (status === "cooked" || status === "packed") {
        return "success";
    }
    return "neutral";
}

watch(branchId, () => {
    if (session.value && branchId.value && session.value.branch_id !== branchId.value) {
        clearStationSession();
        session.value = null;
        board.value = null;
        stopPoll();
    }
});

onMounted(async () => {
    if (!auth.bootstrapped) {
        await auth.bootstrap();
    }
    if (session.value && branchId.value) {
        await loadBoard();
        restartPoll();
    }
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
            <p class="font-medium">Станции кухни недоступны</p>
            <p class="mt-1 text-amber-100/80">
                {{ featureMessage || "Режим as-is тикетов (KITCHEN_TOBE_MODE=off). Включи parallel|instead для станций." }}
            </p>
            <p class="mt-2 text-amber-100/70">
                Старая очередь тикетов по-прежнему в разделе «Очередь».
            </p>
        </div>

        <p v-if="!branchId" class="text-sm text-bo-muted">
            У сотрудника не указан филиал смены — станции недоступны.
        </p>

        <UiCard v-else-if="!session" title="Посадка на станцию">
            <p class="mb-4 text-sm text-bo-muted">
                Пилот станций (to-be): готовка и нарезка по автораздаче здесь. Классические тикеты —
                в разделе «Очередь».
            </p>
            <p class="mb-4 text-sm text-bo-muted">
                Войди по номеру аккаунта, выбери станцию и категорию смены. Категорию после посадки
                сменить нельзя — сначала «Уйти».
            </p>

            <div class="grid max-w-xl gap-4">
                <UiFormField label="Номер аккаунта" required>
                    <UiInput
                        v-model="claimForm.account_number"
                        placeholder="например 77"
                        :disabled="claimFormLocked"
                    />
                </UiFormField>
                <UiFormField label="Station ID" required>
                    <UiInput
                        v-model="claimForm.station_id"
                        type="number"
                        min="1"
                        step="1"
                        placeholder="1"
                        :disabled="claimFormLocked"
                    />
                </UiFormField>
                <UiFormField label="Категория" required>
                    <select
                        v-model="claimForm.category"
                        class="h-11 w-full border border-bo-border bg-black/30 px-3 text-sm text-bo-fg disabled:cursor-not-allowed disabled:opacity-50"
                        :disabled="claimFormLocked"
                    >
                        <option value="ordinary">Обычный</option>
                        <option value="hot">Горячий</option>
                        <option value="cutter">Нарезчик</option>
                    </select>
                </UiFormField>
                <div>
                    <UiButton :disabled="claimFormLocked" @click="onClaim">
                        Занять станцию
                    </UiButton>
                </div>
            </div>
        </UiCard>

        <template v-else>
            <UiCard :title="boardTitle">
                <template #actions>
                    <UiBadge :text="`#${session.station_id} · ${categoryLabel}`" variant="neutral" />
                </template>

                <p class="mb-3 text-sm text-bo-muted">
                    Пилот станций (to-be): готовка и нарезка здесь. Классические тикеты — в «Очередь».
                </p>

                <div class="mb-4 flex flex-wrap items-center justify-between gap-3 text-sm text-bo-muted">
                    <p>
                        Аккаунт
                        <span class="text-bo-fg">{{ session.account_number }}</span>
                        · филиал {{ session.branch_id }}
                    </p>
                    <UiButton :disabled="actionApi.loading || releasePending" @click="onRelease">
                        Уйти со станции
                    </UiButton>
                </div>

                <p v-if="boardApi.loading && !board" class="text-sm text-bo-muted">Загрузка доски…</p>

                <div v-else class="grid gap-8 lg:grid-cols-2">
                    <section>
                        <h3 class="mb-3 text-xs font-medium uppercase tracking-[0.1em] text-bo-muted">
                            {{ assignedSectionTitle }}
                        </h3>
                        <ul v-if="assigned.length > 0" class="space-y-2 text-sm">
                            <li
                                v-for="row in assigned"
                                :key="`${row.order_id}-${row.unit.id}`"
                                class="flex flex-wrap items-center justify-between gap-3 border border-bo-border bg-black/20 px-3 py-2"
                            >
                                <div>
                                    <div class="text-bo-fg">
                                        {{ row.unit.name || `Товар #${row.unit.product_id}` }}
                                    </div>
                                    <div class="mt-1 text-bo-muted">
                                        заказ #{{ row.order_id }}
                                        ·
                                        <UiBadge
                                            class="align-middle"
                                            :variant="statusVariant(row.unit.status)"
                                            :text="row.unit.status"
                                        />
                                    </div>
                                </div>
                                <UiButton
                                    v-if="!isCutter"
                                    :disabled="actionApi.loading"
                                    @click="onCooked(row)"
                                >
                                    Приготовлено
                                </UiButton>
                                <UiButton
                                    v-else
                                    :disabled="actionApi.loading"
                                    @click="onPacked(row)"
                                >
                                    Упаковано
                                </UiButton>
                            </li>
                        </ul>
                        <p v-else class="text-sm text-bo-muted">{{ assignedEmptyText }}</p>
                    </section>

                    <section>
                        <h3 class="mb-3 text-xs font-medium uppercase tracking-[0.1em] text-bo-muted">
                            {{ queueSectionTitle }}
                        </h3>
                        <ul v-if="queue.length > 0" class="space-y-2 text-sm">
                            <li
                                v-for="row in queue"
                                :key="`q-${row.order_id}-${row.unit.id}`"
                                class="border border-bo-border/60 bg-black/10 px-3 py-2 text-bo-muted"
                            >
                                <span class="text-bo-fg">
                                    {{ row.unit.name || `Товар #${row.unit.product_id}` }}
                                </span>
                                · заказ #{{ row.order_id }} · {{ row.unit.status }}
                            </li>
                        </ul>
                        <div v-else class="space-y-2 text-sm text-bo-muted">
                            <p>{{ queueEmptyText }}</p>
                            <p v-if="isCutter">
                                <RouterLink
                                    class="text-bo-accent underline-offset-2 hover:underline"
                                    :to="{ name: 'production-kitchen-orders' }"
                                >
                                    Открыть «Заказы кухни»
                                </RouterLink>
                            </p>
                        </div>
                    </section>
                </div>
            </UiCard>
        </template>
    </div>
</template>
