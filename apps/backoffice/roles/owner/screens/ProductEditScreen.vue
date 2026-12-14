<script setup>
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from "vue";
import { useRoute, useRouter } from "vue-router";
import {
    deleteItemPrice,
    getItemPrices,
    getProduct,
    listFilterTags,
    replaceProductFilterTags,
    replaceProductRelations,
    saveItemPrice,
    storeProduct,
    updateProduct,
} from "../../../api/catalog.js";
import { listIngredients } from "../../../api/warehouse.js";
import CatalogProductImagesDraft from "../components/catalog/CatalogProductImagesDraft.vue";
import UiButton from "../../../shell/components/ui/UiButton.vue";
import UiCard from "../../../shell/components/ui/UiCard.vue";
import UiFormField from "../../../shell/components/ui/UiFormField.vue";
import UiInput from "../../../shell/components/ui/UiInput.vue";
import UiChipInput from "../../../shell/components/ui/UiChipInput.vue";
import UiToggle from "../../../shell/components/ui/UiToggle.vue";
import { useApi } from "../../../shell/composables/useApi.js";
import { useToast } from "../../../shell/composables/useToast.js";
import { fetchAllProducts } from "../composables/fetchAllProducts.js";

const SIZE_UNIT_OPTIONS = [
    { value: "pcs", label: "шт" },
    { value: "g", label: "г" },
    { value: "ml", label: "мл" },
    { value: "l", label: "л" },
    { value: "kg", label: "кг" },
];

const route = useRoute();
const router = useRouter();
const toast = useToast();
const loadApi = useApi();
const saveApi = useApi();

const isNew = computed(() => route.params.id === "new");
const productId = computed(() => (isNew.value ? null : Number(route.params.id)));

const draftImages = ref([]);
const deletedImageIds = ref([]);
/** @type {import('vue').Ref<Array<{ id: number, name: string, unit: string }>>} */
const warehouseIngredients = ref([]);
/** @type {import('vue').Ref<Array<{ ingredient_ref: string, quantity: string, unit: string }>>} */
const techCardLines = ref([]);
/** @type {import('vue').Ref<Array<{ code: string, label: string, unit: string, amount: string, sort_order: number, is_active: boolean }>>} */
const sizeGrid = ref([]);
/** @type {import('vue').Ref<Record<string, Array<{ ingredient_ref: string, quantity: string, unit: string }>>>} */
const techCardsBySize = ref({});
const selectedSizeCode = ref("");
const addIngredientId = ref("");
/** @type {import('vue').Ref<Array<{ id: number, name: string }>>} */
const allProducts = ref([]);
/** @type {import('vue').Ref<number[]>} */
const relatedProductIds = ref([]);
const addRelatedId = ref("");
/** @type {import('vue').Ref<Array<{ id: number, name: string, is_active?: boolean }>>} */
const filterTagsDictionary = ref([]);
/** @type {import('vue').Ref<number[]>} */
const filterTagIds = ref([]);
const filterTagsOpen = ref(false);
const filterTagsBusy = ref(false);
const filterTagsRoot = ref(/** @type {HTMLElement|null} */ (null));
/** @type {import('vue').Ref<Array<{ sizeCode: string|null, label: string, isAvailable: boolean, priceRubles: string }>>} */
const priceRows = ref([]);
const fieldErrors = reactive({});
const form = reactive({
    name: "",
    weight: "",
    isActive: true,
    isOnVitrine: false,
    isRoll: false,
    isHot: false,
    isComplement: false,
    isGift: false,
    isAccompanying: false,
    description: "",
    ingredients: [],
    calories: "",
    proteins: "",
    fats: "",
    carbs: "",
    basis: "per_100g",
});
const hasSizeGrid = computed(() => sizeGrid.value.length > 0);
const activeTechLines = computed({
    get() {
        if (!hasSizeGrid.value) {
            return techCardLines.value;
        }
        const code = selectedSizeCode.value || sizeGrid.value[0]?.code || "";
        if (!techCardsBySize.value[code]) {
            techCardsBySize.value[code] = [];
        }
        return techCardsBySize.value[code];
    },
    set(next) {
        if (!hasSizeGrid.value) {
            techCardLines.value = next;
            return;
        }
        const code = selectedSizeCode.value || sizeGrid.value[0]?.code || "";
        techCardsBySize.value[code] = next;
    },
});
/** @type {import('vue').Ref<string|null>} */
const sku = ref(null);

const title = computed(() => {
    if (isNew.value) {
        return "Новый товар";
    }
    const name = String(form.name ?? "").trim();
    return name !== "" ? name : "Товар";
});

const ingredientById = computed(
    () => new Map(warehouseIngredients.value.map((row) => [String(row.id), row])),
);

const availableIngredients = computed(() => {
    const used = new Set(activeTechLines.value.map((row) => row.ingredient_ref));
    return warehouseIngredients.value.filter((row) => !used.has(String(row.id)));
});

function clearErrors() {
    Object.keys(fieldErrors).forEach((key) => {
        delete fieldErrors[key];
    });
}

function mapImages(payload) {
    if (!Array.isArray(payload?.images)) {
        return [];
    }
    return payload.images.map((row, index) => ({
        localKey: `existing-${row.id ?? index}`,
        id: row.id,
        url: row.url,
        focus_x: row.focus_x ?? 50,
        focus_y: row.focus_y ?? 50,
        isNew: false,
    }));
}

function ingredientLabel(ref) {
    const row = ingredientById.value.get(String(ref));
    if (!row) {
        return `ref:${ref}`;
    }
    return row.name;
}

function applyDetail(payload) {
    form.name = payload?.name ?? "";
    sku.value = payload?.sku ?? null;
    form.weight = payload?.weight != null ? String(payload.weight) : "";
    form.isActive = (payload?.status ?? "active") === "active";
    form.description = payload?.description ?? "";
    form.ingredients = Array.isArray(payload?.ingredients)
        ? payload.ingredients.map((item) => String(item).trim()).filter(Boolean)
        : [];
    form.calories = payload?.nutrition?.calories != null ? String(payload.nutrition.calories) : "";
    form.proteins = payload?.nutrition?.proteins != null ? String(payload.nutrition.proteins) : "";
    form.fats = payload?.nutrition?.fats != null ? String(payload.nutrition.fats) : "";
    form.carbs = payload?.nutrition?.carbs != null ? String(payload.nutrition.carbs) : "";
    form.basis = payload?.nutrition?.basis ?? "per_100g";
    draftImages.value = mapImages(payload);
    deletedImageIds.value = [];
    techCardLines.value = Array.isArray(payload?.tech_card?.lines)
        ? payload.tech_card.lines
              .map((row) => ({
                  ingredient_ref: String(row.ingredient_ref ?? ""),
                  quantity: row.quantity != null ? String(row.quantity) : "",
                  unit: String(row.unit ?? ""),
              }))
              .filter((row) => row.ingredient_ref !== "")
        : [];
    sizeGrid.value = Array.isArray(payload?.size_grid)
        ? payload.size_grid.map((row, index) => ({
              code: String(row.code ?? ""),
              label: String(row.label ?? ""),
              unit: String(row.unit ?? "pcs"),
              amount: row.amount != null ? String(row.amount) : "",
              sort_order: Number(row.sort_order ?? index),
              is_active: row.is_active !== false,
          }))
        : [];
    const bySize = {};
    if (Array.isArray(payload?.tech_cards)) {
        for (const card of payload.tech_cards) {
            const code = card?.size_code != null ? String(card.size_code) : "";
            bySize[code] = Array.isArray(card?.lines)
                ? card.lines
                      .map((row) => ({
                          ingredient_ref: String(row.ingredient_ref ?? ""),
                          quantity: row.quantity != null ? String(row.quantity) : "",
                          unit: String(row.unit ?? ""),
                      }))
                      .filter((row) => row.ingredient_ref !== "")
                : [];
        }
    }
    techCardsBySize.value = bySize;
    selectedSizeCode.value = sizeGrid.value[0]?.code ?? "";
    form.isOnVitrine = Boolean(payload?.is_on_vitrine);
    form.isRoll = Boolean(payload?.is_roll);
    form.isHot = Boolean(payload?.is_hot);
    form.isComplement = Boolean(payload?.is_complement);
    form.isGift = Boolean(payload?.is_gift);
    form.isAccompanying = Boolean(payload?.is_accompanying);
    relatedProductIds.value = Array.isArray(payload?.related_product_ids)
        ? payload.related_product_ids.map(Number).filter((id) => id > 0)
        : [];
    filterTagIds.value = Array.isArray(payload?.filter_tag_ids)
        ? payload.filter_tag_ids.map(Number).filter((id) => id > 0)
        : [];
    addIngredientId.value = "";
    addRelatedId.value = "";
    syncPriceRowsFromGrid([]);
}

/** @param {boolean} on */
function filterChipClass(on) {
    return on
        ? "border-bo-accent/60 bg-bo-accent/15 text-bo-fg"
        : "border-bo-border bg-white/[0.04] text-bo-muted hover:border-bo-border-strong hover:text-bo-fg";
}

function hasFilterTag(tagId) {
    return filterTagIds.value.includes(Number(tagId));
}

/**
 * @param {number} tagId
 */
async function toggleFilterTag(tagId) {
    const id = Number(tagId);
    if (!Number.isFinite(id) || id < 1 || filterTagsBusy.value) {
        return;
    }
    const previous = [...filterTagIds.value];
    const next = hasFilterTag(id)
        ? previous.filter((value) => value !== id)
        : [...previous, id];
    filterTagIds.value = next;

    if (!productId.value) {
        return;
    }
    filterTagsBusy.value = true;
    try {
        const saved = await replaceProductFilterTags(productId.value, {
            filter_tag_ids: next,
        });
        filterTagIds.value = Array.isArray(saved?.filter_tag_ids)
            ? saved.filter_tag_ids.map(Number).filter((value) => value > 0)
            : next;
    } catch (err) {
        filterTagIds.value = previous;
        toast.error(err instanceof Error ? err.message : "Не удалось сохранить теги");
    } finally {
        filterTagsBusy.value = false;
    }
}

/**
 * @param {MouseEvent} event
 */
function onFilterTagsDocumentClick(event) {
    if (!filterTagsOpen.value || !(filterTagsRoot.value instanceof HTMLElement)) {
        return;
    }
    const target = event.target;
    if (target instanceof Node && !filterTagsRoot.value.contains(target)) {
        filterTagsOpen.value = false;
    }
}

const relatedOptions = computed(() => {
    const selfId = productId.value;
    const used = new Set(relatedProductIds.value);
    return allProducts.value.filter((item) => {
        const id = Number(item.id);
        return id > 0 && id !== selfId && !used.has(id);
    });
});

const relatedRows = computed(() => {
    const byId = new Map(allProducts.value.map((item) => [Number(item.id), item]));
    return relatedProductIds.value.map((id) => ({
        id,
        name: byId.get(id)?.name ?? `Товар #${id}`,
    }));
});

function addRelated() {
    const id = Number(addRelatedId.value);
    if (!id || relatedProductIds.value.includes(id) || id === productId.value) {
        return;
    }
    relatedProductIds.value = [...relatedProductIds.value, id];
    addRelatedId.value = "";
}

function removeRelated(id) {
    relatedProductIds.value = relatedProductIds.value.filter((value) => value !== Number(id));
}

async function loadWarehouseIngredients() {
    const payload = await listIngredients({ offset: 0, limit: 500 });
    warehouseIngredients.value = Array.isArray(payload?.items) ? payload.items : [];
}

function kopecksToRubles(kopecks) {
    return String(Number(kopecks ?? 0) / 100);
}

function rublesToKopecks(value) {
    const text = String(value ?? "")
        .trim()
        .replace(",", ".");
    if (text === "" || Number.isNaN(Number(text)) || Number(text) < 0) {
        return null;
    }
    return Math.round(Number(text) * 100);
}

/**
 * @param {Array<Record<string, unknown>>} entries
 */
function syncPriceRowsFromGrid(entries) {
    const grid = sizeGrid.value.filter((row) => row?.is_active !== false);
    if (grid.length === 0) {
        const entry = entries.find((row) => row.size_code == null || String(row.size_code) === "");
        priceRows.value = [
            {
                sizeCode: null,
                label: "Цена",
                isAvailable: entry ? Boolean(entry.is_available) : false,
                priceRubles: entry ? kopecksToRubles(entry.price_kopecks) : "",
            },
        ];
        return;
    }
    priceRows.value = grid.map((size) => {
        const code = String(size.code);
        const entry = entries.find((row) => String(row.size_code ?? "") === code);
        return {
            sizeCode: code,
            label: String(size.label || code),
            isAvailable: entry ? Boolean(entry.is_available) : false,
            priceRubles: entry ? kopecksToRubles(entry.price_kopecks) : "",
        };
    });
}

async function loadDictionaries() {
    const [ingredientsPayload, products, filterTagsPayload] = await Promise.all([
        listIngredients({ offset: 0, limit: 500 }),
        fetchAllProducts(),
        listFilterTags(),
    ]);
    warehouseIngredients.value = Array.isArray(ingredientsPayload?.items)
        ? ingredientsPayload.items
        : [];
    allProducts.value = products;
    filterTagsDictionary.value = Array.isArray(filterTagsPayload?.items)
        ? filterTagsPayload.items
        : [];
}

async function loadPricesForProduct(id) {
    const payload = await getItemPrices();
    const entries = (Array.isArray(payload?.items) ? payload.items : []).filter(
        (row) => Number(row.catalog_item_id) === Number(id),
    );
    syncPriceRowsFromGrid(entries);
}

async function load() {
    clearErrors();
    if (isNew.value) {
        applyDetail(null);
        try {
            await loadDictionaries();
        } catch (err) {
            toast.error(err instanceof Error ? err.message : "Не удалось загрузить справочники");
        }
        return;
    }
    try {
        const [payload] = await loadApi.run(() =>
            Promise.all([getProduct(productId.value), loadDictionaries()]),
        );
        applyDetail(payload);
        await loadPricesForProduct(productId.value);
    } catch (err) {
        toast.error(err instanceof Error ? err.message : "Не удалось загрузить товар");
        router.push({
            name: "owner-catalog",
            query: { section: "products" },
        });
    }
}

/**
 * @param {number} id
 */
async function syncPrices(id) {
    for (const row of priceRows.value) {
        const priceKopecks = rublesToKopecks(row.priceRubles);
        if (priceKopecks === null) {
            if (!row.isAvailable && row.priceRubles === "") {
                await deleteItemPrice(id, { size_code: row.sizeCode });
                continue;
            }
            throw new Error(`Укажи цену для «${row.label}»`);
        }
        await saveItemPrice(id, {
            is_available: Boolean(row.isAvailable),
            price_kopecks: priceKopecks,
            size_code: row.sizeCode,
        });
    }
}

function addTechLine() {
    const id = String(addIngredientId.value || "");
    const ingredient = ingredientById.value.get(id);
    if (!ingredient) {
        return;
    }
    activeTechLines.value = [
        ...activeTechLines.value,
        {
            ingredient_ref: id,
            quantity: "1",
            unit: String(ingredient.unit || "шт"),
        },
    ];
    addIngredientId.value = "";
}

function removeTechLine(index) {
    const next = [...activeTechLines.value];
    next.splice(index, 1);
    activeTechLines.value = next;
}

function addSizeRow() {
    const index = sizeGrid.value.length + 1;
    sizeGrid.value.push({
        code: `size${index}`,
        label: "",
        unit: "pcs",
        amount: "",
        sort_order: sizeGrid.value.length,
        is_active: true,
    });
    if (!selectedSizeCode.value) {
        selectedSizeCode.value = `size${index}`;
    }
}

function removeSizeRow(index) {
    const removed = sizeGrid.value[index];
    sizeGrid.value.splice(index, 1);
    if (removed && techCardsBySize.value[removed.code]) {
        delete techCardsBySize.value[removed.code];
    }
    if (selectedSizeCode.value === removed?.code) {
        selectedSizeCode.value = sizeGrid.value[0]?.code ?? "";
    }
}

function validate() {
    clearErrors();
    if (!String(form.name).trim()) {
        fieldErrors.name = "Обязательное поле";
    }
    const codes = new Set();
    for (const [index, row] of sizeGrid.value.entries()) {
        const code = String(row.code || "").trim();
        const label = String(row.label || "").trim();
        if (!code || !label || !row.unit) {
            fieldErrors.size_grid = `Размер #${index + 1}: нужны код, подпись и единица`;
            break;
        }
        if (codes.has(code)) {
            fieldErrors.size_grid = `Дублируется код размера: ${code}`;
            break;
        }
        codes.add(code);
    }
    const linesToCheck = hasSizeGrid.value
        ? Object.values(techCardsBySize.value).flat()
        : techCardLines.value;
    for (const [index, row] of linesToCheck.entries()) {
        const qty = Number(String(row.quantity).replace(",", "."));
        if (!row.ingredient_ref || !row.unit.trim() || Number.isNaN(qty) || qty <= 0) {
            fieldErrors.tech_card = `Строка техкарты #${index + 1}: нужен ингредиент, кол-во > 0 и единица`;
            break;
        }
    }
    return Object.keys(fieldErrors).length === 0;
}

function buildPayload() {
    const nutritionEmpty = [form.calories, form.proteins, form.fats, form.carbs].every(
        (value) => value === "",
    );

    return {
        name: form.name.trim(),
        sku: sku.value,
        weight: form.weight === "" ? null : Number(form.weight),
        status: form.isActive ? "active" : "archived",
        description: form.description.trim() || null,
        ingredients: form.ingredients.map((item) => String(item).trim()).filter(Boolean),
        nutrition: nutritionEmpty
            ? null
            : {
                  calories: Number(form.calories || 0),
                  proteins: Number(form.proteins || 0),
                  fats: Number(form.fats || 0),
                  carbs: Number(form.carbs || 0),
                  basis: form.basis || "per_100g",
              },
        size_grid: sizeGrid.value.map((row, index) => ({
            code: String(row.code).trim(),
            label: String(row.label).trim(),
            unit: String(row.unit).trim(),
            amount:
                row.amount === "" || row.amount == null
                    ? null
                    : Number(String(row.amount).replace(",", ".")),
            sort_order: Number(row.sort_order ?? index),
            is_active: row.is_active !== false,
        })),
        tech_card: {
            lines: techCardLines.value.map((row) => ({
                ingredient_ref: String(row.ingredient_ref),
                quantity: Number(String(row.quantity).replace(",", ".")),
                unit: String(row.unit).trim(),
            })),
        },
        tech_cards: hasSizeGrid.value
            ? sizeGrid.value.map((size) => ({
                  size_code: String(size.code).trim(),
                  lines: (techCardsBySize.value[size.code] || []).map((row) => ({
                      ingredient_ref: String(row.ingredient_ref),
                      quantity: Number(String(row.quantity).replace(",", ".")),
                      unit: String(row.unit).trim(),
                  })),
              }))
            : [
                  {
                      size_code: null,
                      lines: techCardLines.value.map((row) => ({
                          ingredient_ref: String(row.ingredient_ref),
                          quantity: Number(String(row.quantity).replace(",", ".")),
                          unit: String(row.unit).trim(),
                      })),
                  },
              ],
        is_roll: Boolean(form.isRoll),
        is_hot: Boolean(form.isHot),
        is_complement: Boolean(form.isComplement),
        is_gift: Boolean(form.isGift),
        is_accompanying: Boolean(form.isAccompanying),
        is_on_vitrine: Boolean(form.isOnVitrine),
    };
}

function buildImageBundle() {
    const existing = [];
    const newImages = [];
    draftImages.value.forEach((row, index) => {
        if (row.isNew && row.file) {
            newImages.push({
                file: row.file,
                focus_x: Number(row.focus_x ?? 50),
                focus_y: Number(row.focus_y ?? 50),
                sort_order: index,
            });
            return;
        }
        if (row.id != null) {
            existing.push({
                id: Number(row.id),
                focus_x: Number(row.focus_x ?? 50),
                focus_y: Number(row.focus_y ?? 50),
                sort_order: index,
            });
        }
    });
    return {
        newImages,
        existingImages: existing,
        deletedImageIds: [...deletedImageIds.value],
    };
}

async function save() {
    if (!validate()) {
        toast.error("Проверьте обязательные поля");
        return;
    }
    try {
        const payload = buildPayload();
        const images = buildImageBundle();
        const result = await saveApi.run(async () => {
            const saved = productId.value
                ? await updateProduct(productId.value, payload, images)
                : await storeProduct(payload, images);
            const id = Number(saved?.id ?? productId.value);
            if (id > 0) {
                await replaceProductRelations(id, {
                    related_product_ids: [...relatedProductIds.value],
                });
                await replaceProductFilterTags(id, {
                    filter_tag_ids: [...filterTagIds.value],
                });
                await syncPrices(id);
            }
            return saved;
        });
        toast.success(productId.value ? "Сохранено" : "Создано");
        if (isNew.value && result?.id) {
            await router.replace({ name: "owner-catalog-product", params: { id: result.id } });
            return;
        }
        await load();
    } catch (err) {
        toast.error(err instanceof Error ? err.message : "Ошибка сохранения");
    }
}

watch(() => route.params.id, load);
watch(
    sizeGrid,
    () => {
        if (isNew.value) {
            syncPriceRowsFromGrid([]);
        }
    },
    { deep: true },
);
onMounted(() => {
    document.addEventListener("click", onFilterTagsDocumentClick);
    load();
});

onBeforeUnmount(() => {
    document.removeEventListener("click", onFilterTagsDocumentClick);
});
</script>

<template>
    <div class="product-edit mx-auto w-full max-w-7xl space-y-4 px-4 py-5 sm:px-6 lg:px-10 lg:py-7">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-3">
                <UiButton
                    class="!bg-white/10 !text-bo-fg"
                    @click="
                        router.push({
                            name: 'owner-catalog',
                            query: { section: 'products' },
                        })
                    "
                >
                    К каталогу
                </UiButton>
                <h1 class="text-lg font-semibold tracking-tight text-bo-fg">
                    {{ title }}
                </h1>
            </div>
            <div class="flex flex-wrap items-center gap-3">
                <UiToggle
                    v-model="form.isActive"
                    label-on="Активен"
                    label-off="В архиве"
                    :disabled="loadApi.loading"
                />
                <UiButton :disabled="saveApi.loading || loadApi.loading" @click="save">
                    Сохранить
                </UiButton>
            </div>
        </div>

        <p v-if="loadApi.loading" class="text-sm text-bo-muted">Загрузка…</p>

        <div v-else class="grid gap-4 lg:grid-cols-3">
            <div class="space-y-4 lg:col-span-1">
                <UiCard title="Основное">
                    <div class="space-y-4">
                        <UiFormField label="Название" required :error="fieldErrors.name">
                            <UiInput v-model="form.name" />
                        </UiFormField>
                        <UiFormField label="Описание">
                            <textarea
                                v-model="form.description"
                                rows="3"
                                class="mt-1 w-full border border-bo-border bg-bo-field px-3 py-2 text-sm"
                            />
                        </UiFormField>
                    </div>
                </UiCard>

                <UiCard title="Свойства">
                    <p class="mb-3 text-sm text-bo-muted">
                        Витрина, кухня и пулы офферов.
                    </p>
                    <div class="flex flex-col gap-3">
                        <UiToggle
                            v-model="form.isOnVitrine"
                            label-on="На витрине"
                            label-off="Скрыт"
                        />
                        <UiToggle v-model="form.isRoll" label-on="Ролл" label-off="Не ролл" />
                        <UiToggle v-model="form.isHot" label-on="Горячее" label-off="Холодное" />
                        <UiToggle
                            v-model="form.isComplement"
                            label-on="Комплектное"
                            label-off="Не комплект"
                        />
                        <UiToggle
                            v-model="form.isGift"
                            label-on="Подарок"
                            label-off="Не подарок"
                        />
                        <UiToggle
                            v-model="form.isAccompanying"
                            label-on="Сопутствующее"
                            label-off="Не сопутств."
                        />
                    </div>
                </UiCard>

                <UiCard title="Теги">
                    <p class="mb-3 text-sm text-bo-muted">
                        Группировки витрины. Не путать со свойствами выше.
                    </p>
                    <div ref="filterTagsRoot" class="relative">
                        <button
                            type="button"
                            class="inline-flex h-10 w-full items-center justify-between border border-bo-border bg-white/[0.04] px-3 text-sm text-bo-fg"
                            :aria-expanded="filterTagsOpen"
                            @click="filterTagsOpen = !filterTagsOpen"
                        >
                            <span>
                                Теги
                                <span class="text-bo-muted"
                                    >({{ filterTagIds.length }})</span
                                >
                            </span>
                            <span class="text-bo-muted">{{ filterTagsOpen ? "▴" : "▾" }}</span>
                        </button>
                        <div
                            v-if="filterTagsOpen"
                            class="absolute left-0 right-0 z-30 mt-2 border border-bo-border bg-bo-elevated p-3 shadow-bo-lg"
                        >
                            <p
                                v-if="filterTagsDictionary.length === 0"
                                class="text-sm text-bo-muted"
                            >
                                Словарь пуст — создай теги во вкладке «Теги».
                            </p>
                            <div v-else class="flex flex-wrap gap-1">
                                <button
                                    v-for="tag in filterTagsDictionary"
                                    :key="tag.id"
                                    type="button"
                                    class="inline-flex h-7 items-center border px-2 text-[11px] font-medium transition-colors disabled:cursor-not-allowed disabled:opacity-40"
                                    :class="filterChipClass(hasFilterTag(tag.id))"
                                    :disabled="filterTagsBusy"
                                    @click="toggleFilterTag(tag.id)"
                                >
                                    {{ tag.name }}
                                </button>
                            </div>
                        </div>
                    </div>
                </UiCard>

                <UiCard title="Цены">
                    <p class="mb-3 text-sm text-bo-muted">
                        Пустая цена + выкл — позиция убирается.
                    </p>
                    <ul class="divide-y divide-bo-border border border-bo-border">
                        <li
                            v-for="row in priceRows"
                            :key="String(row.sizeCode ?? 'legacy')"
                            class="space-y-2 px-3 py-2.5"
                        >
                            <div class="text-sm text-bo-fg">{{ row.label }}</div>
                            <UiInput v-model="row.priceRubles" type="number" placeholder="₽" />
                            <UiToggle
                                v-model="row.isAvailable"
                                label-on="В продаже"
                                label-off="Скрыта"
                            />
                        </li>
                    </ul>
                </UiCard>

                <UiCard title="Пищевая ценность">
                    <div class="grid gap-3">
                        <UiFormField label="Вес (г)">
                            <UiInput v-model="form.weight" type="number" />
                        </UiFormField>
                        <UiFormField label="База КБЖУ">
                            <select
                                v-model="form.basis"
                                class="mt-1 h-11 w-full border border-bo-border bg-bo-field px-3 text-sm"
                            >
                                <option value="per_100g">на 100 г</option>
                                <option value="per_portion">на порцию</option>
                            </select>
                        </UiFormField>
                        <UiFormField label="Ккал">
                            <UiInput v-model="form.calories" type="number" />
                        </UiFormField>
                        <UiFormField label="Белки">
                            <UiInput v-model="form.proteins" type="number" />
                        </UiFormField>
                        <UiFormField label="Жиры">
                            <UiInput v-model="form.fats" type="number" />
                        </UiFormField>
                        <UiFormField label="Углеводы">
                            <UiInput v-model="form.carbs" type="number" />
                        </UiFormField>
                    </div>
                </UiCard>
            </div>

            <div class="space-y-4 lg:col-span-2">
                <UiCard title="Состав">
                    <UiFormField label="Ингредиенты">
                        <UiChipInput
                            v-model="form.ingredients"
                            placeholder="Введи и нажми Enter"
                        />
                    </UiFormField>
                </UiCard>

                <UiCard title="Размеры порций">
                <UiFormField :error="fieldErrors.size_grid">
                    <ul
                        v-if="sizeGrid.length > 0"
                        class="mb-3 divide-y divide-bo-border border border-bo-border"
                    >
                        <li
                            v-for="(row, index) in sizeGrid"
                            :key="`size-${index}`"
                            class="grid gap-2 px-3 py-2.5 sm:grid-cols-6"
                        >
                            <UiInput v-model="row.code" placeholder="код" />
                            <UiInput v-model="row.label" placeholder="подпись" />
                            <select
                                v-model="row.unit"
                                class="h-11 border border-bo-border bg-bo-field px-3 text-sm"
                            >
                                <option
                                    v-for="unit in SIZE_UNIT_OPTIONS"
                                    :key="unit.value"
                                    :value="unit.value"
                                >
                                    {{ unit.label }}
                                </option>
                            </select>
                            <UiInput v-model="row.amount" type="number" placeholder="кол-во" />
                            <UiToggle
                                v-model="row.is_active"
                                label-on="Активен"
                                label-off="Выкл"
                            />
                            <UiButton class="!h-9 !px-2.5" @click="removeSizeRow(index)">×</UiButton>
                        </li>
                    </ul>
                    <UiButton @click="addSizeRow">Добавить размер</UiButton>
                </UiFormField>
            </UiCard>

            <UiCard title="Связанные товары">
                <p class="mb-3 text-sm text-bo-muted">
                    Направленные связи A→B (например закуска → соус). Не путать с флагом
                    «сопутствующее».
                </p>
                <ul
                    v-if="relatedRows.length > 0"
                    class="mb-3 divide-y divide-bo-border border border-bo-border"
                >
                    <li
                        v-for="row in relatedRows"
                        :key="row.id"
                        class="flex items-center gap-2 px-3 py-2.5"
                    >
                        <span class="min-w-0 flex-1 text-sm">{{ row.name }}</span>
                        <UiButton class="!h-9 !px-2.5" @click="removeRelated(row.id)">×</UiButton>
                    </li>
                </ul>
                <div class="flex flex-wrap gap-2">
                    <select
                        v-model="addRelatedId"
                        class="h-11 min-w-[14rem] flex-1 border border-bo-border bg-bo-field px-3 text-sm"
                    >
                        <option value="">Добавить связанный…</option>
                        <option
                            v-for="item in relatedOptions"
                            :key="item.id"
                            :value="String(item.id)"
                        >
                            {{ item.name }}
                        </option>
                    </select>
                    <UiButton :disabled="!addRelatedId" @click="addRelated">Добавить</UiButton>
                </div>
            </UiCard>

            <UiCard title="Техкарта">
                <UiFormField :error="fieldErrors.tech_card">
                    <div v-if="hasSizeGrid" class="mb-3 flex flex-wrap gap-2">
                        <button
                            v-for="size in sizeGrid"
                            :key="size.code"
                            type="button"
                            class="border px-3 py-1.5 text-sm"
                            :class="
                                selectedSizeCode === size.code
                                    ? 'border-bo-accent bg-bo-accent/10'
                                    : 'border-bo-border'
                            "
                            @click="selectedSizeCode = size.code"
                        >
                            {{ size.label || size.code }}
                        </button>
                    </div>
                    <ul
                        v-if="activeTechLines.length > 0"
                        class="mb-3 divide-y divide-bo-border border border-bo-border"
                    >
                        <li
                            v-for="(row, index) in activeTechLines"
                            :key="`${row.ingredient_ref}-${index}`"
                            class="flex flex-wrap items-end gap-2 px-3 py-2.5"
                        >
                            <div class="min-w-[10rem] flex-1 text-sm text-bo-fg">
                                {{ ingredientLabel(row.ingredient_ref) }}
                            </div>
                            <div class="w-28">
                                <UiInput
                                    v-model="row.quantity"
                                    type="number"
                                    placeholder="Кол-во"
                                />
                            </div>
                            <div class="w-24">
                                <UiInput v-model="row.unit" placeholder="Ед." />
                            </div>
                            <UiButton class="!h-9 !px-2.5" @click="removeTechLine(index)">
                                ×
                            </UiButton>
                        </li>
                    </ul>
                    <div class="flex flex-wrap gap-2">
                        <select
                            v-model="addIngredientId"
                            class="min-w-0 flex-1 border border-bo-border bg-bo-field px-4 py-2.5 text-sm focus:border-bo-accent focus:outline-none"
                        >
                            <option value="">Добавить ингредиент…</option>
                            <option
                                v-for="item in availableIngredients"
                                :key="item.id"
                                :value="String(item.id)"
                            >
                                {{ item.name }}{{ item.unit ? ` · ${item.unit}` : "" }}
                            </option>
                        </select>
                        <UiButton :disabled="!addIngredientId" @click="addTechLine">
                            Добавить
                        </UiButton>
                    </div>
                </UiFormField>
            </UiCard>

                <UiCard title="Фото">
                    <CatalogProductImagesDraft
                        v-model="draftImages"
                        v-model:deleted-ids="deletedImageIds"
                    />
                </UiCard>
            </div>
        </div>
    </div>
</template>

<style scoped>
.product-edit :deep(section > header) {
    padding: 1rem 1.25rem 0.5rem;
    gap: 0.5rem;
}

.product-edit :deep(section > header h2) {
    font-size: 0.95rem;
}

.product-edit :deep(section > div.p-6) {
    padding: 1rem 1.25rem 1.25rem;
}

.product-edit :deep(.mb-2) {
    margin-bottom: 0.5rem;
}

.product-edit :deep(input.mt-2),
.product-edit :deep(.mt-2) {
    margin-top: 0.375rem;
}
</style>
