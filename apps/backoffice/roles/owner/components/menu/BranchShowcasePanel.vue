<script setup>
import { computed, onMounted, reactive, ref } from "vue";
import {
    listCatalogCategories,
    listCatalogSets,
    reorderCatalogCategories,
    replaceCatalogCategoryItems,
    updateCatalogCategory,
} from "../../../../api/catalog.js";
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

defineProps({
    embedded: { type: Boolean, default: false },
});

const toast = useToast();
const loadApi = useApi();
const saveApi = useApi();
const reorderApi = useApi();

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
    ...sets.value
        .filter((item) => item.has_price)
        .map((item) => ({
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
        ? `Убрать «${deleteTarget.value.name}» с витрины? Справочник не удалится.`
        : "",
);

function itemLabel(item) {
    return (
        optionByKey.value.get(`${item.entry_kind}:${item.entry_id}`)?.label ??
        `${item.entry_kind === "set" ? "Набор" : "Товар"} #${item.entry_id}`
    );
}

async function load() {
    try {
        const [catalog, catalogSets, allProducts] = await loadApi.run(() =>
            Promise.all([listCatalogCategories(), listCatalogSets(), fetchAllProducts()]),
        );
        catalogCategories.value = Array.isArray(catalog?.items) ? catalog.items : [];
        placements.value = catalogCategories.value
            .filter((row) => Boolean(row.is_on_vitrine))
            .slice()
            .sort((a, b) => Number(a.sort_order) - Number(b.sort_order));
        sets.value = Array.isArray(catalogSets?.items) ? catalogSets.items : [];
        products.value = allProducts;
    } catch (err) {
        toast.error(err instanceof Error ? err.message : "Не удалось загрузить витрину");
    }
}

async function includeCategory() {
    const categoryId = Number(addCategoryId.value);
    const row = catalogCategories.value.find((item) => Number(item.id) === categoryId);
    if (!row) {
        return;
    }
    try {
        await saveApi.run(() =>
            updateCatalogCategory(categoryId, {
                name: row.name,
                slug: row.slug,
                sort_order: placements.value.length,
                is_active: Boolean(row.is_active),
                is_on_vitrine: true,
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
    form.is_included = Boolean(row.is_on_vitrine);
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
    const row = editing.value;
    if (!row) {
        return;
    }
    const sortOrder = Number(form.sort_order);
    if (!Number.isInteger(sortOrder) || sortOrder < 0) {
        toast.error("Порядок — целое число ≥ 0");
        return;
    }
    try {
        await saveApi.run(async () => {
            await updateCatalogCategory(row.id, {
                name: row.name,
                slug: row.slug,
                sort_order: sortOrder,
                is_active: Boolean(row.is_active),
                is_on_vitrine: Boolean(form.is_included),
            });
            await replaceCatalogCategoryItems(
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
    deleteTarget.value = null;
    if (!target) {
        return;
    }
    try {
        await updateCatalogCategory(target.id, {
            name: target.name,
            slug: target.slug,
            sort_order: Number(target.sort_order ?? 0),
            is_active: Boolean(target.is_active),
            is_on_vitrine: false,
        });
        toast.success("Убрано из витрины");
        await load();
    } catch (err) {
        toast.error(err instanceof Error ? err.message : "Не удалось убрать");
    }
}

async function movePlacement(index, delta) {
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
            reorderCatalogCategories(next.map((row) => Number(row.id))),
        );
    } catch (err) {
        toast.error(err instanceof Error ? err.message : "Не удалось сохранить порядок");
        await load();
    }
}

onMounted(load);
</script>

<template>
    <UiCard title="Витрина категорий">
        <p class="mb-4 text-sm text-bo-muted">
            Включение и порядок категорий на витрине. Имя задаётся в справочнике.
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
                        <UiBadge variant="success" text="на витрине" />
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
                <UiFormField label="Порядок">
                    <UiInput v-model="form.sort_order" type="number" />
                </UiFormField>
                <UiToggle
                    v-model="form.is_included"
                    label-on="На витрине"
                    label-off="Скрыта с витрины"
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
