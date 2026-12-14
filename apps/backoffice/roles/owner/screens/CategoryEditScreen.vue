<script setup>
import { computed, onMounted, reactive, ref, watch } from "vue";
import { useRoute, useRouter } from "vue-router";
import draggable from "vuedraggable";
import {
    listCatalogCategories,
    listCatalogSets,
    replaceCatalogCategoryItems,
    storeCatalogCategory,
    updateCatalogCategory,
    updateProductFlags,
} from "../../../api/catalog.js";
import UiButton from "../../../shell/components/ui/UiButton.vue";
import UiCard from "../../../shell/components/ui/UiCard.vue";
import UiFormField from "../../../shell/components/ui/UiFormField.vue";
import UiInput from "../../../shell/components/ui/UiInput.vue";
import UiToggle from "../../../shell/components/ui/UiToggle.vue";
import { useApi } from "../../../shell/composables/useApi.js";
import { useToast } from "../../../shell/composables/useToast.js";
import { fetchAllProducts } from "../composables/fetchAllProducts.js";

const FLAG_CHIPS = [
    { key: "is_on_vitrine", label: "витрина" },
    { key: "is_roll", label: "ролл" },
    { key: "is_hot", label: "горячее" },
    { key: "is_complement", label: "комплект" },
    { key: "is_gift", label: "подарок" },
    { key: "is_accompanying", label: "сопутств." },
];

const route = useRoute();
const router = useRouter();
const toast = useToast();
const loadApi = useApi();
const saveApi = useApi();

const isNew = computed(() => route.params.id === "new");
const categoryId = computed(() => (isNew.value ? null : Number(route.params.id)));

const products = ref([]);
const sets = ref([]);
const addKey = ref("");
const fieldErrors = reactive({});
/** @type {Record<number, boolean>} */
const flagsBusyById = reactive({});
const form = reactive({
    name: "",
    sort_order: "0",
    is_active: true,
    is_on_vitrine: false,
    /** @type {Array<{ entry_kind: 'product'|'set', entry_id: number }>} */
    items: [],
});

const title = computed(() => {
    if (isNew.value) {
        return "Новая категория";
    }
    const name = String(form.name ?? "").trim();
    return name !== "" ? name : "Категория";
});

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

const productById = computed(
    () => new Map(products.value.map((item) => [Number(item.id), item])),
);

const availableOptions = computed(() => {
    const used = new Set(form.items.map((item) => `${item.entry_kind}:${item.entry_id}`));
    return entryOptions.value.filter((option) => !used.has(option.key));
});

function itemLabel(item) {
    return (
        optionByKey.value.get(`${item.entry_kind}:${item.entry_id}`)?.label ??
        `${item.entry_kind === "set" ? "Набор" : "Товар"} #${item.entry_id}`
    );
}

/** @param {boolean} on */
function flagChipClass(on) {
    return on
        ? "border-bo-accent/60 bg-bo-accent/15 text-bo-fg"
        : "border-bo-border bg-white/[0.04] text-bo-muted hover:border-bo-border-strong hover:text-bo-fg";
}

/**
 * @param {number} productId
 */
function productFlags(productId) {
    const product = productById.value.get(Number(productId));
    return {
        is_roll: Boolean(product?.is_roll),
        is_hot: Boolean(product?.is_hot),
        is_complement: Boolean(product?.is_complement),
        is_gift: Boolean(product?.is_gift),
        is_accompanying: Boolean(product?.is_accompanying),
        is_on_vitrine: Boolean(product?.is_on_vitrine),
    };
}

/**
 * @param {number} productId
 * @param {string} key
 */
async function toggleProductFlag(productId, key) {
    const id = Number(productId);
    const product = productById.value.get(id);
    if (!product || flagsBusyById[id]) {
        return;
    }
    const previous = productFlags(id);
    const next = { ...previous, [key]: !previous[key] };
    Object.assign(product, next);
    flagsBusyById[id] = true;
    try {
        const saved = await updateProductFlags(id, next);
        Object.assign(product, {
            is_roll: Boolean(saved?.is_roll),
            is_hot: Boolean(saved?.is_hot),
            is_complement: Boolean(saved?.is_complement),
            is_gift: Boolean(saved?.is_gift),
            is_accompanying: Boolean(saved?.is_accompanying),
            is_on_vitrine: Boolean(saved?.is_on_vitrine),
        });
    } catch (err) {
        Object.assign(product, previous);
        toast.error(err instanceof Error ? err.message : "Не удалось сохранить свойство");
    } finally {
        delete flagsBusyById[id];
    }
}

function clearErrors() {
    Object.keys(fieldErrors).forEach((key) => {
        delete fieldErrors[key];
    });
}

function applyDetail(row) {
    form.name = row?.name ?? "";
    form.sort_order = String(row?.sort_order ?? 0);
    form.is_active = row?.is_active !== false;
    form.is_on_vitrine = Boolean(row?.is_on_vitrine);
    form.items = (row?.items ?? [])
        .slice()
        .sort((a, b) => Number(a.sort_order) - Number(b.sort_order))
        .map((item) => ({
            key: `${item.entry_kind}:${item.entry_id}`,
            entry_kind: item.entry_kind,
            entry_id: Number(item.entry_id),
        }));
    addKey.value = "";
}

function addItem() {
    const option = optionByKey.value.get(addKey.value);
    if (!option) {
        return;
    }
    form.items.push({
        key: option.key,
        entry_kind: option.entry_kind,
        entry_id: option.entry_id,
    });
    addKey.value = "";
}

function removeItem(index) {
    form.items.splice(index, 1);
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

async function load() {
    clearErrors();
    try {
        const [categoriesPayload, catalogSets, allProducts] = await loadApi.run(() =>
            Promise.all([listCatalogCategories(), listCatalogSets(), fetchAllProducts()]),
        );
        products.value = allProducts;
        sets.value = Array.isArray(catalogSets?.items) ? catalogSets.items : [];
        if (isNew.value) {
            const total = Array.isArray(categoriesPayload?.items)
                ? categoriesPayload.items.length
                : 0;
            applyDetail({ sort_order: total, is_active: true, is_on_vitrine: false, items: [] });
            return;
        }
        const row = (categoriesPayload?.items ?? []).find(
            (item) => Number(item.id) === categoryId.value,
        );
        if (!row) {
            throw new Error("Категория не найдена");
        }
        applyDetail(row);
    } catch (err) {
        toast.error(err instanceof Error ? err.message : "Не удалось загрузить категорию");
        router.push({ name: "owner-catalog", query: { section: "categories" } });
    }
}

async function save() {
    if (!validate()) {
        toast.error("Проверьте поля");
        return;
    }
    const body = {
        name: form.name.trim(),
        sort_order: Number(form.sort_order),
        is_active: Boolean(form.is_active),
        is_on_vitrine: Boolean(form.is_on_vitrine),
    };
    try {
        const result = await saveApi.run(async () => {
            const saved = categoryId.value
                ? await updateCatalogCategory(categoryId.value, body)
                : await storeCatalogCategory(body);
            const id = Number(saved?.id ?? categoryId.value);
            if (id > 0) {
                await replaceCatalogCategoryItems(
                    id,
                    form.items.map((item, index) => ({
                        entry_kind: item.entry_kind,
                        entry_id: item.entry_id,
                        sort_order: index,
                    })),
                );
            }
            return saved;
        });
        toast.success(categoryId.value ? "Сохранено" : "Создано");
        if (isNew.value && result?.id) {
            await router.replace({
                name: "owner-catalog-category",
                params: { id: result.id },
            });
            return;
        }
        await load();
    } catch (err) {
        toast.error(err instanceof Error ? err.message : "Ошибка сохранения");
    }
}

watch(() => route.params.id, load);
onMounted(load);
</script>

<template>
    <div
        class="category-edit mx-auto w-full max-w-7xl space-y-4 px-4 py-5 sm:px-6 lg:px-10 lg:py-7"
    >
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-3">
                <UiButton
                    class="!bg-white/10 !text-bo-fg"
                    @click="
                        router.push({ name: 'owner-catalog', query: { section: 'categories' } })
                    "
                >
                    К категориям
                </UiButton>
                <h1 class="text-lg font-semibold tracking-tight text-bo-fg">{{ title }}</h1>
            </div>
            <UiButton :disabled="saveApi.loading || loadApi.loading" @click="save">
                Сохранить
            </UiButton>
        </div>

        <p v-if="loadApi.loading" class="text-sm text-bo-muted">Загрузка…</p>

        <div v-else class="grid gap-4 lg:grid-cols-3">
            <div class="space-y-4 lg:col-span-1">
                <UiCard title="Основное">
                    <div class="space-y-4">
                        <UiFormField label="Название" required :error="fieldErrors.name">
                            <UiInput v-model="form.name" />
                        </UiFormField>
                        <UiFormField label="Порядок" :error="fieldErrors.sort_order">
                            <UiInput v-model="form.sort_order" type="number" />
                        </UiFormField>
                        <div class="flex flex-col gap-3">
                            <UiToggle
                                v-model="form.is_active"
                                label-on="Активна"
                                label-off="Выключена"
                            />
                            <UiToggle
                                v-model="form.is_on_vitrine"
                                label-on="На витрине"
                                label-off="Скрыта с витрины"
                            />
                        </div>
                    </div>
                </UiCard>
            </div>

            <div class="space-y-4 lg:col-span-2">
                <UiCard title="Состав категории">
                    <p class="mb-3 text-sm text-bo-muted">
                        Перетащи позиции, чтобы задать порядок внутри категории.
                    </p>
                    <draggable
                        v-model="form.items"
                        item-key="key"
                        handle=".drag-handle"
                        class="mb-4 divide-y divide-bo-border border border-bo-border"
                    >
                        <template #item="{ element, index }">
                            <div class="flex flex-col gap-2 px-3 py-2.5 sm:flex-row sm:items-center">
                                <div class="flex min-w-0 flex-1 items-center gap-2">
                                    <button
                                        type="button"
                                        class="drag-handle cursor-grab px-1 text-bo-muted"
                                        aria-label="Перетащить"
                                    >
                                        ⋮⋮
                                    </button>
                                    <span class="min-w-0 flex-1 text-sm">{{
                                        itemLabel(element)
                                    }}</span>
                                    <UiButton class="!h-9 !px-2.5" @click="removeItem(index)">
                                        ×
                                    </UiButton>
                                </div>
                                <div
                                    v-if="element.entry_kind === 'product'"
                                    class="flex flex-wrap gap-1 sm:max-w-[22rem]"
                                >
                                    <button
                                        v-for="chip in FLAG_CHIPS"
                                        :key="chip.key"
                                        type="button"
                                        class="inline-flex h-7 items-center border px-2 text-[11px] font-medium transition-colors disabled:cursor-not-allowed disabled:opacity-40"
                                        :class="
                                            flagChipClass(
                                                Boolean(
                                                    productById.get(Number(element.entry_id))?.[
                                                        chip.key
                                                    ],
                                                ),
                                            )
                                        "
                                        :disabled="flagsBusyById[Number(element.entry_id)]"
                                        @click="toggleProductFlag(element.entry_id, chip.key)"
                                    >
                                        {{ chip.label }}
                                    </button>
                                </div>
                            </div>
                        </template>
                    </draggable>
                    <div v-if="form.items.length === 0" class="mb-4 text-sm text-bo-muted">
                        Пока пусто — добавь товары или наборы.
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <select
                            v-model="addKey"
                            class="h-11 min-w-[14rem] flex-1 border border-bo-border bg-bo-bg px-3 text-sm text-bo-fg"
                        >
                            <option value="">Добавить позицию…</option>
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
                </UiCard>
            </div>
        </div>
    </div>
</template>
