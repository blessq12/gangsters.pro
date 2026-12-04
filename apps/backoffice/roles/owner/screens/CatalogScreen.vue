<script setup>
import { computed, onMounted, reactive, ref } from "vue";
import { useRouter } from "vue-router";
import { deleteProduct, updateProductActive, updateProductFlags } from "../../../api/catalog.js";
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

const columns = [
    { key: "name", label: "Название" },
    { key: "flags", label: "Флаги", width: "160px" },
    { key: "status", label: "Статус", width: "110px" },
    { key: "actions", label: "", width: "112px" },
];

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
 * @param {'is_roll'|'is_hot'} key
 * @param {boolean} nextValue
 */
async function toggleFlag(row, key, nextValue) {
    const id = Number(row.id);
    if (!Number.isFinite(id) || id < 1 || isRowBusy(id)) {
        return;
    }

    const previous = {
        is_roll: Boolean(row.is_roll),
        is_hot: Boolean(row.is_hot),
    };

    row[key] = nextValue;
    const payload = {
        is_roll: Boolean(row.is_roll),
        is_hot: Boolean(row.is_hot),
    };

    flagsBusyById[id] = true;
    try {
        const saved = await updateProductFlags(id, payload);
        row.is_roll = Boolean(saved?.is_roll ?? payload.is_roll);
        row.is_hot = Boolean(saved?.is_hot ?? payload.is_hot);
    } catch (err) {
        row.is_roll = previous.is_roll;
        row.is_hot = previous.is_hot;
        toast.error(err instanceof Error ? err.message : "Не удалось сохранить флаги");
    } finally {
        delete flagsBusyById[id];
    }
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

async function load() {
    try {
        const items = await catalogApi.run(() => fetchAllProducts());
        setItems(items);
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
                <template #cell-flags="{ row }">
                    <div class="flex flex-wrap gap-1.5" @click.stop>
                        <button
                            type="button"
                            role="switch"
                            class="inline-flex h-7 items-center border px-2.5 text-xs font-medium transition-colors disabled:cursor-not-allowed disabled:opacity-40"
                            :class="flagChipClass(Boolean(row.is_roll))"
                            :aria-checked="Boolean(row.is_roll) ? 'true' : 'false'"
                            :aria-label="Boolean(row.is_roll) ? 'Ролл: да' : 'Ролл: нет'"
                            :disabled="isRowBusy(row.id)"
                            @click="toggleFlag(row, 'is_roll', !Boolean(row.is_roll))"
                        >
                            ролл
                        </button>
                        <button
                            type="button"
                            role="switch"
                            class="inline-flex h-7 items-center border px-2.5 text-xs font-medium transition-colors disabled:cursor-not-allowed disabled:opacity-40"
                            :class="flagChipClass(Boolean(row.is_hot))"
                            :aria-checked="Boolean(row.is_hot) ? 'true' : 'false'"
                            :aria-label="Boolean(row.is_hot) ? 'Горячее: да' : 'Горячее: нет'"
                            :disabled="isRowBusy(row.id)"
                            @click="toggleFlag(row, 'is_hot', !Boolean(row.is_hot))"
                        >
                            горячее
                        </button>
                    </div>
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
