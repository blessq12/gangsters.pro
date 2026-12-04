<script setup>
import { computed, onMounted, reactive, ref } from "vue";
import {
    deleteCatalogTag,
    listCatalogTags,
    storeCatalogTag,
    updateCatalogTag,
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
import { isSystemEligibilityCode } from "../../../../shell/menu/eligibilityTags.js";

const toast = useToast();
const loadApi = useApi();
const saveApi = useApi();

const { searchQuery, page, perPage, total, pageItems, setItems, allItems } = useClientList({
    perPage: 20,
    getHaystack: (row) => `${row.code ?? ""} ${row.label ?? ""}`,
});

const modalOpen = ref(false);
const editingId = ref(null);
const editingSystem = ref(false);
const deleteTarget = ref(null);
const fieldErrors = reactive({});
const form = reactive({
    code: "",
    label: "",
    color: "#999999",
    sort_order: "0",
    is_active: true,
});

const columns = [
    { key: "code", label: "Код" },
    { key: "label", label: "Подпись" },
    { key: "color", label: "Цвет", width: "120px" },
    { key: "sort_order", label: "Порядок", width: "100px" },
    { key: "is_active", label: "Активен", width: "100px" },
    { key: "actions", label: "", width: "112px" },
];

const modalTitle = computed(() => (editingId.value ? "Редактировать тег" : "Новый тег"));
const confirmMessage = computed(() =>
    deleteTarget.value ? `Удалить тег «${deleteTarget.value.label}» из словаря?` : "",
);

function clearErrors() {
    Object.keys(fieldErrors).forEach((key) => {
        delete fieldErrors[key];
    });
}

async function load() {
    try {
        const payload = await loadApi.run(() => listCatalogTags());
        setItems(Array.isArray(payload?.items) ? payload.items : []);
    } catch (err) {
        toast.error(err instanceof Error ? err.message : "Не удалось загрузить теги");
    }
}

function openCreate() {
    editingId.value = null;
    editingSystem.value = false;
    clearErrors();
    form.code = "";
    form.label = "";
    form.color = "#999999";
    form.sort_order = String(allItems.value.length);
    form.is_active = true;
    modalOpen.value = true;
}

function openEdit(row) {
    editingId.value = row.id;
    editingSystem.value = isSystemEligibilityCode(row.code);
    clearErrors();
    form.code = row.code ?? "";
    form.label = row.label ?? "";
    form.color = row.color ?? "#999999";
    form.sort_order = String(row.sort_order ?? 0);
    form.is_active = Boolean(row.is_active);
    modalOpen.value = true;
}

function validate() {
    clearErrors();
    if (!String(form.code).trim()) {
        fieldErrors.code = "Обязательное поле";
    }
    if (!String(form.label).trim()) {
        fieldErrors.label = "Обязательное поле";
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
        code: form.code.trim(),
        label: form.label.trim(),
        color: form.color.trim() || "#999999",
        is_active: Boolean(form.is_active),
        sort_order: Number(form.sort_order),
    };
    try {
        await saveApi.run(() => (id ? updateCatalogTag(id, body) : storeCatalogTag(body)));
        toast.success(id ? "Сохранено" : "Создано");
        modalOpen.value = false;
        await load();
    } catch (err) {
        toast.error(err instanceof Error ? err.message : "Ошибка сохранения");
    }
}

function askDelete(row) {
    if (isSystemEligibilityCode(row?.code)) {
        toast.error(
            `Тег «${row.code}» системный. Удаление запрещено — можно только выключить.`,
        );
        return;
    }
    deleteTarget.value = row;
}

async function confirmDelete() {
    const target = deleteTarget.value;
    deleteTarget.value = null;
    if (!target) {
        return;
    }
    if (isSystemEligibilityCode(target.code)) {
        toast.error("Системный тег нельзя удалить.");
        return;
    }
    try {
        await deleteCatalogTag(target.id);
        toast.success("Удалено");
        await load();
    } catch (err) {
        toast.error(err instanceof Error ? err.message : "Не удалось удалить");
    }
}

onMounted(load);
</script>

<template>
    <UiCard title="Словарь тегов">
        <template #actions>
            <UiButton @click="openCreate">+ Тег</UiButton>
        </template>

        <p class="mb-4 text-sm text-bo-muted">
            Словарь сети. Системные теги (roll / hot / complement_pool / gift_pool / accompanying_pool)
            назначаются на карточке товара и управляют формированием заказа и кухней.
        </p>

        <div class="mb-4 max-w-md">
            <UiInput v-model="searchQuery" type="search" placeholder="Поиск по коду или подписи" />
        </div>

        <UiTable
            :columns="columns"
            :rows="pageItems"
            :loading="loadApi.loading"
            empty-text="Ничего не найдено"
        >
            <template #cell-color="{ value }">
                <span class="inline-flex items-center gap-2">
                    <span
                        class="inline-block h-4 w-4 border border-bo-border"
                        :style="{ backgroundColor: value }"
                    />
                    {{ value }}
                </span>
            </template>
            <template #cell-is_active="{ value }">
                <UiBadge :variant="value ? 'success' : 'neutral'" :text="value ? 'да' : 'нет'" />
            </template>
            <template #cell-code="{ row }">
                <span class="inline-flex items-center gap-2">
                    {{ row.code }}
                    <UiBadge
                        v-if="isSystemEligibilityCode(row.code)"
                        variant="warning"
                        text="system"
                    />
                </span>
            </template>
            <template #cell-actions="{ row }">
                <div class="flex flex-wrap gap-1">
                    <UiButton class="!h-9 !px-2.5" @click.stop="openEdit(row)">
                        <ShellIcon name="edit" class="h-4 w-4" />
                    </UiButton>
                    <UiButton
                        class="!h-9 !px-2.5"
                        :disabled="isSystemEligibilityCode(row.code)"
                        @click.stop="askDelete(row)"
                    >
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
                <UiFormField label="Код" required :error="fieldErrors.code">
                    <UiInput v-model="form.code" :disabled="editingSystem" />
                </UiFormField>
                <UiFormField label="Подпись" required :error="fieldErrors.label">
                    <UiInput v-model="form.label" />
                </UiFormField>
                <UiFormField label="Цвет">
                    <UiInput v-model="form.color" placeholder="#999999" />
                </UiFormField>
                <UiFormField label="Порядок" :error="fieldErrors.sort_order">
                    <UiInput v-model="form.sort_order" type="number" />
                </UiFormField>
                <UiToggle v-model="form.is_active" label-on="Активен" label-off="Выключен" />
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
            title="Удаление тега"
            :message="confirmMessage"
            @confirm="confirmDelete"
            @cancel="deleteTarget = null"
        />
    </UiCard>
</template>
