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
    { key: "quarter", label: "Квартал" },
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
                    Объём, деньги и SLA по закрытым срезам. Без себестоимости и лояльности.
                </p>
                <p v-if="formatPeriodRange()" class="mt-0.5 text-xs text-bo-muted">
                    {{ formatPeriodRange() }}
                    <span v-if="periodMeta.timezone"> · {{ periodMeta.timezone }}</span>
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
                        :value="Number(volume.orders_count ?? 0)"
                    />
                    <DashboardMetricCard
                        label="GMV"
                        :value="formatKopecks(money.gmv_kopecks)"
                    />
                    <DashboardMetricCard
                        label="Средний чек"
                        :value="
                            money.average_check_kopecks == null
                                ? '—'
                                : formatKopecks(money.average_check_kopecks)
                        "
                    />
                    <DashboardMetricCard
                        label="Доставка (сумма)"
                        :value="formatKopecks(money.delivery_fee_kopecks)"
                    />
                </div>
            </UiCard>

            <UiCard title="Отмены и списания">
                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <DashboardMetricCard
                        label="Отмены"
                        :value="Number(outcomes.cancelled_count ?? 0)"
                    />
                    <DashboardMetricCard
                        label="Доля отмен"
                        :value="formatRate(outcomes.cancelled_rate)"
                    />
                    <DashboardMetricCard
                        label="Списания"
                        :value="Number(outcomes.written_off_count ?? 0)"
                    />
                    <DashboardMetricCard
                        label="Доля списаний"
                        :value="formatRate(outcomes.written_off_rate)"
                    />
                </div>
            </UiCard>

            <UiCard title="Микс каналов">
                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <DashboardMetricCard label="ASAP" :value="Number(mix.asap_count ?? 0)" />
                    <DashboardMetricCard
                        label="Предзаказ"
                        :value="Number(mix.preorder_count ?? 0)"
                    />
                    <DashboardMetricCard
                        label="Самовывоз"
                        :value="Number(mix.pickup_count ?? 0)"
                    />
                    <DashboardMetricCard
                        label="Курьер"
                        :value="Number(mix.courier_count ?? 0)"
                    />
                </div>
            </UiCard>

            <UiCard title="SLA и цикл">
                <p class="mb-3 text-xs text-bo-muted">
                    По phase_marks заказа. Бюджеты: {{ Number(sla.order_budget_minutes ?? 90) }} мин
                    fulfillment /
                    {{ Number(sla.cook_budget_minutes ?? 30) }} мин готовка. Без выборки — «—».
                </p>
                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    <DashboardMetricCard
                        label="Средний цикл"
                        :value="formatMinutes(sla.average_cycle_minutes)"
                    />
                    <DashboardMetricCard
                        label="До confirm"
                        :value="formatMinutes(sla.average_confirm_minutes)"
                    />
                    <DashboardMetricCard
                        label="Готовка"
                        :value="formatMinutes(sla.average_cook_minutes)"
                    />
                    <DashboardMetricCard
                        label="Fulfillment вне SLA"
                        :value="Number(sla.fulfillment_over_sla_count ?? 0)"
                    />
                    <DashboardMetricCard
                        label="Готовка вне SLA"
                        :value="Number(sla.cook_over_sla_count ?? 0)"
                    />
                    <DashboardMetricCard
                        label="Выборка цикла"
                        :value="Number(sla.sample_cycle_count ?? 0)"
                    />
                </div>
            </UiCard>
        </template>

        <p v-else class="text-sm text-bo-muted">Нет данных за выбранный срез.</p>
    </div>
</template>
