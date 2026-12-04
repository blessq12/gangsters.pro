<script setup>
import { computed, onMounted, reactive, ref, watch } from "vue";
import { listCatalogCategories, listCatalogSets } from "../../../../api/catalog.js";
import {
    deleteBranchCategory,
    listBranchCategories,
    listBranchSets,
    reorderBranchCategories,
    replaceBranchCategoryItems,
    upsertBranchCategoryPlacement,
} from "../../../../api/company.js";
import { useApi } from "../../../../shell/composables/useApi.js";
import { useToast } from "../../../../shell/composables/useToast.js";
import ShellIcon from "../../../../shell/components/ShellIcon.vue";
import UiBadge from "../../../../shell/components/ui/UiBadge.vue";
import UiButton from "../../../../shell/components/ui/UiButton.vue";
import UiCard from "../../../../shell/components/ui/UiCard.vue";
import UiConfirmDialog from "../../../../shell/components/ui/UiConfirmDialog.vue";
import UiFormField from "../../../../shell/components/ui/UiFormField.vue";
import UiInput from "../../../../shell/components/ui/UiInput.vue";
import UiModal from "../../../../shell/components/ui/UiModal.vue";
import UiToggle from "../../../../shell/components/ui/UiToggle.vue";
import { fetchAllProducts } from "../../composables/fetchAllProducts.js";
import { useOwnerBranchContext } from "../../composables/useOwnerBranchContext.js";

defineProps({
    embedded: { type: Boolean, default: false },
});

const toast = useToast();
const loadApi = useApi();
const saveApi = useApi();
const reorderApi = useApi();
const { selectedBranchId, ensureLoaded } = useOwnerBranchContext();

const placements = ref([]);
const catalogCategories = ref([]);
const products = ref([]);
const sets = ref([]);
const addCategoryId = ref("");

const modalOpen = ref(false);
const editing = ref(null);
const deleteTarget = ref(null);
const addKey = ref("");
const form = reactive({
    sort_order: "0",
    is_included: true,
    /** @type {Array<{ entry_kind: 'product'|'set', entry_id: number }>} */
    items: [],
});

const placedIds = computed(() => new Set(placements.value.map((row) => Number(row.id))));

const availableCatalogCategories = computed(() =>
    catalogCategories.value.filter((row) => !placedIds.value.has(Number(row.id))),
);

const entryOptions = computed(() => [
    ...products.value.map((item) => ({
        key: `product:${item.id}`,
        entry_kind: "product",
        entry_id: Number(item.id),
        label: `Товар: ${item.name}`,
    })),
    ...sets.value.map((item) => ({
        key: `set:${item.id}`,
        entry_kind: "set",
        entry_id: Number(item.id),
        label: `Набор: ${item.name}`,
    })),
]);

const optionByKey = computed(
    () => new Map(entryOptions.value.map((option) => [option.key, option])),
);

const availableOptions = computed(() => {
    const used = new Set(form.items.map((item) => `${item.entry_kind}:${item.entry_id}`));
    return entryOptions.value.filter((option) => !used.has(option.key));
});

const confirmMessage = computed(() =>
    deleteTarget.value
        ? `Убрать «${deleteTarget.value.name}» из витрины филиала? Справочник не удалится.`
        : "",
);

function itemLabel(item) {
    return (
        optionByKey.value.get(`${item.entry_kind}:${item.entry_id}`)?.label ??
        `${item.entry_kind === "set" ? "Набор" : "Товар"} #${item.entry_id}`
    );
}

async function load() {
    const branchId = selectedBranchId.value;
    if (!branchId) {
        placements.value = [];
        return;
    }
    try {
        const [placed, catalog, branchSets, allProducts] = await loadApi.run(() =>
            Promise.all([
                listBranchCategories(branchId),
                listCatalogCategories(),
                listBranchSets(branchId),
                fetchAllProducts(),
            ]),
        );
        if (branchId !== selectedBranchId.value) {
            return;
        }
        placements.value = Array.isArray(placed?.items) ? placed.items : [];
        catalogCategories.value = Array.isArray(catalog?.items) ? catalog.items : [];
        sets.value = Array.isArray(branchSets?.items) ? branchSets.items : [];
        products.value = allProducts;
    } catch (err) {
        toast.error(err instanceof Error ? err.message : "Не удалось загрузить витрину");
    }
}

async function includeCategory() {
    const branchId = selectedBranchId.value;
    const categoryId = Number(addCategoryId.value);
    if (!branchId || !categoryId) {
        return;
    }
    try {
        await saveApi.run(() =>
            upsertBranchCategoryPlacement(branchId, {
                category_id: categoryId,
                sort_order: placements.value.length,
                is_included: true,
            }),
        );
        addCategoryId.value = "";
        toast.success("Категория включена в витрину");
        await load();
    } catch (err) {
        toast.error(err instanceof Error ? err.message : "Не удалось включить");
    }
}

function openEdit(row) {
    editing.value = row;
    addKey.value = "";
    form.sort_order = String(row.sort_order ?? 0);
    form.is_included = Boolean(row.is_active);
    form.items = (row.items ?? [])
        .slice()
        .sort((a, b) => a.sort_order - b.sort_order)
        .map((item) => ({ entry_kind: item.entry_kind, entry_id: Number(item.entry_id) }));
    modalOpen.value = true;
}

function addItem() {
    const option = optionByKey.value.get(addKey.value);
    if (!option) {
        return;
    }
    form.items.push({ entry_kind: option.entry_kind, entry_id: option.entry_id });
    addKey.value = "";
}

function removeItem(index) {
    form.items.splice(index, 1);
}

function moveItem(index, delta) {
    const target = index + delta;
    if (target < 0 || target >= form.items.length) {
        return;
    }
    const [moved] = form.items.splice(index, 1);
    form.items.splice(target, 0, moved);
}

async function savePlacement() {
    const branchId = selectedBranchId.value;
    const row = editing.value;
    if (!branchId || !row) {
        return;
    }
    const sortOrder = Number(form.sort_order);
    if (!Number.isInteger(sortOrder) || sortOrder < 0) {
        toast.error("Порядок — целое число ≥ 0");
        return;
    }
    try {
        await saveApi.run(async () => {
            await upsertBranchCategoryPlacement(branchId, {
                category_id: Number(row.id),
                sort_order: sortOrder,
                is_included: Boolean(form.is_included),
            });
            await replaceBranchCategoryItems(
                branchId,
                row.id,
                form.items.map((item, index) => ({
                    entry_kind: item.entry_kind,
                    entry_id: item.entry_id,
                    sort_order: index,
                })),
            );
        });
        toast.success("Витрина сохранена");
        modalOpen.value = false;
        await load();
    } catch (err) {
        toast.error(err instanceof Error ? err.message : "Ошибка сохранения");
    }
}

async function confirmDelete() {
    const target = deleteTarget.value;
    const branchId = selectedBranchId.value;
    deleteTarget.value = null;
    if (!target || !branchId) {
        return;
    }
    try {
        await deleteBranchCategory(branchId, target.id);
        toast.success("Убрано из витрины");
        await load();
    } catch (err) {
        toast.error(err instanceof Error ? err.message : "Не удалось убрать");
    }
}

async function movePlacement(index, delta) {
    const branchId = selectedBranchId.value;
    if (!branchId) {
        return;
    }
    const target = index + delta;
    if (target < 0 || target >= placements.value.length) {
        return;
    }
    const next = placements.value.slice();
    const [moved] = next.splice(index, 1);
    next.splice(target, 0, moved);
    placements.value = next;
    try {
        await reorderApi.run(() =>
            reorderBranchCategories(
                branchId,
                next.map((row) => Number(row.id)),
            ),
        );
    } catch (err) {
        toast.error(err instanceof Error ? err.message : "Не удалось сохранить порядок");
        await load();
    }
}

watch(selectedBranchId, load);
onMounted(async () => {
    await ensureLoaded();
    await load();
});
</script>

<template>
    <UiCard title="Витрина категорий">
        <p class="mb-4 text-sm text-bo-muted">
            Включение и порядок глобальных категорий. Имя и роль задаются в справочнике.
        </p>

        <div class="mb-4 flex flex-wrap gap-2">
            <select
                v-model="addCategoryId"
                class="h-11 min-w-[14rem] flex-1 border border-bo-border bg-bo-bg px-3 text-sm text-bo-fg"
            >
                <option value="">Добавить категорию из справочника…</option>
                <option
                    v-for="row in availableCatalogCategories"
                    :key="row.id"
                    :value="String(row.id)"
                >
                    {{ row.name }}
                </option>
            </select>
            <UiButton :disabled="!addCategoryId || saveApi.loading" @click="includeCategory">
                Включить
            </UiButton>
        </div>

        <div v-if="loadApi.loading" class="text-sm text-bo-muted">Загрузка…</div>
        <div v-else-if="placements.length === 0" class="text-sm text-bo-muted">
            На витрине пока нет категорий.
        </div>
        <ul v-else class="divide-y divide-bo-border border border-bo-border">
            <li
                v-for="(row, index) in placements"
                :key="row.id"
                class="flex flex-wrap items-center gap-3 px-3 py-3"
            >
                <div class="min-w-0 flex-1">
                    <div class="font-medium text-bo-fg">{{ row.name }}</div>
                    <div class="mt-1 flex flex-wrap gap-2 text-xs text-bo-muted">
                        <UiBadge
                            :variant="row.is_active ? 'success' : 'neutral'"
                            :text="row.is_active ? 'включена' : 'скрыта'"
                        />
                        <span>{{ (row.items ?? []).length }} поз.</span>
                    </div>
                </div>
                <div class="flex flex-wrap gap-1">
                    <UiButton class="!h-9 !px-2.5" @click="movePlacement(index, -1)">↑</UiButton>
                    <UiButton class="!h-9 !px-2.5" @click="movePlacement(index, 1)">↓</UiButton>
                    <UiButton class="!h-9 !px-2.5" @click="openEdit(row)">
                        <ShellIcon name="edit" class="h-4 w-4" />
                    </UiButton>
                    <UiButton class="!h-9 !px-2.5" @click="deleteTarget = row">
                        <ShellIcon name="trash" class="h-4 w-4" />
                    </UiButton>
                </div>
            </li>
        </ul>

        <UiModal
            :open="modalOpen"
            :title="editing ? `Витрина: ${editing.name}` : 'Витрина'"
            @close="modalOpen = false"
        >
            <div class="space-y-5">
                <p class="text-sm text-bo-muted">
                    Категория — группировка витрины. Роли акций здесь не задаются.
                </p>
                <UiFormField label="Порядок на филиале">
                    <UiInput v-model="form.sort_order" type="number" />
                </UiFormField>
                <UiToggle
                    v-model="form.is_included"
                    label-on="Включена на филиале"
                    label-off="Скрыта на филиале"
                />

                <div class="space-y-3">
                    <div class="text-sm font-medium text-bo-fg">Позиции в категории</div>
                    <div
                        v-for="(item, index) in form.items"
                        :key="`${item.entry_kind}:${item.entry_id}`"
                        class="flex flex-wrap items-center gap-2"
                    >
                        <span class="min-w-0 flex-1 text-sm">{{ itemLabel(item) }}</span>
                        <UiButton class="!h-9 !px-2.5" @click="moveItem(index, -1)">↑</UiButton>
                        <UiButton class="!h-9 !px-2.5" @click="moveItem(index, 1)">↓</UiButton>
                        <UiButton class="!h-9 !px-2.5" @click="removeItem(index)">
                            <ShellIcon name="trash" class="h-4 w-4" />
                        </UiButton>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <select
                            v-model="addKey"
                            class="h-11 min-w-[12rem] flex-1 border border-bo-border bg-bo-bg px-3 text-sm text-bo-fg"
                        >
                            <option value="">Позиция…</option>
                            <option
                                v-for="option in availableOptions"
                                :key="option.key"
                                :value="option.key"
                            >
                                {{ option.label }}
                            </option>
                        </select>
                        <UiButton :disabled="!addKey" @click="addItem">Добавить</UiButton>
                    </div>
                </div>
            </div>
            <template #footer>
                <UiButton class="!bg-white/10 !text-bo-fg" @click="modalOpen = false">
                    Отмена
                </UiButton>
                <UiButton :disabled="saveApi.loading" @click="savePlacement">Сохранить</UiButton>
            </template>
        </UiModal>

        <UiConfirmDialog
            :open="deleteTarget !== null"
            title="Убрать из витрины"
            :message="confirmMessage"
            @confirm="confirmDelete"
            @cancel="deleteTarget = null"
        />
    </UiCard>
</template>
