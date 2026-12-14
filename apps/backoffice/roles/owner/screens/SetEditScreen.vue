<script setup>
import { computed, onMounted, reactive, ref, watch } from "vue";
import { useRoute, useRouter } from "vue-router";
import {
    deleteCatalogSetImage,
    getCatalogSet,
    saveSetPrice,
    storeCatalogSet,
    updateCatalogSet,
    updateCatalogSetImage,
    uploadCatalogSetImage,
} from "../../../api/catalog.js";
import CatalogProductImagesDraft from "../components/catalog/CatalogProductImagesDraft.vue";
import UiButton from "../../../shell/components/ui/UiButton.vue";
import UiCard from "../../../shell/components/ui/UiCard.vue";
import UiFormField from "../../../shell/components/ui/UiFormField.vue";
import UiInput from "../../../shell/components/ui/UiInput.vue";
import UiToggle from "../../../shell/components/ui/UiToggle.vue";
import { useApi } from "../../../shell/composables/useApi.js";
import { useToast } from "../../../shell/composables/useToast.js";
import { fetchAllProducts } from "../composables/fetchAllProducts.js";

const route = useRoute();
const router = useRouter();
const toast = useToast();
const loadApi = useApi();
const saveApi = useApi();

const isNew = computed(() => route.params.id === "new");
const setId = computed(() => (isNew.value ? null : Number(route.params.id)));

const products = ref([]);
const draftImages = ref([]);
const deletedImageIds = ref([]);
const addProductId = ref("");
const addSizeCode = ref("");
const fieldErrors = reactive({});
const form = reactive({
    name: "",
    slug: "",
    description: "",
    isActive: true,
    isOnVitrine: false,
    isAvailable: false,
    priceRubles: "",
    /** @type {Array<{ catalog_item_id: number, quantity: string, size_code: string|null }>} */
    lines: [],
});

const title = computed(() => {
    if (isNew.value) {
        return "Новый набор";
    }
    const name = String(form.name ?? "").trim();
    return name !== "" ? name : "Набор";
});

const productNameById = computed(
    () => new Map(products.value.map((item) => [Number(item.id), item.name])),
);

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

function applyDetail(payload) {
    form.name = payload?.name ?? "";
    form.slug = payload?.slug ?? "";
    form.description = payload?.description ?? "";
    form.isActive = (payload?.status ?? "active") === "active";
    form.isOnVitrine = Boolean(payload?.is_on_vitrine);
    form.isAvailable = Boolean(payload?.is_available);
    form.priceRubles = payload?.has_price ? kopecksToRubles(payload.price_kopecks) : "";
    form.lines = (payload?.lines ?? []).map((line) => ({
        catalog_item_id: Number(line.catalog_item_id),
        quantity: String(line.quantity),
        size_code:
            line.size_code != null && String(line.size_code) !== ""
                ? String(line.size_code)
                : null,
    }));
    draftImages.value = mapImages(payload);
    deletedImageIds.value = [];
    addProductId.value = "";
    addSizeCode.value = "";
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
        fieldErrors.lines = "Для товаров с сеткой размеров нужен размер";
    }
    return Object.keys(fieldErrors).length === 0;
}

/**
 * @param {number} id
 */
async function syncImages(id) {
    for (const imageId of deletedImageIds.value) {
        await deleteCatalogSetImage(id, imageId);
    }
    for (const [index, row] of draftImages.value.entries()) {
        if (row.isNew && row.file) {
            await uploadCatalogSetImage(id, row.file, {
                focus_x: Number(row.focus_x ?? 50),
                focus_y: Number(row.focus_y ?? 50),
            });
            continue;
        }
        if (row.id != null) {
            await updateCatalogSetImage(id, row.id, {
                focus_x: Number(row.focus_x ?? 50),
                focus_y: Number(row.focus_y ?? 50),
                sort_order: index,
            });
        }
    }
}

async function load() {
    clearErrors();
    try {
        if (isNew.value) {
            applyDetail(null);
            products.value = await loadApi.run(() => fetchAllProducts());
            return;
        }
        const [payload, allProducts] = await loadApi.run(() =>
            Promise.all([getCatalogSet(setId.value), fetchAllProducts()]),
        );
        products.value = allProducts;
        applyDetail(payload);
    } catch (err) {
        toast.error(err instanceof Error ? err.message : "Не удалось загрузить набор");
        router.push({ name: "owner-catalog", query: { section: "sets" } });
    }
}

async function save() {
    if (!validate()) {
        toast.error("Проверьте поля");
        return;
    }
    const body = {
        name: form.name.trim(),
        slug: form.slug.trim() || null,
        description: form.description.trim() || null,
        status: form.isActive ? "active" : "archived",
        is_on_vitrine: Boolean(form.isOnVitrine),
        lines: form.lines.map((line) => ({
            catalog_item_id: line.catalog_item_id,
            quantity: Number(line.quantity),
            size_code: line.size_code ?? null,
        })),
    };
    try {
        const result = await saveApi.run(async () => {
            const saved = setId.value
                ? await updateCatalogSet(setId.value, body)
                : await storeCatalogSet(body);
            const id = Number(saved?.id ?? setId.value);
            if (id > 0) {
                await syncImages(id);
                const priceKopecks = rublesToKopecks(form.priceRubles);
                if (priceKopecks !== null) {
                    await saveSetPrice(id, {
                        is_available: Boolean(form.isAvailable),
                        price_kopecks: priceKopecks,
                    });
                }
            }
            return saved;
        });
        toast.success(setId.value ? "Сохранено" : "Создано");
        if (isNew.value && result?.id) {
            await router.replace({ name: "owner-catalog-set", params: { id: result.id } });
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
    <div class="set-edit mx-auto w-full max-w-7xl space-y-4 px-4 py-5 sm:px-6 lg:px-10 lg:py-7">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-3">
                <UiButton
                    class="!bg-white/10 !text-bo-fg"
                    @click="router.push({ name: 'owner-catalog', query: { section: 'sets' } })"
                >
                    К наборам
                </UiButton>
                <h1 class="text-lg font-semibold tracking-tight text-bo-fg">{{ title }}</h1>
            </div>
            <div class="flex flex-wrap items-center gap-3">
                <UiToggle
                    v-model="form.isActive"
                    label-on="Активен"
                    label-off="В архиве"
                    :disabled="loadApi.loading"
                />
                <UiToggle
                    v-model="form.isOnVitrine"
                    label-on="На витрине"
                    label-off="Скрыт"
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
                        <UiFormField label="Slug">
                            <UiInput v-model="form.slug" placeholder="авто из названия" />
                        </UiFormField>
                        <UiFormField label="Описание">
                            <UiInput v-model="form.description" />
                        </UiFormField>
                    </div>
                </UiCard>

                <UiCard title="Цена">
                    <div class="space-y-3">
                        <UiFormField label="Цена (₽)">
                            <UiInput v-model="form.priceRubles" type="number" placeholder="0" />
                        </UiFormField>
                        <UiToggle
                            v-model="form.isAvailable"
                            label-on="В продаже"
                            label-off="Скрыт"
                        />
                    </div>
                </UiCard>
            </div>

            <div class="space-y-4 lg:col-span-2">
                <UiCard title="Состав">
                    <p v-if="fieldErrors.lines" class="mb-3 text-sm text-bo-danger">
                        {{ fieldErrors.lines }}
                    </p>
                    <div class="space-y-3">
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
                            <UiButton class="!h-9 !px-2.5" @click="removeLine(index)">×</UiButton>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <select
                                v-model="addProductId"
                                class="h-11 min-w-[12rem] flex-1 border border-bo-border bg-bo-bg px-3 text-sm text-bo-fg"
                                @change="addSizeCode = ''"
                            >
                                <option value="">Товар…</option>
                                <option
                                    v-for="item in products"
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
                                :disabled="
                                    !addProductId || (addProductSizes.length > 0 && !addSizeCode)
                                "
                                @click="addLine"
                            >
                                Добавить
                            </UiButton>
                        </div>
                    </div>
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
