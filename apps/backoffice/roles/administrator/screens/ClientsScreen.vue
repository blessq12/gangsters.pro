<script setup>
import { onMounted, ref, watch } from "vue";
import { useRouter } from "vue-router";
import { listClients } from "../../../api/clients.js";
import { useApi } from "../../../shell/composables/useApi.js";
import { useBranchChoice } from "../../../shell/composables/useBranchChoice.js";
import { usePagedList } from "../../../shell/composables/usePagedList.js";
import { useToast } from "../../../shell/composables/useToast.js";
import {
    formatDaysSinceLastOrderRu,
    formatSinceRegistrationRu,
} from "../../../shell/domain/relativeTimeRu.js";
import UiCard from "../../../shell/components/ui/UiCard.vue";
import UiPagination from "../../../shell/components/ui/UiPagination.vue";
import UiTable from "../../../shell/components/ui/UiTable.vue";

const router = useRouter();
const toast = useToast();
const listApi = useApi();
const { page, perPage, total, items: rows, offset, resetPage, applyPayload } = usePagedList();
const { branches, load: loadBranches, branchLabel } = useBranchChoice();

const q = ref("");
const branchFilter = ref("");
const activityFilter = ref("");

const ACTIVITY_OPTIONS = [
    { value: "", label: "Любая активность" },
    { value: "active", label: "Активные (30 дн.)" },
    { value: "inactive", label: "Неактивные" },
];

const columns = [
    { key: "name", label: "Клиент" },
    { key: "phone", label: "Телефон", width: "140px" },
    { key: "email", label: "Email", truncate: true },
    { key: "default_address", label: "Адрес", truncate: true },
    { key: "orders_count", label: "Заказов", width: "88px", align: "right" },
    { key: "last_order_ago", label: "С последнего заказа", width: "160px" },
    { key: "registered_ago", label: "С регистрации", width: "140px" },
];

async function load() {
    try {
        const payload = await listApi.run(() =>
            listClients({
                offset: offset.value,
                limit: perPage,
                q: q.value.trim() || undefined,
                branch_id: branchFilter.value || undefined,
                activity: activityFilter.value || undefined,
            }),
        );
        applyPayload(payload, (client) => ({
            id: client.id,
            name: client.name || "—",
            phone: client.phone || "—",
            email: client.email || "—",
            default_address: client.default_address || "—",
            orders_count: Number(client.orders_count ?? 0),
            last_order_ago: formatDaysSinceLastOrderRu(client.last_order_at),
            registered_ago: formatSinceRegistrationRu(client.created_at),
            _raw: client,
        }));
    } catch (err) {
        toast.error(err instanceof Error ? err.message : "Не удалось загрузить клиентов");
    }
}

/**
 * @param {{ id: number|string }} row
 */
function openClient(row) {
    router.push({ name: "administrator-client", params: { id: String(row.id) } });
}

let searchTimer = null;
watch(q, () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => {
        resetPage();
        load();
    }, 300);
});

watch([branchFilter, activityFilter], () => {
    resetPage();
    load();
});

watch(page, load);
onMounted(async () => {
    await loadBranches();
    await load();
});
</script>

<template>
    <div class="mx-auto w-full max-w-7xl space-y-8 px-4 py-6 sm:px-6 lg:px-10 lg:py-10">
        <UiCard title="Клиенты">
            <div class="mb-6 flex min-w-0 flex-wrap items-center gap-2">
                <input
                    v-model="q"
                    type="search"
                    class="h-11 min-w-0 w-full max-w-md border border-bo-border bg-bo-field px-3 text-sm text-bo-fg transition-colors placeholder:text-bo-muted/60 hover:border-bo-border-strong focus:border-bo-accent focus:outline-none"
                    placeholder="Поиск: имя / телефон / email"
                    aria-label="Поиск клиентов"
                />
                <select
                    v-model="branchFilter"
                    class="h-11 w-full max-w-[12rem] border border-bo-border bg-bo-field px-3 text-sm text-bo-fg transition-colors hover:border-bo-border-strong focus:border-bo-accent focus:outline-none"
                    aria-label="Филиал"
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
                    v-model="activityFilter"
                    class="h-11 w-full max-w-[12rem] border border-bo-border bg-bo-field px-3 text-sm text-bo-fg transition-colors hover:border-bo-border-strong focus:border-bo-accent focus:outline-none"
                    aria-label="Активность"
                >
                    <option
                        v-for="item in ACTIVITY_OPTIONS"
                        :key="item.value || 'any'"
                        :value="item.value"
                    >
                        {{ item.label }}
                    </option>
                </select>
            </div>

            <UiTable
                :columns="columns"
                :rows="rows"
                :loading="listApi.loading"
                empty-text="Нет клиентов"
                @row-click="openClient"
            />

            <div class="mt-6">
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
