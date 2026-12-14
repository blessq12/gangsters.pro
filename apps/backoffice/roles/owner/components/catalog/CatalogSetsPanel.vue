<script setup>
import { computed, onMounted, ref } from "vue";
import { useRouter } from "vue-router";
import { deleteCatalogSet, listCatalogSets } from "../../../../api/catalog.js";
import { useApi } from "../../../../shell/composables/useApi.js";
import { useClientList } from "../../../../shell/composables/useClientList.js";
import { useToast } from "../../../../shell/composables/useToast.js";
import ShellIcon from "../../../../shell/components/ShellIcon.vue";
import UiBadge from "../../../../shell/components/ui/UiBadge.vue";
import UiButton from "../../../../shell/components/ui/UiButton.vue";
import UiCard from "../../../../shell/components/ui/UiCard.vue";
import UiConfirmDialog from "../../../../shell/components/ui/UiConfirmDialog.vue";
import UiInput from "../../../../shell/components/ui/UiInput.vue";
import UiPagination from "../../../../shell/components/ui/UiPagination.vue";
import UiTable from "../../../../shell/components/ui/UiTable.vue";

const router = useRouter();
const toast = useToast();
const loadApi = useApi();

const { searchQuery, page, perPage, total, pageItems, setItems } = useClientList({
    perPage: 20,
    getHaystack: (row) => `${row.name ?? ""} ${row.slug ?? ""}`,
});

const deleteTarget = ref(null);

const columns = [
    { key: "name", label: "Название" },
    { key: "lines", label: "Состав", width: "100px" },
    { key: "status", label: "Статус", width: "110px" },
    { key: "actions", label: "", width: "112px" },
];

const confirmMessage = computed(() =>
    deleteTarget.value ? `Удалить набор «${deleteTarget.value.name}» из справочника?` : "",
);

async function load() {
    try {
        const setsPayload = await loadApi.run(() => listCatalogSets());
        setItems(Array.isArray(setsPayload?.items) ? setsPayload.items : []);
    } catch (err) {
        toast.error(err instanceof Error ? err.message : "Не удалось загрузить наборы");
    }
}

function openCreate() {
    router.push({ name: "owner-catalog-set", params: { id: "new" } });
}

function openEdit(row) {
    router.push({ name: "owner-catalog-set", params: { id: row.id } });
}

async function confirmDelete() {
    const target = deleteTarget.value;
    deleteTarget.value = null;
    if (!target) {
        return;
    }
    try {
        await deleteCatalogSet(target.id);
        toast.success("Удалено");
        await load();
    } catch (err) {
        toast.error(err instanceof Error ? err.message : "Не удалось удалить");
    }
}

onMounted(load);
</script>

<template>
    <UiCard title="Наборы сети">
        <template #actions>
            <UiButton @click="openCreate">+ Набор</UiButton>
        </template>

        <p class="mb-4 text-sm text-bo-muted">
            Состав и фото набора — на полноэкранной карточке. Цену смотри во вкладке «Цены наборов».
        </p>

        <div class="mb-4 max-w-md">
            <UiInput v-model="searchQuery" type="search" placeholder="Поиск по названию" />
        </div>

        <UiTable
            :columns="columns"
            :rows="pageItems"
            :loading="loadApi.loading"
            empty-text="Ничего не найдено"
            @row-click="openEdit"
        >
            <template #cell-lines="{ value }">{{ (value ?? []).length }} поз.</template>
            <template #cell-status="{ value }">
                <UiBadge
                    :variant="value === 'active' ? 'success' : 'neutral'"
                    :text="String(value)"
                />
            </template>
            <template #cell-actions="{ row }">
                <div class="flex flex-wrap gap-1">
                    <UiButton class="!h-9 !px-2.5" @click.stop="openEdit(row)">
                        <ShellIcon name="edit" class="h-4 w-4" />
                    </UiButton>
                    <UiButton class="!h-9 !px-2.5" @click.stop="deleteTarget = row">
                        <ShellIcon name="trash" class="h-4 w-4" />
                    </UiButton>
                </div>
            </template>
        </UiTable>

        <div class="mt-6">
            <UiPagination
                :page="page"
                :per-page="perPage"
                :total="total"
                @update:page="page = $event"
            />
        </div>

        <UiConfirmDialog
            :open="deleteTarget !== null"
            title="Удаление набора"
            :message="confirmMessage"
            @confirm="confirmDelete"
            @cancel="deleteTarget = null"
        />
    </UiCard>
</template>
