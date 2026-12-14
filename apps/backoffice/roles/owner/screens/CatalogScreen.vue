<script setup>
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from "vue";
import { useRouter } from "vue-router";
import {
    deleteProduct,
    listFilterTags,
    replaceProductFilterTags,
    replaceProductRelations,
    saveItemPrice,
    updateProductFlags,
} from "../../../api/catalog.js";
import { useApi } from "../../../shell/composables/useApi.js";
import { useClientList } from "../../../shell/composables/useClientList.js";
import { useToast } from "../../../shell/composables/useToast.js";
import ShellIcon from "../../../shell/components/ShellIcon.vue";
import UiButton from "../../../shell/components/ui/UiButton.vue";
import UiCard from "../../../shell/components/ui/UiCard.vue";
import UiConfirmDialog from "../../../shell/components/ui/UiConfirmDialog.vue";
import UiInput from "../../../shell/components/ui/UiInput.vue";
import UiPagination from "../../../shell/components/ui/UiPagination.vue";
import UiTable from "../../../shell/components/ui/UiTable.vue";
import { fetchAllProducts } from "../composables/fetchAllProducts.js";

defineProps({
    /** Без внешней рамки страницы — для хаба «Каталог». */
    embedded: { type: Boolean, default: false },
});

const FLAG_CHIPS = [
    { key: "is_on_vitrine", label: "витрина" },
    { key: "is_roll", label: "ролл" },
    { key: "is_hot", label: "горячее" },
    { key: "is_complement", label: "комплект" },
    { key: "is_gift", label: "подарок" },
    { key: "is_accompanying", label: "сопутств." },
];

const router = useRouter();
const toast = useToast();
const catalogApi = useApi();
const deleteApi = useApi();

/** @type {import('vue').Ref<string[]>} */
const selectedFlagKeys = ref([]);
/** @type {import('vue').Ref<number[]>} */
const selectedTagIds = ref([]);

const { searchQuery, page, perPage, total, pageItems, setItems, resetPage, allItems } =
    useClientList({
        perPage: 20,
        getHaystack: (row) => `${row.name ?? ""} ${row.sku ?? ""} ${row.id ?? ""}`,
        matches: (row) => productMatchesListingFilters(row),
    });

const confirmOpen = ref(false);
/** @type {import('vue').Ref<{ id: number, title: string }|null>} */
const deleteTarget = ref(null);
/** @type {Record<number, boolean>} */
const flagsBusyById = reactive({});
/** @type {import('vue').Ref<Array<{ id: number, name: string }>>} */
const filterTagsDictionary = ref([]);

const hasListingFilters = computed(
    () => selectedFlagKeys.value.length > 0 || selectedTagIds.value.length > 0,
);

/**
 * AND по выбранным флагам и тегам.
 * @param {Record<string, unknown>} row
 */
function productMatchesListingFilters(row) {
    for (const key of selectedFlagKeys.value) {
        if (!row?.[key]) {
            return false;
        }
    }
    const tagIds = Array.isArray(row?.filter_tag_ids) ? row.filter_tag_ids.map(Number) : [];
    for (const tagId of selectedTagIds.value) {
        if (!tagIds.includes(Number(tagId))) {
            return false;
        }
    }
    return true;
}

/** @param {string} key */
function isFlagFilterOn(key) {
    return selectedFlagKeys.value.includes(key);
}

/** @param {number|string} tagId */
function isTagFilterOn(tagId) {
    return selectedTagIds.value.includes(Number(tagId));
}

/** @param {string} key */
function toggleFlagFilter(key) {
    if (isFlagFilterOn(key)) {
        selectedFlagKeys.value = selectedFlagKeys.value.filter((item) => item !== key);
        return;
    }
    selectedFlagKeys.value = [...selectedFlagKeys.value, key];
}

/** @param {number|string} tagId */
function toggleTagFilter(tagId) {
    const id = Number(tagId);
    if (!Number.isFinite(id) || id < 1) {
        return;
    }
    if (isTagFilterOn(id)) {
        selectedTagIds.value = selectedTagIds.value.filter((item) => item !== id);
        return;
    }
    selectedTagIds.value = [...selectedTagIds.value, id];
}

function clearListingFilters() {
    selectedFlagKeys.value = [];
    selectedTagIds.value = [];
}

watch([selectedFlagKeys, selectedTagIds], () => {
    resetPage();
});
/** @type {import('vue').Ref<number|null>} */
const priceOpenId = ref(null);
/** @type {import('vue').Ref<number|null>} */
const tagsOpenId = ref(null);
/** @type {import('vue').Ref<number|null>} */
const relatedOpenId = ref(null);
/** @type {Record<number, Array<{ sizeCode: string|null, label: string, priceRubles: string }>>} */
const priceDraftById = reactive({});
/** @type {Record<number, boolean>} */
const priceBusyById = reactive({});
/** @type {Record<number, boolean>} */
const tagsBusyById = reactive({});
/** @type {Record<number, boolean>} */
const relatedBusyById = reactive({});
const priceRootEls = reactive(/** @type {Record<number, HTMLElement|null>} */ ({}));
const tagsRootEls = reactive(/** @type {Record<number, HTMLElement|null>} */ ({}));
const relatedRootEls = reactive(/** @type {Record<number, HTMLElement|null>} */ ({}));

const columns = [
    { key: "thumb", label: "", width: "56px" },
    { key: "name", label: "Название" },
    { key: "price", label: "Цена", width: "140px" },
    { key: "tags", label: "Теги", width: "120px" },
    { key: "related", label: "Связи", width: "120px" },
    { key: "flags", label: "Свойства", width: "280px" },
    { key: "sizes", label: "Размеры", width: "100px" },
    { key: "actions", label: "", width: "112px" },
];

/** @param {Record<string, unknown>} row */
function sizeCount(row) {
    const grid = Array.isArray(row?.size_grid) ? row.size_grid : [];
    return grid.filter((size) => size?.is_active !== false).length;
}

/** @param {boolean} on */
function flagChipClass(on) {
    return on
        ? "border-bo-accent/60 bg-bo-accent/15 text-bo-fg"
        : "border-bo-border bg-white/[0.04] text-bo-muted hover:border-bo-border-strong hover:text-bo-fg";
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
 * @param {Record<string, unknown>} row
 */
function priceSummary(row) {
    const prices = Array.isArray(row?.prices) ? row.prices : [];
    if (prices.length === 0) {
        return "—";
    }
    const rubles = prices.map((entry) => Math.trunc(Number(entry.price_kopecks ?? 0) / 100));
    const min = Math.min(...rubles);
    const max = Math.max(...rubles);
    if (min === max) {
        return `${min} ₽`;
    }
    return `от ${min} ₽`;
}

/**
 * @param {Record<string, unknown>} row
 */
function tagsSummary(row) {
    const ids = Array.isArray(row?.filter_tag_ids) ? row.filter_tag_ids : [];
    return ids.length > 0 ? `${ids.length}` : "—";
}

/**
 * @param {Record<string, unknown>} row
 */
function relatedSummary(row) {
    const ids = Array.isArray(row?.related_product_ids) ? row.related_product_ids : [];
    return ids.length > 0 ? `${ids.length}` : "—";
}

/**
 * @param {Record<string, unknown>} row
 */
function relatedOptionsFor(row) {
    const selfId = Number(row?.id);
    return (allItems.value || [])
        .filter((item) => Number(item.id) !== selfId)
        .map((item) => ({
            id: Number(item.id),
            name: String(item.name ?? `#${item.id}`),
        }))
        .sort((a, b) => a.name.localeCompare(b.name, "ru"));
}

/**
 * @param {Record<string, unknown>} row
 * @param {number} tagId
 */
function rowHasTag(row, tagId) {
    const ids = Array.isArray(row?.filter_tag_ids) ? row.filter_tag_ids : [];
    return ids.some((id) => Number(id) === Number(tagId));
}

/**
 * @param {Record<string, unknown>} row
 */
function buildPriceDraft(row) {
    const prices = Array.isArray(row?.prices) ? row.prices : [];
    const grid = Array.isArray(row?.size_grid)
        ? row.size_grid.filter((size) => size?.is_active !== false)
        : [];
    if (grid.length === 0) {
        const entry = prices.find(
            (rowPrice) => rowPrice.size_code == null || String(rowPrice.size_code) === "",
        );
        return [
            {
                sizeCode: null,
                label: "Цена",
                priceRubles: entry ? kopecksToRubles(entry.price_kopecks) : "",
            },
        ];
    }
    return grid.map((size) => {
        const code = String(size.code);
        const entry = prices.find((rowPrice) => String(rowPrice.size_code ?? "") === code);
        return {
            sizeCode: code,
            label: String(size.label || code),
            priceRubles: entry ? kopecksToRubles(entry.price_kopecks) : "",
        };
    });
}

/**
 * @param {Record<string, unknown>} row
 */
function togglePriceDropdown(row) {
    const id = Number(row.id);
    if (!Number.isFinite(id) || id < 1) {
        return;
    }
    tagsOpenId.value = null;
    relatedOpenId.value = null;
    if (priceOpenId.value === id) {
        priceOpenId.value = null;
        return;
    }
    priceDraftById[id] = buildPriceDraft(row);
    priceOpenId.value = id;
}

/**
 * @param {Record<string, unknown>} row
 */
function toggleTagsDropdown(row) {
    const id = Number(row.id);
    if (!Number.isFinite(id) || id < 1) {
        return;
    }
    priceOpenId.value = null;
    relatedOpenId.value = null;
    tagsOpenId.value = tagsOpenId.value === id ? null : id;
}

/**
 * @param {Record<string, unknown>} row
 */
function toggleRelatedDropdown(row) {
    const id = Number(row.id);
    if (!Number.isFinite(id) || id < 1) {
        return;
    }
    priceOpenId.value = null;
    tagsOpenId.value = null;
    relatedOpenId.value = relatedOpenId.value === id ? null : id;
}

/**
 * @param {Record<string, unknown>} row
 * @param {number} relatedId
 */
function rowHasRelated(row, relatedId) {
    const ids = Array.isArray(row?.related_product_ids) ? row.related_product_ids : [];
    return ids.some((id) => Number(id) === Number(relatedId));
}

/**
 * @param {Record<string, unknown>} row
 */
async function savePriceDraft(row) {
    const id = Number(row.id);
    const draft = priceDraftById[id];
    if (!Array.isArray(draft) || priceBusyById[id]) {
        return;
    }
    priceBusyById[id] = true;
    try {
        const saved = [];
        for (const entry of draft) {
            const priceKopecks = rublesToKopecks(entry.priceRubles);
            if (priceKopecks === null) {
                throw new Error(`Укажи цену для «${entry.label}»`);
            }
            const payload = await saveItemPrice(id, {
                price_kopecks: priceKopecks,
                size_code: entry.sizeCode,
            });
            saved.push(payload);
        }
        row.prices = saved.map((payload) => ({
            catalog_item_id: Number(payload?.catalog_item_id ?? id),
            size_code: payload?.size_code ?? null,
            price_kopecks: Number(payload?.price_kopecks ?? 0),
            price_rubles: Number(
                payload?.price_rubles ?? Math.trunc(Number(payload?.price_kopecks ?? 0) / 100),
            ),
        }));
        toast.success("Цена сохранена");
        priceOpenId.value = null;
    } catch (err) {
        toast.error(err instanceof Error ? err.message : "Не удалось сохранить цену");
    } finally {
        delete priceBusyById[id];
    }
}

/**
 * @param {Record<string, unknown>} row
 * @param {number} tagId
 */
async function toggleRowTag(row, tagId) {
    const id = Number(row.id);
    const tag = Number(tagId);
    if (!Number.isFinite(id) || id < 1 || !Number.isFinite(tag) || tag < 1 || tagsBusyById[id]) {
        return;
    }
    const previous = Array.isArray(row.filter_tag_ids)
        ? row.filter_tag_ids.map(Number).filter((value) => value > 0)
        : [];
    const next = previous.includes(tag)
        ? previous.filter((value) => value !== tag)
        : [...previous, tag];
    row.filter_tag_ids = next;
    tagsBusyById[id] = true;
    try {
        const saved = await replaceProductFilterTags(id, { filter_tag_ids: next });
        row.filter_tag_ids = Array.isArray(saved?.filter_tag_ids)
            ? saved.filter_tag_ids.map(Number).filter((value) => value > 0)
            : next;
    } catch (err) {
        row.filter_tag_ids = previous;
        toast.error(err instanceof Error ? err.message : "Не удалось сохранить теги");
    } finally {
        delete tagsBusyById[id];
    }
}

/**
 * @param {Record<string, unknown>} row
 * @param {number} relatedId
 */
async function toggleRowRelated(row, relatedId) {
    const id = Number(row.id);
    const related = Number(relatedId);
    if (
        !Number.isFinite(id) ||
        id < 1 ||
        !Number.isFinite(related) ||
        related < 1 ||
        related === id ||
        relatedBusyById[id]
    ) {
        return;
    }
    const previous = Array.isArray(row.related_product_ids)
        ? row.related_product_ids.map(Number).filter((value) => value > 0)
        : [];
    const next = previous.includes(related)
        ? previous.filter((value) => value !== related)
        : [...previous, related];
    row.related_product_ids = next;
    relatedBusyById[id] = true;
    try {
        const saved = await replaceProductRelations(id, { related_product_ids: next });
        row.related_product_ids = Array.isArray(saved?.related_product_ids)
            ? saved.related_product_ids.map(Number).filter((value) => value > 0)
            : next;
    } catch (err) {
        row.related_product_ids = previous;
        toast.error(err instanceof Error ? err.message : "Не удалось сохранить связи");
    } finally {
        delete relatedBusyById[id];
    }
}

/**
 * @param {MouseEvent} event
 */
function onDocumentClick(event) {
    const target = event.target;
    if (!(target instanceof Node)) {
        return;
    }
    const openPriceId = priceOpenId.value;
    if (openPriceId != null) {
        const root = priceRootEls[openPriceId];
        if (root instanceof HTMLElement && !root.contains(target)) {
            priceOpenId.value = null;
        }
    }
    const openTagsId = tagsOpenId.value;
    if (openTagsId != null) {
        const root = tagsRootEls[openTagsId];
        if (root instanceof HTMLElement && !root.contains(target)) {
            tagsOpenId.value = null;
        }
    }
    const openRelatedId = relatedOpenId.value;
    if (openRelatedId != null) {
        const root = relatedRootEls[openRelatedId];
        if (root instanceof HTMLElement && !root.contains(target)) {
            relatedOpenId.value = null;
        }
    }
}

const deleteConfirmMessage = computed(() => {
    const target = deleteTarget.value;
    if (!target) {
        return "";
    }
    return `Удалить «${target.title}»? Это действие нельзя отменить.`;
});

function isRowBusy(rowId) {
    return Boolean(flagsBusyById[Number(rowId)]);
}

/**
 * @param {Record<string, unknown>} row
 */
function rowFlags(row) {
    return {
        is_roll: Boolean(row.is_roll),
        is_hot: Boolean(row.is_hot),
        is_complement: Boolean(row.is_complement),
        is_gift: Boolean(row.is_gift),
        is_accompanying: Boolean(row.is_accompanying),
        is_on_vitrine: Boolean(row.is_on_vitrine),
    };
}

/**
 * @param {Record<string, unknown>} row
 * @param {string} key
 */
async function toggleFlagChip(row, key) {
    const id = Number(row.id);
    if (!Number.isFinite(id) || id < 1 || isRowBusy(id)) {
        return;
    }
    const previous = rowFlags(row);
    const next = { ...previous, [key]: !previous[key] };
    Object.assign(row, next);

    flagsBusyById[id] = true;
    try {
        const saved = await updateProductFlags(id, next);
        Object.assign(row, {
            is_roll: Boolean(saved?.is_roll),
            is_hot: Boolean(saved?.is_hot),
            is_complement: Boolean(saved?.is_complement),
            is_gift: Boolean(saved?.is_gift),
            is_accompanying: Boolean(saved?.is_accompanying),
            is_on_vitrine: Boolean(saved?.is_on_vitrine),
        });
    } catch (err) {
        Object.assign(row, previous);
        toast.error(err instanceof Error ? err.message : "Не удалось сохранить свойство");
    } finally {
        delete flagsBusyById[id];
    }
}

async function load() {
    try {
        const [items, tagsPayload] = await catalogApi.run(() =>
            Promise.all([fetchAllProducts(), listFilterTags()]),
        );
        setItems(items);
        filterTagsDictionary.value = Array.isArray(tagsPayload?.items) ? tagsPayload.items : [];
    } catch (err) {
        toast.error(err instanceof Error ? err.message : "Не удалось загрузить каталог");
    }
}

function openCreate() {
    router.push({ name: "owner-catalog-product", params: { id: "new" } });
}

function openEdit(row) {
    router.push({ name: "owner-catalog-product", params: { id: row.id } });
}

function askDelete(row) {
    deleteTarget.value = { id: Number(row.id), title: String(row.name || `#${row.id}`) };
    confirmOpen.value = true;
}

async function confirmDelete() {
    const target = deleteTarget.value;
    confirmOpen.value = false;
    deleteTarget.value = null;
    if (!target?.id) {
        return;
    }
    try {
        await deleteApi.run(() => deleteProduct(target.id));
        toast.success("Удалено");
        await load();
    } catch (err) {
        toast.error(err instanceof Error ? err.message : "Не удалось удалить");
    }
}

onMounted(() => {
    document.addEventListener("click", onDocumentClick);
    load();
});

onBeforeUnmount(() => {
    document.removeEventListener("click", onDocumentClick);
});
</script>

<template>
    <div
        :class="
            embedded
                ? 'space-y-8'
                : 'mx-auto w-full max-w-7xl space-y-8 px-4 py-6 sm:px-6 lg:px-10 lg:py-10'
        "
    >
        <UiCard title="Товары справочника">
            <template #actions>
                <UiButton @click="openCreate">+ Товар</UiButton>
            </template>

            <div class="mb-4 space-y-3">
                <div class="max-w-md">
                    <UiInput
                        v-model="searchQuery"
                        type="search"
                        placeholder="Поиск по названию или артикулу"
                    />
                </div>
                <div class="space-y-2">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="text-xs text-bo-muted">Свойства</span>
                        <button
                            v-for="chip in FLAG_CHIPS"
                            :key="`filter-flag-${chip.key}`"
                            type="button"
                            class="inline-flex h-7 items-center border px-2 text-[11px] font-medium transition-colors"
                            :class="flagChipClass(isFlagFilterOn(chip.key))"
                            :aria-pressed="isFlagFilterOn(chip.key) ? 'true' : 'false'"
                            @click="toggleFlagFilter(chip.key)"
                        >
                            {{ chip.label }}
                        </button>
                    </div>
                    <div v-if="filterTagsDictionary.length > 0" class="flex flex-wrap items-center gap-2">
                        <span class="text-xs text-bo-muted">Теги</span>
                        <button
                            v-for="tag in filterTagsDictionary"
                            :key="`filter-tag-${tag.id}`"
                            type="button"
                            class="inline-flex h-7 items-center border px-2 text-[11px] font-medium transition-colors"
                            :class="flagChipClass(isTagFilterOn(tag.id))"
                            :aria-pressed="isTagFilterOn(tag.id) ? 'true' : 'false'"
                            @click="toggleTagFilter(tag.id)"
                        >
                            {{ tag.name }}
                        </button>
                    </div>
                    <button
                        v-if="hasListingFilters"
                        type="button"
                        class="text-xs text-bo-muted underline-offset-2 hover:text-bo-fg hover:underline"
                        @click="clearListingFilters"
                    >
                        Сбросить фильтры
                    </button>
                </div>
            </div>

            <UiTable
                :columns="columns"
                :rows="pageItems"
                :loading="catalogApi.loading"
                empty-text="Ничего не найдено"
            >
                <template #cell-thumb="{ row }">
                    <div
                        class="h-10 w-10 overflow-hidden border border-bo-border bg-white/[0.04]"
                    >
                        <img
                            v-if="row.image_url"
                            :src="String(row.image_url)"
                            alt=""
                            class="h-full w-full object-cover"
                            :style="{
                                objectPosition: `${row.image_focus_x ?? 50}% ${row.image_focus_y ?? 50}%`,
                            }"
                        />
                    </div>
                </template>
                <template #cell-price="{ row }">
                    <div
                        :ref="(el) => (priceRootEls[Number(row.id)] = el)"
                        class="relative"
                        @click.stop
                    >
                        <button
                            type="button"
                            class="inline-flex h-7 items-center border border-bo-border bg-white/[0.04] px-2.5 text-xs text-bo-fg hover:border-bo-border-strong"
                            :aria-expanded="priceOpenId === Number(row.id)"
                            @click="togglePriceDropdown(row)"
                        >
                            {{ priceSummary(row) }}
                        </button>
                        <div
                            v-if="priceOpenId === Number(row.id)"
                            class="absolute left-0 z-40 mt-2 w-56 border border-bo-border bg-bo-elevated p-3 shadow-bo-lg"
                        >
                            <div class="space-y-2">
                                <div
                                    v-for="(entry, index) in priceDraftById[Number(row.id)] ?? []"
                                    :key="`${entry.sizeCode ?? 'base'}-${index}`"
                                    class="space-y-1"
                                >
                                    <span class="text-xs text-bo-muted">{{ entry.label }}</span>
                                    <UiInput
                                        v-model="entry.priceRubles"
                                        type="number"
                                        placeholder="0"
                                    />
                                </div>
                            </div>
                            <div class="mt-3 flex justify-end gap-2">
                                <UiButton
                                    class="!h-8 !px-2.5 text-xs"
                                    :disabled="priceBusyById[Number(row.id)]"
                                    @click="priceOpenId = null"
                                >
                                    Отмена
                                </UiButton>
                                <UiButton
                                    class="!h-8 !px-2.5 text-xs"
                                    :disabled="priceBusyById[Number(row.id)]"
                                    @click="savePriceDraft(row)"
                                >
                                    Сохранить
                                </UiButton>
                            </div>
                        </div>
                    </div>
                </template>
                <template #cell-tags="{ row }">
                    <div
                        :ref="(el) => (tagsRootEls[Number(row.id)] = el)"
                        class="relative"
                        @click.stop
                    >
                        <button
                            type="button"
                            class="inline-flex h-7 items-center border border-bo-border bg-white/[0.04] px-2.5 text-xs text-bo-fg hover:border-bo-border-strong"
                            :aria-expanded="tagsOpenId === Number(row.id)"
                            @click="toggleTagsDropdown(row)"
                        >
                            Теги · {{ tagsSummary(row) }}
                        </button>
                        <div
                            v-if="tagsOpenId === Number(row.id)"
                            class="absolute left-0 z-40 mt-2 w-64 border border-bo-border bg-bo-elevated p-3 shadow-bo-lg"
                        >
                            <p
                                v-if="filterTagsDictionary.length === 0"
                                class="text-sm text-bo-muted"
                            >
                                Словарь пуст — вкладка «Теги».
                            </p>
                            <div v-else class="flex flex-wrap gap-1">
                                <button
                                    v-for="tag in filterTagsDictionary"
                                    :key="tag.id"
                                    type="button"
                                    class="inline-flex h-7 items-center border px-2 text-[11px] font-medium transition-colors disabled:cursor-not-allowed disabled:opacity-40"
                                    :class="flagChipClass(rowHasTag(row, tag.id))"
                                    :disabled="tagsBusyById[Number(row.id)]"
                                    @click="toggleRowTag(row, tag.id)"
                                >
                                    {{ tag.name }}
                                </button>
                            </div>
                        </div>
                    </div>
                </template>
                <template #cell-related="{ row }">
                    <div
                        :ref="(el) => (relatedRootEls[Number(row.id)] = el)"
                        class="relative"
                        @click.stop
                    >
                        <button
                            type="button"
                            class="inline-flex h-7 items-center border border-bo-border bg-white/[0.04] px-2.5 text-xs text-bo-fg hover:border-bo-border-strong"
                            :aria-expanded="relatedOpenId === Number(row.id)"
                            @click="toggleRelatedDropdown(row)"
                        >
                            Связи · {{ relatedSummary(row) }}
                        </button>
                        <div
                            v-if="relatedOpenId === Number(row.id)"
                            class="absolute left-0 z-40 mt-2 max-h-64 w-72 overflow-y-auto border border-bo-border bg-bo-elevated p-3 shadow-bo-lg"
                        >
                            <p
                                v-if="relatedOptionsFor(row).length === 0"
                                class="text-sm text-bo-muted"
                            >
                                Нет других товаров.
                            </p>
                            <div v-else class="flex flex-wrap gap-1">
                                <button
                                    v-for="option in relatedOptionsFor(row)"
                                    :key="option.id"
                                    type="button"
                                    class="inline-flex h-7 max-w-full items-center border px-2 text-[11px] font-medium transition-colors disabled:cursor-not-allowed disabled:opacity-40"
                                    :class="flagChipClass(rowHasRelated(row, option.id))"
                                    :disabled="relatedBusyById[Number(row.id)]"
                                    :title="option.name"
                                    @click="toggleRowRelated(row, option.id)"
                                >
                                    <span class="truncate">{{ option.name }}</span>
                                </button>
                            </div>
                        </div>
                    </div>
                </template>
                <template #cell-flags="{ row }">
                    <div class="flex flex-wrap gap-1" @click.stop>
                        <button
                            v-for="chip in FLAG_CHIPS"
                            :key="chip.key"
                            type="button"
                            class="inline-flex h-7 items-center border px-2 text-[11px] font-medium transition-colors disabled:cursor-not-allowed disabled:opacity-40"
                            :class="flagChipClass(Boolean(row[chip.key]))"
                            :disabled="isRowBusy(row.id)"
                            @click="toggleFlagChip(row, chip.key)"
                        >
                            {{ chip.label }}
                        </button>
                    </div>
                </template>
                <template #cell-sizes="{ row }">
                    <span
                        v-if="sizeCount(row) > 0"
                        class="inline-flex h-7 items-center border border-bo-accent/40 bg-bo-accent/10 px-2.5 text-xs text-bo-fg"
                    >
                        {{ sizeCount(row) }} порц.
                    </span>
                    <span v-else class="text-xs text-bo-muted">—</span>
                </template>
                <template #cell-actions="{ row }">
                    <div class="flex flex-wrap gap-1">
                        <UiButton
                            class="!h-9 !px-2.5"
                            title="Редактировать"
                            aria-label="Редактировать"
                            @click.stop="openEdit(row)"
                        >
                            <ShellIcon name="edit" class="h-4 w-4" />
                        </UiButton>
                        <UiButton
                            class="!h-9 !px-2.5"
                            title="Удалить"
                            aria-label="Удалить"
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
        </UiCard>

        <UiConfirmDialog
            :open="confirmOpen"
            title="Удаление"
            :message="deleteConfirmMessage"
            @confirm="confirmDelete"
            @cancel="
                confirmOpen = false;
                deleteTarget = null;
            "
        />
    </div>
</template>
