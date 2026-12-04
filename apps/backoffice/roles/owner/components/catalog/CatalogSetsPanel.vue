<script setup>
import { computed, onMounted, reactive, ref } from "vue";
import {
    deleteCatalogSet,
    listCatalogSets,
    storeCatalogSet,
    updateCatalogSet,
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
import { fetchAllProducts } from "../../composables/fetchAllProducts.js";

const toast = useToast();
const loadApi = useApi();
const saveApi = useApi();

const { searchQuery, page, perPage, total, pageItems, setItems } = useClientList({
    perPage: 20,
    getHaystack: (row) => `${row.name ?? ""} ${row.slug ?? ""}`,
});

const products = ref([]);
const modalOpen = ref(false);
const editingId = ref(null);
const deleteTarget = ref(null);
const addProductId = ref("");
const addSizeCode = ref("");
const fieldErrors = reactive({});
const form = reactive({
    name: "",
    slug: "",
    description: "",
    isActive: true,
    /** @type {Array<{ catalog_item_id: number, quantity: string, size_code: string|null }>} */
    lines: [],
});

const columns = [
    { key: "name", label: "Название" },
    { key: "lines", label: "Состав", width: "100px" },
    { key: "status", label: "Статус", width: "110px" },
    { key: "actions", label: "", width: "112px" },
];

const modalTitle = computed(() => (editingId.value ? "Редактировать набор" : "Новый набор"));
const confirmMessage = computed(() =>
    deleteTarget.value ? `Удалить набор «${deleteTarget.value.name}» из справочника?` : "",
);

const productNameById = computed(
    () => new Map(products.value.map((item) => [Number(item.id), item.name])),
);

const availableProducts = computed(() => products.value);

const addProductSizes = computed(() => {
    const product = products.value.find((item) => Number(item.id) === Number(addProductId.value));
    return Array.isArray(product?.size_grid)
        ? product.size_grid.filter((row) => row?.is_active !== false)
        : [];
});

function productName(id) {
    return productNameById.value.get(Number(id)) ?? `Товар #${id}`;
}

function productSizes(id) {
    const product = products.value.find((item) => Number(item.id) === Number(id));
    return Array.isArray(product?.size_grid)
        ? product.size_grid.filter((row) => row?.is_active !== false)
        : [];
}

function lineLabel(line) {
    const base = productName(line.catalog_item_id);
    return line.size_code ? `${base} · ${line.size_code}` : base;
}

function clearErrors() {
    Object.keys(fieldErrors).forEach((key) => {
        delete fieldErrors[key];
    });
}

async function load() {
    try {
        const [setsPayload, allProducts] = await loadApi.run(() =>
            Promise.all([listCatalogSets(), fetchAllProducts()]),
        );
        setItems(Array.isArray(setsPayload?.items) ? setsPayload.items : []);
        products.value = allProducts;
    } catch (err) {
        toast.error(err instanceof Error ? err.message : "Не удалось загрузить наборы");
    }
}

function openCreate() {
    editingId.value = null;
    clearErrors();
    addProductId.value = "";
    addSizeCode.value = "";
    form.name = "";
    form.slug = "";
    form.description = "";
    form.isActive = true;
    form.lines = [];
    modalOpen.value = true;
}

function openEdit(row) {
    editingId.value = row.id;
    clearErrors();
    addProductId.value = "";
    addSizeCode.value = "";
    form.name = row.name ?? "";
    form.slug = row.slug ?? "";
    form.description = row.description ?? "";
    form.isActive = row.status === "active";
    form.lines = (row.lines ?? []).map((line) => ({
        catalog_item_id: Number(line.catalog_item_id),
        quantity: String(line.quantity),
        size_code: line.size_code != null && String(line.size_code) !== "" ? String(line.size_code) : null,
    }));
    modalOpen.value = true;
}

function addLine() {
    const id = Number(addProductId.value);
    if (!id) {
        return;
    }
    const sizes = productSizes(id);
    let sizeCode = addSizeCode.value ? String(addSizeCode.value) : null;
    if (sizes.length > 0) {
        if (!sizeCode) {
            fieldErrors.lines = "Выбери размер для товара с сеткой";
            return;
        }
    } else {
        sizeCode = null;
    }
    form.lines.push({ catalog_item_id: id, quantity: "1", size_code: sizeCode });
    addProductId.value = "";
    addSizeCode.value = "";
}

function removeLine(index) {
    form.lines.splice(index, 1);
}

function validate() {
    clearErrors();
    if (!String(form.name).trim()) {
        fieldErrors.name = "Обязательное поле";
    }
    if (form.lines.length === 0) {
        fieldErrors.lines = "Добавь хотя бы один товар";
    } else if (
        form.lines.some(
            (line) => !Number.isInteger(Number(line.quantity)) || Number(line.quantity) < 1,
        )
    ) {
        fieldErrors.lines = "Количество — целое число ≥ 1";
    } else if (
        form.lines.some((line) => {
            const sizes = productSizes(line.catalog_item_id);
            return sizes.length > 0 && !line.size_code;
        })
    ) {
        fieldErrors.lines = "Для товаров с сеткой размеров нужен size_code";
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
        description: form.description.trim() || null,
        status: form.isActive ? "active" : "archived",
        lines: form.lines.map((line) => ({
            catalog_item_id: line.catalog_item_id,
            quantity: Number(line.quantity),
            size_code: line.size_code ?? null,
        })),
    };
    try {
        await saveApi.run(() => (id ? updateCatalogSet(id, body) : storeCatalogSet(body)));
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
            Состав набора общий для сети. Цену и продажу смотри в режиме «Филиал».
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

        <UiModal :open="modalOpen" :title="modalTitle" @close="modalOpen = false">
            <div class="space-y-5">
                <UiFormField label="Название" required :error="fieldErrors.name">
                    <UiInput v-model="form.name" />
                </UiFormField>
                <UiFormField label="Slug">
                    <UiInput v-model="form.slug" placeholder="авто из названия" />
                </UiFormField>
                <UiFormField label="Описание">
                    <UiInput v-model="form.description" />
                </UiFormField>
                <UiToggle v-model="form.isActive" label-on="Активен" label-off="В архиве" />

                <div class="space-y-3">
                    <div class="text-sm font-medium text-bo-fg">Состав</div>
                    <p v-if="fieldErrors.lines" class="text-sm text-bo-danger">
                        {{ fieldErrors.lines }}
                    </p>
                    <div
                        v-for="(line, index) in form.lines"
                        :key="`${line.catalog_item_id}-${index}`"
                        class="flex flex-wrap items-center gap-2"
                    >
                        <span class="min-w-0 flex-1 text-sm">{{ lineLabel(line) }}</span>
                        <select
                            v-if="productSizes(line.catalog_item_id).length > 0"
                            v-model="line.size_code"
                            class="h-11 min-w-[8rem] border border-bo-border bg-bo-bg px-3 text-sm"
                        >
                            <option
                                v-for="size in productSizes(line.catalog_item_id)"
                                :key="size.code"
                                :value="String(size.code)"
                            >
                                {{ size.label || size.code }}
                            </option>
                        </select>
                        <UiInput v-model="line.quantity" type="number" class="!w-24" />
                        <UiButton class="!h-9 !px-2.5" @click="removeLine(index)">
                            <ShellIcon name="trash" class="h-4 w-4" />
                        </UiButton>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <select
                            v-model="addProductId"
                            class="h-11 min-w-[12rem] flex-1 border border-bo-border bg-bo-bg px-3 text-sm text-bo-fg"
                            @change="addSizeCode = ''"
                        >
                            <option value="">Товар…</option>
                            <option
                                v-for="item in availableProducts"
                                :key="item.id"
                                :value="String(item.id)"
                            >
                                {{ item.name }}
                            </option>
                        </select>
                        <select
                            v-if="addProductSizes.length > 0"
                            v-model="addSizeCode"
                            class="h-11 min-w-[8rem] border border-bo-border bg-bo-bg px-3 text-sm"
                        >
                            <option value="">Размер…</option>
                            <option
                                v-for="size in addProductSizes"
                                :key="size.code"
                                :value="String(size.code)"
                            >
                                {{ size.label || size.code }}
                            </option>
                        </select>
                        <UiButton
                            :disabled="!addProductId || (addProductSizes.length > 0 && !addSizeCode)"
                            @click="addLine"
                        >
                            Добавить
                        </UiButton>
                    </div>
                </div>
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
            title="Удаление набора"
            :message="confirmMessage"
            @confirm="confirmDelete"
            @cancel="deleteTarget = null"
        />
    </UiCard>
</template>
