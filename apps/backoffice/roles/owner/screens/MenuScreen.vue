<script setup>
import { computed, onMounted, ref, watch } from "vue";
import {
    cloneBranchSettings,
    deleteBranchMenuItem,
    getBranchMenu,
    saveBranchMenuItem,
} from "../../../api/company.js";
import { useApi } from "../../../shell/composables/useApi.js";
import { useClientList } from "../../../shell/composables/useClientList.js";
import { useToast } from "../../../shell/composables/useToast.js";
import ShellIcon from "../../../shell/components/ShellIcon.vue";
import UiBadge from "../../../shell/components/ui/UiBadge.vue";
import UiButton from "../../../shell/components/ui/UiButton.vue";
import UiCard from "../../../shell/components/ui/UiCard.vue";
import UiConfirmDialog from "../../../shell/components/ui/UiConfirmDialog.vue";
import UiInput from "../../../shell/components/ui/UiInput.vue";
import UiModal from "../../../shell/components/ui/UiModal.vue";
import UiPagination from "../../../shell/components/ui/UiPagination.vue";
import UiTable from "../../../shell/components/ui/UiTable.vue";
import UiToggle from "../../../shell/components/ui/UiToggle.vue";
import OwnerBranchSelector from "../components/branch/OwnerBranchSelector.vue";
import { fetchAllProducts } from "../composables/fetchAllProducts.js";
import { useOwnerBranchContext } from "../composables/useOwnerBranchContext.js";

defineProps({
    /** Без внешней рамки страницы — для хаба «Каталог». */
    embedded: { type: Boolean, default: false },
});

const toast = useToast();
const loadApi = useApi();
const cloneApi = useApi();
const { branches, selectedBranchId, ensureLoaded, branchLabel } = useOwnerBranchContext();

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
const cloneOpen = ref(false);
const cloneForm = ref({
    sourceBranchId: "",
    copyMenu: true,
    copyPromotions: true,
    copyDelivery: false,
    mode: "overwrite",
});

const columns = [
    { key: "name", label: "Позиция", width: "220px" },
    { key: "offers", label: "Цены и доступность", truncate: false },
    { key: "actions", label: "", width: "220px" },
];

const confirmMessage = computed(() =>
    removeTarget.value ? `Убрать «${removeTarget.value.name}» из меню филиала?` : "",
);

const sourceBranches = computed(() =>
    branches.value.filter((branch) => String(branch.id) !== String(selectedBranchId.value)),
);

/** Копейки из ответа API → строка в рублях для поля ввода. */
function kopecksToRubles(kopecks) {
    return String(Number(kopecks ?? 0) / 100);
}

/** Рубли из поля ввода → копейки; null, если значение некорректно. */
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
    const branchId = selectedBranchId.value;
    if (!branchId) {
        setItems([]);
        return;
    }
    try {
        const [products, menu] = await loadApi.run(() =>
            Promise.all([fetchAllProducts(), getBranchMenu(branchId)]),
        );
        if (branchId !== selectedBranchId.value) {
            return;
        }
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
        toast.error(err instanceof Error ? err.message : "Не удалось загрузить меню");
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
async function persistSize(branchId, row, size) {
    const priceKopecks = rublesToKopecks(size.priceRubles);
    if (priceKopecks === null) {
        size.error = "Цена ≥ 0";
        throw new Error(`Укажи цену для «${size.label}»`);
    }
    size.error = "";
    const saved = await saveBranchMenuItem(branchId, row.id, {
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
    const branchId = selectedBranchId.value;
    if (!branchId) {
        toast.error("Выбери филиал");
        return;
    }
    const dirtySizes = row.sizes.filter((size) => isSizeDirty(size));
    if (dirtySizes.length === 0) {
        return;
    }
    row.error = "";
    row.saving = true;
    try {
        for (const size of dirtySizes) {
            await persistSize(branchId, row, size);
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
    const branchId = selectedBranchId.value;
    removeTarget.value = null;
    if (!row || !branchId) {
        return;
    }
    row.saving = true;
    try {
        await deleteBranchMenuItem(branchId, row.id);
        for (const size of row.sizes) {
            size.isAvailable = false;
            size.priceRubles = "";
            size.saved = { isAvailable: false, priceRubles: "" };
            size.error = "";
        }
        row.error = "";
        toast.success("Позиция убрана из меню");
    } catch (err) {
        toast.error(err instanceof Error ? err.message : "Ошибка удаления");
    } finally {
        row.saving = false;
    }
}

function openCloneDialog() {
    if (!selectedBranchId.value) {
        toast.error("Сначала выбери целевой филиал");
        return;
    }
    const firstSource = sourceBranches.value[0];
    cloneForm.value = {
        sourceBranchId: firstSource ? String(firstSource.id) : "",
        copyMenu: true,
        copyPromotions: true,
        copyDelivery: false,
        mode: "overwrite",
    };
    cloneOpen.value = true;
}

async function submitClone() {
    const targetId = Number(selectedBranchId.value);
    const sourceId = Number(cloneForm.value.sourceBranchId);
    if (!targetId) {
        toast.error("Выбери целевой филиал");
        return;
    }
    if (!sourceId) {
        toast.error("Выбери филиал-источник");
        return;
    }
    if (
        !cloneForm.value.copyMenu &&
        !cloneForm.value.copyPromotions &&
        !cloneForm.value.copyDelivery
    ) {
        toast.error("Выбери хотя бы один блок для копирования");
        return;
    }

    try {
        const result = await cloneApi.run(() =>
            cloneBranchSettings({
                source_branch_id: sourceId,
                target_branch_ids: [targetId],
                copy_menu: cloneForm.value.copyMenu,
                copy_promotions: cloneForm.value.copyPromotions,
                copy_delivery: cloneForm.value.copyDelivery,
                mode: cloneForm.value.mode,
            }),
        );
        cloneOpen.value = false;
        const target = Array.isArray(result?.targets) ? result.targets[0] : null;
        const menuCopied = Number(target?.menu?.copied ?? 0);
        toast.success(
            menuCopied > 0 ? `Склонировано. Меню: ${menuCopied} поз.` : "Клонирование выполнено",
        );
        await loadMenu();
    } catch (err) {
        toast.error(err instanceof Error ? err.message : "Не удалось клонировать");
    }
}

watch(selectedBranchId, loadMenu);
onMounted(async () => {
    await ensureLoaded();
    await loadMenu();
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
        <UiCard title="Цены и доступность товаров">
            <template #actions>
                <div class="flex flex-wrap items-center gap-2">
                    <OwnerBranchSelector v-if="!embedded" />
                    <UiButton
                        class="!h-9 !px-3"
                        :disabled="!selectedBranchId || sourceBranches.length === 0"
                        @click="openCloneDialog"
                    >
                        Клонировать настройки филиала
                    </UiButton>
                </div>
            </template>
            <p class="mb-4 text-sm text-bo-muted">
                Одна строка на товар. Размеры — компактно в строке: цена и «в продаже» у каждого
                размера. Наборы — во вкладке «Наборы в продаже».
            </p>

            <template v-if="selectedBranchId">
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
                                    :text="rowInMenu(row) ? 'в меню' : 'не в меню'"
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
                                            row.hasSizeGrid
                                                ? `Цена ${size.label}`
                                                : 'Цена в филиале'
                                        "
                                    />
                                    <p v-if="size.error" class="text-[11px] text-red-300">
                                        {{ size.error }}
                                    </p>
                                </div>
                                <UiToggle
                                    v-model="size.isAvailable"
                                    :aria-label="
                                        row.hasSizeGrid
                                            ? `В продаже: ${size.label}`
                                            : 'В продаже'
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
            </template>
        </UiCard>

        <UiConfirmDialog
            :open="removeTarget !== null"
            title="Убрать из меню"
            :message="confirmMessage"
            @confirm="confirmRemove"
            @cancel="removeTarget = null"
        />

        <UiModal :open="cloneOpen" title="Клонировать настройки филиала" @close="cloneOpen = false">
            <label class="mb-4 block text-sm">
                <span class="mb-1 block text-bo-muted">Филиал-источник</span>
                <select
                    v-model="cloneForm.sourceBranchId"
                    class="w-full border border-bo-border bg-bo-field px-4 py-2.5 text-sm focus:border-bo-accent focus:outline-none"
                >
                    <option value="">Выбери источник</option>
                    <option
                        v-for="branch in sourceBranches"
                        :key="branch.id"
                        :value="String(branch.id)"
                    >
                        {{ branchLabel(branch) }}
                    </option>
                </select>
            </label>

            <fieldset class="mb-4 space-y-2">
                <legend class="mb-1 text-sm text-bo-muted">Что копировать</legend>
                <label class="flex items-center gap-2 text-sm">
                    <input v-model="cloneForm.copyMenu" type="checkbox" class="accent-bo-accent" />
                    Меню (доступность и цена)
                </label>
                <label class="flex items-center gap-2 text-sm">
                    <input
                        v-model="cloneForm.copyPromotions"
                        type="checkbox"
                        class="accent-bo-accent"
                    />
                    Коммерческие правила заказа
                </label>
                <label class="flex items-center gap-2 text-sm">
                    <input
                        v-model="cloneForm.copyDelivery"
                        type="checkbox"
                        class="accent-bo-accent"
                    />
                    Доставка и зоны
                </label>
            </fieldset>

            <fieldset class="mb-2 space-y-2">
                <legend class="mb-1 text-sm text-bo-muted">Режим</legend>
                <label class="flex items-center gap-2 text-sm">
                    <input
                        v-model="cloneForm.mode"
                        type="radio"
                        value="overwrite"
                        class="accent-bo-accent"
                    />
                    Перезаписать существующие
                </label>
                <label class="flex items-center gap-2 text-sm">
                    <input
                        v-model="cloneForm.mode"
                        type="radio"
                        value="skip_existing"
                        class="accent-bo-accent"
                    />
                    Пропустить существующие
                </label>
            </fieldset>

            <template #footer>
                <UiButton class="!bg-white/10 !text-bo-fg" @click="cloneOpen = false">
                    Закрыть
                </UiButton>
                <UiButton :disabled="cloneApi.loading" @click="submitClone">Клонировать</UiButton>
            </template>
        </UiModal>
    </div>
</template>
