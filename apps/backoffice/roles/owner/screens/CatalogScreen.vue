<script setup>
import { computed, onMounted, reactive, ref } from "vue";
import { useRouter } from "vue-router";
import {
    deleteProduct,
    listCatalogTags,
    toggleProductTag,
    updateProductActive,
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

const router = useRouter();
const toast = useToast();
const catalogApi = useApi();
const deleteApi = useApi();
const { searchQuery, page, perPage, total, pageItems, setItems } = useClientList({
    perPage: 20,
    getHaystack: (row) => `${row.name ?? ""} ${row.sku ?? ""} ${row.id ?? ""}`,
});

const confirmOpen = ref(false);
/** @type {import('vue').Ref<{ id: number, title: string }|null>} */
const deleteTarget = ref(null);
/** @type {Record<number, boolean>} */
const flagsBusyById = reactive({});
/** @type {import('vue').Ref<Array<{ id: number, code: string, label: string, color: string }>>} */
const catalogTags = ref([]);

const columns = [
    { key: "name", label: "Название" },
    { key: "tags", label: "Теги", width: "280px" },
    { key: "sizes", label: "Размеры", width: "110px" },
    { key: "status", label: "Статус", width: "110px" },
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
 * @param {number} tagId
 */
function rowHasTag(row, tagId) {
    const ids = Array.isArray(row?.tag_ids) ? row.tag_ids.map(Number) : [];
    return ids.includes(Number(tagId));
}

/**
 * @param {Record<string, unknown>} row
 * @param {boolean} nextActive
 */
async function toggleActive(row, nextActive) {
    const id = Number(row.id);
    if (!Number.isFinite(id) || id < 1 || isRowBusy(id)) {
        return;
    }

    const previousStatus = String(row.status ?? "archived");
    row.status = nextActive ? "active" : "archived";

    flagsBusyById[id] = true;
    try {
        const saved = await updateProductActive(id, { is_active: nextActive });
        row.status = String(saved?.status ?? (nextActive ? "active" : "archived"));
    } catch (err) {
        row.status = previousStatus;
        toast.error(err instanceof Error ? err.message : "Не удалось сохранить активность");
    } finally {
        delete flagsBusyById[id];
    }
}

/**
 * @param {Record<string, unknown>} row
 * @param {{ id: number, code: string, label: string, color: string }} tag
 */
async function toggleTagChip(row, tag) {
    const id = Number(row.id);
    const tagId = Number(tag.id);
    if (!Number.isFinite(id) || id < 1 || !Number.isFinite(tagId) || isRowBusy(id)) {
        return;
    }
    const enabled = !rowHasTag(row, tagId);
    const previousIds = Array.isArray(row.tag_ids) ? row.tag_ids.map(Number) : [];
    const previousTags = Array.isArray(row.tags) ? [...row.tags] : [];
    row.tag_ids = enabled
        ? [...previousIds.filter((value) => value !== tagId), tagId]
        : previousIds.filter((value) => value !== tagId);
    row.tags = enabled
        ? [
              ...previousTags.filter((item) => Number(item.id) !== tagId),
              { id: tagId, code: tag.code, label: tag.label, color: tag.color },
          ]
        : previousTags.filter((item) => Number(item.id) !== tagId);

    flagsBusyById[id] = true;
    try {
        const saved = await toggleProductTag(id, { tag_id: tagId, enabled });
        row.tag_ids = Array.isArray(saved?.tag_ids) ? saved.tag_ids.map(Number) : row.tag_ids;
        const byId = new Map(catalogTags.value.map((item) => [Number(item.id), item]));
        row.tags = row.tag_ids
            .map((tid) => byId.get(Number(tid)))
            .filter(Boolean)
            .map((item) => ({
                id: Number(item.id),
                code: item.code,
                label: item.label,
                color: item.color,
            }));
    } catch (err) {
        row.tag_ids = previousIds;
        row.tags = previousTags;
        toast.error(err instanceof Error ? err.message : "Не удалось переключить тег");
    } finally {
        delete flagsBusyById[id];
    }
}

async function load() {
    try {
        const [items, tagsPayload] = await catalogApi.run(() =>
            Promise.all([fetchAllProducts(), listCatalogTags()]),
        );
        setItems(items);
        catalogTags.value = Array.isArray(tagsPayload?.items) ? tagsPayload.items : [];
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

onMounted(load);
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

            <div class="mb-4 max-w-md">
                <UiInput
                    v-model="searchQuery"
                    type="search"
                    placeholder="Поиск по названию или артикулу"
                />
            </div>

            <UiTable
                :columns="columns"
                :rows="pageItems"
                :loading="catalogApi.loading"
                empty-text="Ничего не найдено"
            >
                <template #cell-tags="{ row }">
                    <div class="flex flex-wrap gap-1" @click.stop>
                        <button
                            v-for="tag in catalogTags"
                            :key="tag.id"
                            type="button"
                            class="inline-flex h-7 max-w-[9rem] items-center gap-1 truncate border px-2 text-[11px] font-medium transition-colors disabled:cursor-not-allowed disabled:opacity-40"
                            :class="flagChipClass(rowHasTag(row, tag.id))"
                            :disabled="isRowBusy(row.id)"
                            :title="tag.label"
                            @click="toggleTagChip(row, tag)"
                        >
                            <span
                                class="inline-block h-2 w-2 shrink-0 border border-bo-border"
                                :style="{ backgroundColor: tag.color }"
                            />
                            {{ tag.label }}
                        </button>
                        <span v-if="catalogTags.length === 0" class="text-xs text-bo-muted">—</span>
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
                <template #cell-status="{ row }">
                    <div @click.stop>
                        <button
                            type="button"
                            role="switch"
                            class="inline-flex h-7 items-center border px-2.5 text-xs font-medium transition-colors disabled:cursor-not-allowed disabled:opacity-40"
                            :class="flagChipClass(row.status === 'active')"
                            :aria-checked="row.status === 'active' ? 'true' : 'false'"
                            :aria-label="row.status === 'active' ? 'Активен: да' : 'Активен: нет'"
                            :disabled="isRowBusy(row.id)"
                            @click="toggleActive(row, row.status !== 'active')"
                        >
                            активен
                        </button>
                    </div>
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
