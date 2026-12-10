<script setup>
import { computed, onMounted, ref, watch } from "vue";
import { getSlaSummary } from "../../../api/analytics.js";
import { useApi } from "../../../shell/composables/useApi.js";
import { useDashboardPeriod } from "../../../shell/composables/useDashboardPeriod.js";
import { useToast } from "../../../shell/composables/useToast.js";
import DashboardMetricCard from "../../../shell/components/dashboard/DashboardMetricCard.vue";
import UiButton from "../../../shell/components/ui/UiButton.vue";
import UiCard from "../../../shell/components/ui/UiCard.vue";
import UiFormField from "../../../shell/components/ui/UiFormField.vue";
import UiInput from "../../../shell/components/ui/UiInput.vue";

const toast = useToast();
const summaryApi = useApi();
const { filters, presets, applyPreset, queryParams } = useDashboardPeriod();

const summary = ref(/** @type {Record<string, unknown>|null} */ (null));

const budgets = computed(() => ({
    order: Number(summary.value?.order_budget_minutes ?? 90),
    ticket: Number(summary.value?.ticket_budget_minutes ?? 30),
}));

async function load() {
    try {
        summary.value = await summaryApi.run(() => getSlaSummary(queryParams()));
    } catch (err) {
        summary.value = null;
        toast.error(err instanceof Error ? err.message : "Не удалось загрузить аналитику SLA");
    }
}

function onFilterCommit() {
    load();
}

onMounted(async () => {
    applyPreset("today");
    await load();
});

watch(
    () => [filters.from, filters.to],
    () => {
        /* period buttons call load explicitly */
    },
);
</script>

<template>
    <div class="mx-auto w-full max-w-7xl space-y-6 px-4 py-6 sm:px-6 lg:px-10 lg:py-10">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 class="text-2xl font-semibold tracking-tight text-bo-fg">Аналитика SLA</h1>
                <p class="mt-1 text-sm text-bo-muted">
                    Выпуски на кухню и укладки в бюджеты заказа ({{ budgets.order }} мин) и готовки
                    ({{ budgets.ticket }} мин). Данные из контекста Analytics.
                </p>
            </div>
        </div>

        <div class="bo-chip-scroll">
            <UiButton
                v-for="preset in presets"
                :key="preset.key"
                class="!h-9 !px-3"
                @click="
                    applyPreset(preset.key);
                    load();
                "
            >
                {{ preset.label }}
            </UiButton>
        </div>

        <div class="grid min-w-0 gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <UiFormField label="С" class="min-w-0">
                <UiInput v-model="filters.from" type="date" @change="onFilterCommit" />
            </UiFormField>
            <UiFormField label="По" class="min-w-0">
                <UiInput v-model="filters.to" type="date" @change="onFilterCommit" />
            </UiFormField>
        </div>

        <UiCard title="Выпуски и доставка">
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <DashboardMetricCard
                    label="Выпущено на кухню"
                    :value="Number(summary?.released_count ?? 0)"
                />
                <DashboardMetricCard
                    label="Доставлено"
                    :value="Number(summary?.delivered_count ?? 0)"
                />
                <DashboardMetricCard
                    label="Доставка вне SLA"
                    :value="Number(summary?.order_over_sla_count ?? 0)"
                />
                <DashboardMetricCard
                    label="Открытые вне SLA"
                    :value="Number(summary?.open_over_order_sla_count ?? 0)"
                />
            </div>
        </UiCard>

        <UiCard title="Готовка">
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                <DashboardMetricCard
                    label="Готовка вне SLA"
                    :value="Number(summary?.cook_over_sla_count ?? 0)"
                />
                <DashboardMetricCard
                    label="Бюджет заказа"
                    :value="`${budgets.order} мин`"
                />
                <DashboardMetricCard
                    label="Бюджет тикета"
                    :value="`${budgets.ticket} мин`"
                />
            </div>
        </UiCard>

        <p v-if="summaryApi.loading" class="text-sm text-bo-muted">Загрузка…</p>
    </div>
</template>
