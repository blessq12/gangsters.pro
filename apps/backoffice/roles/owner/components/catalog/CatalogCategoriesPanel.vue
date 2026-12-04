<script setup>
import { computed, onMounted, reactive, ref } from "vue";
import {
    deleteCatalogCategory,
    listCatalogCategories,
    storeCatalogCategory,
    updateCatalogCategory,
} from "../../../../api/catalog.js";
import { useApi } from "../../../../shell/composables/useApi.js";
import { useClientList } from "../../../../shell/composables/useClientList.js";
import { useToast } from "../../../../shell/composables/useToast.js";
import ShellIcon from "../../../../shell/components/ShellIcon.vue";
import UiBadge from "../../../../shell/components/ui/UiBadge.vue";
import UiButton from "../../../../shell/components/ui/UiButton.vue";
import UiCard from "../../../../shell/components/ui/UiCard.vue";
import UiConfirmDialog from "../../../../shell/components/ui/UiConfirmDialog.vue";
import UiFormField from "../../../../shell/components/ui/UiFormField.vue";
import UiInput from "../../../../shell/components/ui/UiInput.vue";
import UiModal from "../../../../shell/components/ui/UiModal.vue";
import UiPagination from "../../../../shell/components/ui/UiPagination.vue";
import UiTable from "../../../../shell/components/ui/UiTable.vue";
import UiToggle from "../../../../shell/components/ui/UiToggle.vue";

const toast = useToast();
const loadApi = useApi();
const saveApi = useApi();

const { searchQuery, page, perPage, total, pageItems, setItems, allItems } = useClientList({
    perPage: 20,
    getHaystack: (row) => `${row.name ?? ""} ${row.slug ?? ""}`,
});

const modalOpen = ref(false);
const editingId = ref(null);
const deleteTarget = ref(null);
const fieldErrors = reactive({});
const form = reactive({
    name: "",
    slug: "",
    sort_order: "0",
    is_active: true,
});

const columns = [
    { key: "name", label: "Название" },
    { key: "sort_order", label: "Порядок", width: "100px" },
    { key: "is_active", label: "Активна", width: "100px" },
    { key: "actions", label: "", width: "112px" },
];

const modalTitle = computed(() =>
    editingId.value ? "Редактировать категорию" : "Новая категория",
);
const confirmMessage = computed(() =>
    deleteTarget.value ? `Удалить категорию «${deleteTarget.value.name}» из справочника?` : "",
);

function clearErrors() {
    Object.keys(fieldErrors).forEach((key) => {
        delete fieldErrors[key];
    });
}

async function load() {
    try {
        const payload = await loadApi.run(() => listCatalogCategories());
        setItems(Array.isArray(payload?.items) ? payload.items : []);
    } catch (err) {
        toast.error(err instanceof Error ? err.message : "Не удалось загрузить категории");
    }
}

function openCreate() {
    editingId.value = null;
    clearErrors();
    form.name = "";
    form.slug = "";
    form.sort_order = String(allItems.value.length);
    form.is_active = true;
    modalOpen.value = true;
}

function openEdit(row) {
    editingId.value = row.id;
    clearErrors();
    form.name = row.name ?? "";
    form.slug = row.slug ?? "";
    form.sort_order = String(row.sort_order ?? 0);
    form.is_active = Boolean(row.is_active);
    modalOpen.value = true;
}

function validate() {
    clearErrors();
    if (!String(form.name).trim()) {
        fieldErrors.name = "Обязательное поле";
    }
    const order = Number(form.sort_order);
    if (form.sort_order === "" || !Number.isInteger(order) || order < 0) {
        fieldErrors.sort_order = "Целое число ≥ 0";
    }
    return Object.keys(fieldErrors).length === 0;
}

async function save() {
    if (!validate()) {
        toast.error("Проверьте поля");
        return;
    }
    const id = editingId.value;
    const body = {
        name: form.name.trim(),
        slug: form.slug.trim() || null,
        sort_order: Number(form.sort_order),
        is_active: Boolean(form.is_active),
        role: null,
    };
    try {
        await saveApi.run(() =>
            id ? updateCatalogCategory(id, body) : storeCatalogCategory(body),
        );
        toast.success(id ? "Сохранено" : "Создано");
        modalOpen.value = false;
        await load();
    } catch (err) {
        toast.error(err instanceof Error ? err.message : "Ошибка сохранения");
    }
}

async function confirmDelete() {
    const target = deleteTarget.value;
    deleteTarget.value = null;
    if (!target) {
        return;
    }
    try {
        await deleteCatalogCategory(target.id);
        toast.success("Удалено");
        await load();
    } catch (err) {
        toast.error(err instanceof Error ? err.message : "Не удалось удалить");
    }
}

onMounted(load);
</script>

<template>
    <UiCard title="Категории сети">
        <template #actions>
            <UiButton @click="openCreate">+ Категория</UiButton>
        </template>

        <p class="mb-4 text-sm text-bo-muted">
            Группировка витрины сети, не акции. Пулы gift/complement — через теги на товаре.
        </p>

        <div class="mb-4 max-w-md">
            <UiInput v-model="searchQuery" type="search" placeholder="Поиск по названию" />
        </div>

        <UiTable
            :columns="columns"
            :rows="pageItems"
            :loading="loadApi.loading"
            empty-text="Ничего не найдено"
        >
            <template #cell-is_active="{ value }">
                <UiBadge :variant="value ? 'success' : 'neutral'" :text="value ? 'да' : 'нет'" />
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

        <UiModal :open="modalOpen" :title="modalTitle" @close="modalOpen = false">
            <div class="space-y-5">
                <UiFormField label="Название" required :error="fieldErrors.name">
                    <UiInput v-model="form.name" />
                </UiFormField>
                <UiFormField label="Slug">
                    <UiInput v-model="form.slug" placeholder="авто из названия" />
                </UiFormField>
                <UiFormField label="Порядок" :error="fieldErrors.sort_order">
                    <UiInput v-model="form.sort_order" type="number" />
                </UiFormField>
                <UiToggle v-model="form.is_active" label-on="Активна" label-off="Выключена" />
            </div>
            <template #footer>
                <UiButton class="!bg-white/10 !text-bo-fg" @click="modalOpen = false">
                    Отмена
                </UiButton>
                <UiButton :disabled="saveApi.loading" @click="save">Сохранить</UiButton>
            </template>
        </UiModal>

        <UiConfirmDialog
            :open="deleteTarget !== null"
            title="Удаление категории"
            :message="confirmMessage"
            @confirm="confirmDelete"
            @cancel="deleteTarget = null"
        />
    </UiCard>
</template>
