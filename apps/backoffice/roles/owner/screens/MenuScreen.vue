<script setup>
import { computed, onMounted, ref } from "vue";
import { deleteItemPrice, getItemPrices, saveItemPrice } from "../../../api/catalog.js";
import { useApi } from "../../../shell/composables/useApi.js";
import { useClientList } from "../../../shell/composables/useClientList.js";
import { useToast } from "../../../shell/composables/useToast.js";
import ShellIcon from "../../../shell/components/ShellIcon.vue";
import UiBadge from "../../../shell/components/ui/UiBadge.vue";
import UiButton from "../../../shell/components/ui/UiButton.vue";
import UiCard from "../../../shell/components/ui/UiCard.vue";
import UiConfirmDialog from "../../../shell/components/ui/UiConfirmDialog.vue";
import UiInput from "../../../shell/components/ui/UiInput.vue";
import UiPagination from "../../../shell/components/ui/UiPagination.vue";
import UiTable from "../../../shell/components/ui/UiTable.vue";
import UiToggle from "../../../shell/components/ui/UiToggle.vue";
import { fetchAllProducts } from "../composables/fetchAllProducts.js";

defineProps({
    embedded: { type: Boolean, default: false },
});

const toast = useToast();
const loadApi = useApi();

const { searchQuery, page, perPage, total, pageItems, setItems } = useClientList({
    perPage: 20,
    getHaystack: (row) => {
        const sizeText = Array.isArray(row.sizes)
            ? row.sizes.map((size) => `${size.label ?? ""} ${size.code ?? ""}`).join(" ")
            : "";
        return `${row.name ?? ""} ${row.id ?? ""} ${sizeText}`;
    },
});

const removeTarget = ref(null);

const columns = [
    { key: "name", label: "Позиция", width: "220px" },
    { key: "offers", label: "Цены и доступность", truncate: false },
    { key: "actions", label: "", width: "220px" },
];

const confirmMessage = computed(() =>
    removeTarget.value ? `Убрать цены «${removeTarget.value.name}» из каталога?` : "",
);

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
 * @param {Record<string, unknown>} item
 * @param {Array<Record<string, unknown>>} menuEntries
 */
function buildProductRow(item, menuEntries) {
    const entries = Array.isArray(menuEntries) ? menuEntries : [];
    const grid = Array.isArray(item.size_grid)
        ? item.size_grid.filter((row) => row?.is_active !== false)
        : [];

    /** @type {Array<{ sizeCode: string|null, label: string, isAvailable: boolean, priceRubles: string, saved: { isAvailable: boolean, priceRubles: string }, error: string }>} */
    let sizes;
    if (grid.length === 0) {
        const entry = entries.find((row) => row.size_code == null || String(row.size_code) === "");
        const priceRubles = entry ? kopecksToRubles(entry.price_kopecks) : "";
        const isAvailable = entry ? Boolean(entry.is_available) : false;
        sizes = [
            {
                sizeCode: null,
                label: "Цена",
                isAvailable,
                priceRubles,
                saved: { isAvailable, priceRubles },
                error: "",
            },
        ];
    } else {
        sizes = grid.map((size) => {
            const code = String(size.code);
            const entry = entries.find((row) => String(row.size_code ?? "") === code);
            const priceRubles = entry ? kopecksToRubles(entry.price_kopecks) : "";
            const isAvailable = entry ? Boolean(entry.is_available) : false;
            const unit = size.unit ? String(size.unit) : "";
            const amount = size.amount != null && size.amount !== "" ? String(size.amount) : "";
            const baseLabel = String(size.label || code);
            const detail = [amount, unit].filter(Boolean).join(" ");
            return {
                sizeCode: code,
                label: detail ? `${baseLabel} · ${detail}` : baseLabel,
                isAvailable,
                priceRubles,
                saved: { isAvailable, priceRubles },
                error: "",
            };
        });
    }

    return {
        id: Number(item.id),
        name: item.name ?? `#${item.id}`,
        hasSizeGrid: grid.length > 0,
        sizes,
        saving: false,
        error: "",
    };
}

/** @param {{ sizes: Array<{ saved: { priceRubles: string } }> }} row */
function rowInMenu(row) {
    return row.sizes.some((size) => size.saved.priceRubles !== "");
}

/** @param {{ sizes: Array<{ isAvailable: boolean, saved: { priceRubles: string } }> }} row */
function availableCount(row) {
    return row.sizes.filter((size) => size.saved.priceRubles !== "" && size.isAvailable).length;
}

async function loadMenu() {
    try {
        const [products, menu] = await loadApi.run(() =>
            Promise.all([fetchAllProducts(), getItemPrices()]),
        );
        const menuByItemId = new Map();
        for (const entry of Array.isArray(menu?.items) ? menu.items : []) {
            const id = Number(entry.catalog_item_id);
            if (!menuByItemId.has(id)) {
                menuByItemId.set(id, []);
            }
            menuByItemId.get(id).push(entry);
        }
        setItems(products.map((item) => buildProductRow(item, menuByItemId.get(Number(item.id)) || [])));
    } catch (err) {
        toast.error(err instanceof Error ? err.message : "Не удалось загрузить цены");
    }
}

/** @param {{ isAvailable: boolean, priceRubles: string, saved: { isAvailable: boolean, priceRubles: string } }} size */
function isSizeDirty(size) {
    return (
        size.isAvailable !== size.saved.isAvailable || size.priceRubles !== size.saved.priceRubles
    );
}

/** @param {{ sizes: Array<{ isAvailable: boolean, priceRubles: string, saved: { isAvailable: boolean, priceRubles: string } }> }} row */
function isDirty(row) {
    return row.sizes.some((size) => isSizeDirty(size));
}

/**
 * @param {Record<string, any>} row
 * @param {{ sizeCode: string|null, isAvailable: boolean, priceRubles: string, saved: { isAvailable: boolean, priceRubles: string }, error: string }} size
 */
async function persistSize(row, size) {
    const priceKopecks = rublesToKopecks(size.priceRubles);
    if (priceKopecks === null) {
        size.error = "Цена ≥ 0";
        throw new Error(`Укажи цену для «${size.label}»`);
    }
    size.error = "";
    const saved = await saveItemPrice(row.id, {
        is_available: size.isAvailable,
        price_kopecks: priceKopecks,
        size_code: size.sizeCode,
    });
    size.isAvailable = Boolean(saved?.is_available ?? size.isAvailable);
    size.priceRubles = kopecksToRubles(saved?.price_kopecks ?? priceKopecks);
    size.saved = {
        isAvailable: size.isAvailable,
        priceRubles: size.priceRubles,
    };
}

async function saveRow(row) {
    const dirtySizes = row.sizes.filter((size) => isSizeDirty(size));
    if (dirtySizes.length === 0) {
        return;
    }
    row.error = "";
    row.saving = true;
    try {
        for (const size of dirtySizes) {
            await persistSize(row, size);
        }
        toast.success(row.hasSizeGrid ? "Размеры сохранены" : "Позиция сохранена");
    } catch (err) {
        toast.error(err instanceof Error ? err.message : "Ошибка сохранения");
    } finally {
        row.saving = false;
    }
}

async function confirmRemove() {
    const row = removeTarget.value;
    removeTarget.value = null;
    if (!row) {
        return;
    }
    row.saving = true;
    try {
        await deleteItemPrice(row.id);
        for (const size of row.sizes) {
            size.isAvailable = false;
            size.priceRubles = "";
            size.saved = { isAvailable: false, priceRubles: "" };
            size.error = "";
        }
        row.error = "";
        toast.success("Цены убраны");
    } catch (err) {
        toast.error(err instanceof Error ? err.message : "Ошибка удаления");
    } finally {
        row.saving = false;
    }
}

onMounted(loadMenu);
</script>

<template>
    <div
        :class="
            embedded
                ? 'space-y-8'
                : 'mx-auto w-full max-w-7xl space-y-8 px-4 py-6 sm:px-6 lg:px-10 lg:py-10'
        "
    >
        <UiCard title="Цены и доступность товаров">
            <p class="mb-4 text-sm text-bo-muted">
                Одна строка на товар. Размеры — компактно в строке: цена и «в продаже» у каждого
                размера.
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
                <template #cell-name="{ row }">
                    <div class="flex flex-col gap-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-medium text-bo-fg">{{ row.name }}</span>
                            <UiBadge
                                :variant="rowInMenu(row) ? 'success' : 'neutral'"
                                :text="rowInMenu(row) ? 'в каталоге' : 'без цены'"
                            />
                        </div>
                        <p v-if="row.hasSizeGrid" class="text-xs text-bo-muted">
                            {{ availableCount(row) }} / {{ row.sizes.length }} размеров в продаже
                        </p>
                    </div>
                </template>
                <template #cell-offers="{ row }">
                    <div
                        class="flex flex-wrap items-stretch gap-2"
                        :class="row.hasSizeGrid ? '' : 'max-w-xs'"
                    >
                        <div
                            v-for="size in row.sizes"
                            :key="`${row.id}:${size.sizeCode ?? '_'}`"
                            class="flex min-w-[9.5rem] flex-1 items-center gap-2 border border-bo-border bg-black/20 px-2 py-1.5"
                            :class="row.hasSizeGrid ? 'max-w-[14rem]' : 'max-w-none'"
                        >
                            <div class="min-w-0 flex-1 space-y-1">
                                <p
                                    v-if="row.hasSizeGrid"
                                    class="truncate text-[11px] font-medium text-bo-muted"
                                    :title="size.label"
                                >
                                    {{ size.label }}
                                </p>
                                <UiInput
                                    v-model="size.priceRubles"
                                    type="text"
                                    inputmode="decimal"
                                    placeholder="₽"
                                    class="!h-8 !px-2 !text-sm"
                                    :disabled="row.saving"
                                    :aria-label="
                                        row.hasSizeGrid ? `Цена ${size.label}` : 'Цена'
                                    "
                                />
                                <p v-if="size.error" class="text-[11px] text-red-300">
                                    {{ size.error }}
                                </p>
                            </div>
                            <UiToggle
                                v-model="size.isAvailable"
                                :aria-label="
                                    row.hasSizeGrid ? `В продаже: ${size.label}` : 'В продаже'
                                "
                                :disabled="row.saving"
                            >
                                <ShellIcon
                                    :name="size.isAvailable ? 'eye' : 'eye-off'"
                                    class="h-4 w-4"
                                />
                            </UiToggle>
                        </div>
                    </div>
                    <p v-if="row.error" class="mt-1 text-xs text-red-300">
                        {{ row.error }}
                    </p>
                </template>
                <template #cell-actions="{ row }">
                    <div class="flex flex-wrap gap-1">
                        <UiButton
                            class="!h-9 !px-2.5"
                            :disabled="row.saving || !isDirty(row)"
                            @click.stop="saveRow(row)"
                        >
                            Сохранить
                        </UiButton>
                        <UiButton
                            v-if="rowInMenu(row)"
                            class="!h-9 !px-2.5"
                            :disabled="row.saving"
                            @click.stop="removeTarget = row"
                        >
                            Убрать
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
            :open="removeTarget !== null"
            title="Убрать цены"
            :message="confirmMessage"
            @confirm="confirmRemove"
            @cancel="removeTarget = null"
        />
    </div>
</template>
