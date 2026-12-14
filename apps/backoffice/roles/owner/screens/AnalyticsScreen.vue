<script setup>
import { computed, onMounted, ref, watch } from "vue";
import { getOwnerAnalyticsSummary } from "../../../api/analytics.js";
import { useApi } from "../../../shell/composables/useApi.js";
import { useToast } from "../../../shell/composables/useToast.js";
import DashboardMetricCard from "../../../shell/components/dashboard/DashboardMetricCard.vue";
import UiButton from "../../../shell/components/ui/UiButton.vue";
import UiCard from "../../../shell/components/ui/UiCard.vue";
import { formatKopecks } from "../../../shell/domain/orderStage.js";
import OwnerBranchSelector from "../components/branch/OwnerBranchSelector.vue";
import { useOwnerBranchContext } from "../composables/useOwnerBranchContext.js";

const toast = useToast();
const summaryApi = useApi();
const { selectedBranchId, ensureLoaded } = useOwnerBranchContext();

/** @type {import('vue').Ref<'yesterday'|'last_week'|'last_month'|'quarter'>} */
const period = ref("yesterday");

/** @type {import('vue').Ref<Record<string, unknown>|null>} */
const summary = ref(null);

const presets = [
    { key: "yesterday", label: "Вчера" },
    { key: "last_week", label: "Прошлая неделя" },
    { key: "last_month", label: "Прошлый месяц" },
    { key: "quarter", label: "Прошлый квартал" },
];

const volume = computed(() => summary.value?.volume ?? {});
const money = computed(() => summary.value?.money ?? {});
const outcomes = computed(() => summary.value?.outcomes ?? {});
const mix = computed(() => summary.value?.mix ?? {});
const sla = computed(() => summary.value?.sla ?? {});
const periodMeta = computed(() => summary.value?.period ?? {});

function formatRate(rate) {
    const n = Number(rate ?? 0);
    if (!Number.isFinite(n)) {
        return "0%";
    }
    return `${(n * 100).toFixed(n > 0 && n < 0.001 ? 2 : 1)}%`;
}

function formatMinutes(value) {
    if (value == null || value === "") {
        return "—";
    }
    const n = Number(value);
    if (!Number.isFinite(n)) {
        return "—";
    }
    return `${n} мин`;
}

function formatPeriodRange() {
    const from = periodMeta.value?.from;
    const to = periodMeta.value?.to;
    if (!from || !to) {
        return "";
    }
    const a = new Date(String(from));
    const b = new Date(String(to));
    if (Number.isNaN(a.getTime()) || Number.isNaN(b.getTime())) {
        return "";
    }
    const fmt = (d) =>
        `${String(d.getDate()).padStart(2, "0")}.${String(d.getMonth() + 1).padStart(2, "0")}.${d.getFullYear()}`;
    return `${fmt(a)} — ${fmt(b)}`;
}

async function load() {
    try {
        const branchId = selectedBranchId.value;
        summary.value = await summaryApi.run(() =>
            getOwnerAnalyticsSummary({
                period: period.value,
                branch_id: branchId || undefined,
            }),
        );
    } catch (err) {
        summary.value = null;
        toast.error(err instanceof Error ? err.message : "Не удалось загрузить аналитику");
    }
}

function selectPeriod(key) {
    period.value = key;
    load();
}

watch(selectedBranchId, () => {
    load();
});

onMounted(async () => {
    await ensureLoaded();
    await load();
});
</script>

<template>
    <div class="mx-auto w-full max-w-7xl space-y-4 px-4 py-5 sm:px-6 lg:px-10 lg:py-7">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-lg font-semibold tracking-tight text-bo-fg">Аналитика</h1>
                <p class="mt-1 text-sm text-bo-muted">
                    Объём, деньги и сроки по закрытым периодам. Без себестоимости и программы
                    лояльности.
                </p>
                <p v-if="formatPeriodRange()" class="mt-0.5 text-xs text-bo-muted">
                    {{ formatPeriodRange() }}
                    <span> · по часовому поясу приложения</span>
                </p>
            </div>
            <OwnerBranchSelector />
        </div>

        <div class="bo-chip-scroll">
            <UiButton
                v-for="preset in presets"
                :key="preset.key"
                class="!h-9 !px-3"
                :class="period === preset.key ? '!border-bo-accent !bg-bo-accent/15' : ''"
                @click="selectPeriod(preset.key)"
            >
                {{ preset.label }}
            </UiButton>
        </div>

        <p v-if="summaryApi.loading" class="text-sm text-bo-muted">Загрузка…</p>

        <template v-else-if="summary">
            <UiCard title="Объём и деньги">
                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <DashboardMetricCard
                        label="Заказов"
                        hint="Сколько заказов создано в выбранном периоде."
                        :value="Number(volume.orders_count ?? 0)"
                    />
                    <DashboardMetricCard
                        label="Оборот"
                        hint="Сумма чеков всех заказов периода (включая отменённые)."
                        :value="formatKopecks(money.gmv_kopecks)"
                    />
                    <DashboardMetricCard
                        label="Средний чек"
                        hint="Оборот, делённый на число заказов. Пусто, если заказов не было."
                        :value="
                            money.average_check_kopecks == null
                                ? '—'
                                : formatKopecks(money.average_check_kopecks)
                        "
                    />
                    <DashboardMetricCard
                        label="Плата за доставку"
                        hint="Сумма стоимости доставки по заказам периода."
                        :value="formatKopecks(money.delivery_fee_kopecks)"
                    />
                </div>
            </UiCard>

            <UiCard title="Отмены и списания">
                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <DashboardMetricCard
                        label="Отмены"
                        hint="Заказы в статусе «отменён»."
                        :value="Number(outcomes.cancelled_count ?? 0)"
                    />
                    <DashboardMetricCard
                        label="Доля отмен"
                        hint="Отмены относительно всех заказов периода."
                        :value="formatRate(outcomes.cancelled_rate)"
                    />
                    <DashboardMetricCard
                        label="Списания"
                        hint="Заказы в статусе «списан» (не вручили клиенту)."
                        :value="Number(outcomes.written_off_count ?? 0)"
                    />
                    <DashboardMetricCard
                        label="Доля списаний"
                        hint="Списания относительно всех заказов периода."
                        :value="formatRate(outcomes.written_off_rate)"
                    />
                </div>
            </UiCard>

            <UiCard title="Состав каналов">
                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <DashboardMetricCard
                        label="Сразу"
                        hint="Заказы без слота времени (готовят как можно скорее)."
                        :value="Number(mix.asap_count ?? 0)"
                    />
                    <DashboardMetricCard
                        label="Предзаказ"
                        hint="Заказы со слотом на будущее (есть время подачи)."
                        :value="Number(mix.preorder_count ?? 0)"
                    />
                    <DashboardMetricCard
                        label="Самовывоз"
                        hint="Клиент забирает сам."
                        :value="Number(mix.pickup_count ?? 0)"
                    />
                    <DashboardMetricCard
                        label="Курьер"
                        hint="Доставка курьером."
                        :value="Number(mix.courier_count ?? 0)"
                    />
                </div>
            </UiCard>

            <UiCard title="Сроки и цикл">
                <p class="mb-3 text-xs text-bo-muted">
                    По отметкам этапов на заказе. Норматив исполнения:
                    {{ Number(sla.order_budget_minutes ?? 90) }} мин, готовки:
                    {{ Number(sla.cook_budget_minutes ?? 30) }} мин. Если выборки нет — «—».
                </p>
                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    <DashboardMetricCard
                        label="Средний цикл"
                        hint="От создания заказа до доставки (только доставленные)."
                        :value="formatMinutes(sla.average_cycle_minutes)"
                    />
                    <DashboardMetricCard
                        label="До подтверждения"
                        hint="От создания до первого подтверждения / выпуска на кухню."
                        :value="formatMinutes(sla.average_confirm_minutes)"
                    />
                    <DashboardMetricCard
                        label="Готовка"
                        hint="От старта готовки до статуса «готов»."
                        :value="formatMinutes(sla.average_cook_minutes)"
                    />
                    <DashboardMetricCard
                        label="Исполнение сверх нормы"
                        hint="Доставленные, у которых от выпуска до вручения дольше норматива."
                        :value="Number(sla.fulfillment_over_sla_count ?? 0)"
                    />
                    <DashboardMetricCard
                        label="Готовка сверх нормы"
                        hint="Заказы, где готовка длилась дольше норматива."
                        :value="Number(sla.cook_over_sla_count ?? 0)"
                    />
                    <DashboardMetricCard
                        label="В выборке цикла"
                        hint="Сколько доставленных заказов попало в расчёт среднего цикла."
                        :value="Number(sla.sample_cycle_count ?? 0)"
                    />
                </div>
            </UiCard>
        </template>

        <p v-else class="text-sm text-bo-muted">Нет данных за выбранный период.</p>
    </div>
</template>
