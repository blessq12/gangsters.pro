<script setup>
import { computed, onBeforeUnmount, onMounted, reactive, ref } from "vue";
import { useRouter } from "vue-router";
import {
    deleteCatalogSet,
    listCatalogSets,
    saveSetPrice,
    updateCatalogSet,
} from "../../../../api/catalog.js";
import { useApi } from "../../../../shell/composables/useApi.js";
import { useClientList } from "../../../../shell/composables/useClientList.js";
import { useToast } from "../../../../shell/composables/useToast.js";
import ShellIcon from "../../../../shell/components/ShellIcon.vue";
import UiButton from "../../../../shell/components/ui/UiButton.vue";
import UiCard from "../../../../shell/components/ui/UiCard.vue";
import UiConfirmDialog from "../../../../shell/components/ui/UiConfirmDialog.vue";
import UiInput from "../../../../shell/components/ui/UiInput.vue";
import UiPagination from "../../../../shell/components/ui/UiPagination.vue";
import UiTable from "../../../../shell/components/ui/UiTable.vue";

const SET_FLAG_CHIPS = [
    { key: "active", label: "активен" },
    { key: "is_on_vitrine", label: "витрина" },
];

const router = useRouter();
const toast = useToast();
const loadApi = useApi();

const { searchQuery, page, perPage, total, pageItems, setItems } = useClientList({
    perPage: 20,
    getHaystack: (row) => `${row.name ?? ""} ${row.id ?? ""}`,
});

const deleteTarget = ref(null);
/** @type {import('vue').Ref<number|null>} */
const priceOpenId = ref(null);
/** @type {import('vue').Ref<number|null>} */
const linesOpenId = ref(null);
/** @type {Record<number, { priceRubles: string, isAvailable: boolean }>} */
const priceDraftById = reactive({});
/** @type {Record<number, boolean>} */
const priceBusyById = reactive({});
/** @type {Record<number, boolean>} */
const flagsBusyById = reactive({});
const priceRootEls = reactive(/** @type {Record<number, HTMLElement|null>} */ ({}));
const linesRootEls = reactive(/** @type {Record<number, HTMLElement|null>} */ ({}));

const columns = [
    { key: "thumb", label: "", width: "56px" },
    { key: "name", label: "Название" },
    { key: "price", label: "Цена", width: "140px" },
    { key: "flags", label: "Свойства", width: "180px" },
    { key: "lines", label: "Состав", width: "120px" },
    { key: "actions", label: "", width: "112px" },
];

const confirmMessage = computed(() =>
    deleteTarget.value ? `Удалить набор «${deleteTarget.value.name}» из справочника?` : "",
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

/** @param {boolean} on */
function chipClass(on) {
    return on
        ? "border-bo-accent/60 bg-bo-accent/15 text-bo-fg"
        : "border-bo-border bg-white/[0.04] text-bo-muted hover:border-bo-border-strong hover:text-bo-fg";
}

/**
 * @param {Record<string, unknown>} row
 * @param {string} key
 */
function setChipOn(row, key) {
    if (key === "active") {
        return row.status === "active";
    }
    return Boolean(row[key]);
}

/**
 * @param {Record<string, unknown>} row
 */
function priceSummary(row) {
    if (!row?.has_price) {
        return "—";
    }
    return `${Number(row.price_rubles ?? Math.trunc(Number(row.price_kopecks ?? 0) / 100))} ₽`;
}

/**
 * @param {Record<string, unknown>} row
 */
function lineLabel(line) {
    const name = String(line?.product_name || "").trim() || `Товар #${line?.catalog_item_id}`;
    const qty = Number(line?.quantity ?? 0);
    const size = line?.size_code ? ` · ${line.size_code}` : "";
    return `${name}${size} × ${qty}`;
}

/**
 * @param {Record<string, unknown>} row
 */
function buildSetUpdateBody(row, overrides = {}) {
    const status =
        overrides.status != null
            ? overrides.status
            : row.status === "active"
              ? "active"
              : "archived";
    const isOnVitrine =
        overrides.is_on_vitrine != null
            ? Boolean(overrides.is_on_vitrine)
            : Boolean(row.is_on_vitrine);
    return {
        name: String(row.name ?? "").trim(),
        description:
            row.description != null && String(row.description).trim() !== ""
                ? String(row.description).trim()
                : null,
        status,
        is_on_vitrine: isOnVitrine,
        lines: (Array.isArray(row.lines) ? row.lines : []).map((line) => ({
            catalog_item_id: Number(line.catalog_item_id),
            quantity: Number(line.quantity),
            size_code: line.size_code ?? null,
        })),
    };
}

/**
 * @param {Record<string, unknown>} row
 * @param {string} key
 */
async function toggleSetChip(row, key) {
    const id = Number(row.id);
    if (!Number.isFinite(id) || id < 1 || flagsBusyById[id]) {
        return;
    }
    if (!String(row.name ?? "").trim() || !Array.isArray(row.lines) || row.lines.length === 0) {
        toast.error("Нельзя быстро править набор без имени и состава");
        return;
    }

    const previousStatus = String(row.status ?? "archived");
    const previousVitrine = Boolean(row.is_on_vitrine);
    let overrides = {};
    if (key === "active") {
        overrides = { status: previousStatus === "active" ? "archived" : "active" };
        row.status = overrides.status;
    } else if (key === "is_on_vitrine") {
        overrides = { is_on_vitrine: !previousVitrine };
        row.is_on_vitrine = overrides.is_on_vitrine;
    }

    flagsBusyById[id] = true;
    try {
        const saved = await updateCatalogSet(id, buildSetUpdateBody(row, overrides));
        row.status = String(saved?.status ?? row.status);
        row.is_on_vitrine = Boolean(saved?.is_on_vitrine);
    } catch (err) {
        row.status = previousStatus;
        row.is_on_vitrine = previousVitrine;
        toast.error(err instanceof Error ? err.message : "Не удалось сохранить свойство");
    } finally {
        delete flagsBusyById[id];
    }
}

/**
 * @param {Record<string, unknown>} row
 */
function togglePriceDropdown(row) {
    const id = Number(row.id);
    if (!Number.isFinite(id) || id < 1) {
        return;
    }
    linesOpenId.value = null;
    if (priceOpenId.value === id) {
        priceOpenId.value = null;
        return;
    }
    priceDraftById[id] = {
        priceRubles: row.has_price ? kopecksToRubles(row.price_kopecks) : "",
        isAvailable: row.has_price ? Boolean(row.is_available) : true,
    };
    priceOpenId.value = id;
}

/**
 * @param {Record<string, unknown>} row
 */
function toggleLinesDropdown(row) {
    const id = Number(row.id);
    if (!Number.isFinite(id) || id < 1) {
        return;
    }
    priceOpenId.value = null;
    linesOpenId.value = linesOpenId.value === id ? null : id;
}

/**
 * @param {Record<string, unknown>} row
 */
async function savePriceDraft(row) {
    const id = Number(row.id);
    const draft = priceDraftById[id];
    if (!draft || priceBusyById[id]) {
        return;
    }
    const priceKopecks = rublesToKopecks(draft.priceRubles);
    if (priceKopecks === null) {
        toast.error("Укажи цену набора");
        return;
    }
    priceBusyById[id] = true;
    try {
        const saved = await saveSetPrice(id, {
            is_available: Boolean(draft.isAvailable),
            price_kopecks: priceKopecks,
        });
        row.has_price = true;
        row.is_available = Boolean(saved?.is_available ?? draft.isAvailable);
        row.price_kopecks = Number(saved?.price_kopecks ?? priceKopecks);
        row.price_rubles = Number(
            saved?.price_rubles ?? Math.trunc(Number(saved?.price_kopecks ?? priceKopecks) / 100),
        );
        toast.success("Цена сохранена");
        priceOpenId.value = null;
    } catch (err) {
        toast.error(err instanceof Error ? err.message : "Не удалось сохранить цену");
    } finally {
        delete priceBusyById[id];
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
    const openLinesId = linesOpenId.value;
    if (openLinesId != null) {
        const root = linesRootEls[openLinesId];
        if (root instanceof HTMLElement && !root.contains(target)) {
            linesOpenId.value = null;
        }
    }
}

async function load() {
    try {
        const setsPayload = await loadApi.run(() => listCatalogSets());
        setItems(Array.isArray(setsPayload?.items) ? setsPayload.items : []);
    } catch (err) {
        toast.error(err instanceof Error ? err.message : "Не удалось загрузить наборы");
    }
}

function openCreate() {
    router.push({ name: "owner-catalog-set", params: { id: "new" } });
}

function openEdit(row) {
    router.push({ name: "owner-catalog-set", params: { id: row.id } });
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

onMounted(() => {
    document.addEventListener("click", onDocumentClick);
    load();
});

onBeforeUnmount(() => {
    document.removeEventListener("click", onDocumentClick);
});
</script>

<template>
    <UiCard title="Наборы сети">
        <template #actions>
            <UiButton @click="openCreate">+ Набор</UiButton>
        </template>

        <p class="mb-4 text-sm text-bo-muted">
            Состав, фото, цена и витрина — на полноэкранной карточке набора.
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
            <template #cell-thumb="{ row }">
                <div class="h-10 w-10 overflow-hidden border border-bo-border bg-white/[0.04]">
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
                            <span class="text-xs text-bo-muted">Цена (₽)</span>
                            <UiInput
                                v-model="priceDraftById[Number(row.id)].priceRubles"
                                type="number"
                                placeholder="0"
                            />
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
            <template #cell-flags="{ row }">
                <div class="flex flex-wrap gap-1" @click.stop>
                    <button
                        v-for="chip in SET_FLAG_CHIPS"
                        :key="chip.key"
                        type="button"
                        class="inline-flex h-7 items-center border px-2 text-[11px] font-medium transition-colors disabled:cursor-not-allowed disabled:opacity-40"
                        :class="chipClass(setChipOn(row, chip.key))"
                        :disabled="flagsBusyById[Number(row.id)]"
                        @click="toggleSetChip(row, chip.key)"
                    >
                        {{ chip.label }}
                    </button>
                </div>
            </template>
            <template #cell-lines="{ row }">
                <div
                    :ref="(el) => (linesRootEls[Number(row.id)] = el)"
                    class="relative"
                    @click.stop
                >
                    <button
                        type="button"
                        class="inline-flex h-7 items-center border border-bo-border bg-white/[0.04] px-2.5 text-xs text-bo-fg hover:border-bo-border-strong"
                        :aria-expanded="linesOpenId === Number(row.id)"
                        @click="toggleLinesDropdown(row)"
                    >
                        {{ (row.lines ?? []).length }} поз.
                    </button>
                    <div
                        v-if="linesOpenId === Number(row.id)"
                        class="absolute left-0 z-40 mt-2 w-72 max-w-[calc(100vw-2rem)] border border-bo-border bg-bo-elevated p-3 shadow-bo-lg"
                    >
                        <ul
                            v-if="(row.lines ?? []).length > 0"
                            class="max-h-56 space-y-1.5 overflow-y-auto text-sm"
                        >
                            <li
                                v-for="(line, index) in row.lines"
                                :key="`${line.catalog_item_id}-${line.size_code ?? ''}-${index}`"
                                class="text-bo-fg"
                            >
                                {{ lineLabel(line) }}
                            </li>
                        </ul>
                        <p v-else class="text-sm text-bo-muted">Состав пуст</p>
                    </div>
                </div>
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

        <UiConfirmDialog
            :open="deleteTarget !== null"
            title="Удаление набора"
            :message="confirmMessage"
            @confirm="confirmDelete"
            @cancel="deleteTarget = null"
        />
    </UiCard>
</template>
