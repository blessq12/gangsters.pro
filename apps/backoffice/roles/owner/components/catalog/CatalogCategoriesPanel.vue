<script setup>
import { computed, onMounted, reactive, ref } from "vue";
import { useRouter } from "vue-router";
import draggable from "vuedraggable";
import {
    deleteCatalogCategory,
    listCatalogCategories,
    reorderCatalogCategories,
    updateCatalogCategory,
} from "../../../../api/catalog.js";
import { useApi } from "../../../../shell/composables/useApi.js";
import { useToast } from "../../../../shell/composables/useToast.js";
import ShellIcon from "../../../../shell/components/ShellIcon.vue";
import UiButton from "../../../../shell/components/ui/UiButton.vue";
import UiCard from "../../../../shell/components/ui/UiCard.vue";
import UiConfirmDialog from "../../../../shell/components/ui/UiConfirmDialog.vue";
import UiInput from "../../../../shell/components/ui/UiInput.vue";

const CATEGORY_FLAG_CHIPS = [
    { key: "is_active", label: "активна" },
    { key: "is_on_vitrine", label: "витрина" },
];

const router = useRouter();
const toast = useToast();
const loadApi = useApi();
const reorderApi = useApi();

const searchQuery = ref("");
const rows = ref([]);
const deleteTarget = ref(null);
/** @type {Record<number, boolean>} */
const flagsBusyById = reactive({});

const confirmMessage = computed(() =>
    deleteTarget.value ? `Удалить категорию «${deleteTarget.value.name}» из справочника?` : "",
);

const isSearching = computed(() => searchQuery.value.trim() !== "");

const filteredRows = computed(() => {
    const q = searchQuery.value.trim().toLowerCase();
    if (!q) {
        return rows.value;
    }
    return rows.value.filter((row) => {
        const hay = `${row.name ?? ""} ${row.id ?? ""}`.toLowerCase();
        return hay.includes(q);
    });
});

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
function categoryChipOn(row, key) {
    if (key === "is_active") {
        return row.is_active !== false;
    }
    return Boolean(row[key]);
}

/**
 * @param {Record<string, unknown>} row
 * @param {string} key
 */
async function toggleCategoryChip(row, key) {
    const id = Number(row.id);
    if (!Number.isFinite(id) || id < 1 || flagsBusyById[id]) {
        return;
    }
    const name = String(row.name ?? "").trim();
    if (name === "") {
        toast.error("Нельзя править категорию без названия");
        return;
    }

    const previousActive = row.is_active !== false;
    const previousVitrine = Boolean(row.is_on_vitrine);
    let isActive = previousActive;
    let isOnVitrine = previousVitrine;
    if (key === "is_active") {
        isActive = !previousActive;
        row.is_active = isActive;
    } else if (key === "is_on_vitrine") {
        isOnVitrine = !previousVitrine;
        row.is_on_vitrine = isOnVitrine;
    } else {
        return;
    }

    flagsBusyById[id] = true;
    try {
        const saved = await updateCatalogCategory(id, {
            name,
            sort_order: Number(row.sort_order ?? 0),
            is_active: isActive,
            is_on_vitrine: isOnVitrine,
        });
        row.is_active = saved?.is_active !== false;
        row.is_on_vitrine = Boolean(saved?.is_on_vitrine);
    } catch (err) {
        row.is_active = previousActive;
        row.is_on_vitrine = previousVitrine;
        toast.error(err instanceof Error ? err.message : "Не удалось сохранить свойство");
    } finally {
        delete flagsBusyById[id];
    }
}

async function load() {
    try {
        const payload = await loadApi.run(() => listCatalogCategories());
        const items = Array.isArray(payload?.items) ? payload.items : [];
        rows.value = items
            .slice()
            .sort((a, b) => Number(a.sort_order) - Number(b.sort_order));
    } catch (err) {
        toast.error(err instanceof Error ? err.message : "Не удалось загрузить категории");
    }
}

function openCreate() {
    router.push({ name: "owner-catalog-category", params: { id: "new" } });
}

function openEdit(row) {
    router.push({ name: "owner-catalog-category", params: { id: row.id } });
}

async function onReorder() {
    if (isSearching.value) {
        return;
    }
    try {
        await reorderApi.run(() =>
            reorderCatalogCategories(rows.value.map((row) => Number(row.id))),
        );
    } catch (err) {
        toast.error(err instanceof Error ? err.message : "Не удалось сохранить порядок");
        await load();
    }
}

async function confirmDelete() {
    const target = deleteTarget.value;
    deleteTarget.value = null;
    if (!target) {
        return;
    }
    try {
        await deleteCatalogCategory(target.id);
        toast.success("Удалено");
        await load();
    } catch (err) {
        toast.error(err instanceof Error ? err.message : "Не удалось удалить");
    }
}

onMounted(load);
</script>

<template>
    <UiCard title="Категории сети">
        <template #actions>
            <UiButton @click="openCreate">+ Категория</UiButton>
        </template>

        <p class="mb-4 text-sm text-bo-muted">
            Перетащи строки для порядка сети. Состав и reorder внутри — на экране категории.
        </p>

        <div class="mb-4 max-w-md">
            <UiInput v-model="searchQuery" type="search" placeholder="Поиск по названию" />
        </div>

        <div v-if="loadApi.loading" class="text-sm text-bo-muted">Загрузка…</div>
        <div v-else-if="filteredRows.length === 0" class="text-sm text-bo-muted">
            Ничего не найдено
        </div>
        <draggable
            v-else-if="!isSearching"
            v-model="rows"
            item-key="id"
            handle=".drag-handle"
            class="divide-y divide-bo-border border border-bo-border"
            @end="onReorder"
        >
            <template #item="{ element }">
                <div class="flex flex-wrap items-center gap-2 px-3 py-2.5">
                    <button
                        type="button"
                        class="drag-handle cursor-grab px-1 text-bo-muted"
                        aria-label="Перетащить"
                    >
                        ⋮⋮
                    </button>
                    <button
                        type="button"
                        class="min-w-0 flex-1 text-left text-sm font-medium text-bo-fg"
                        @click="openEdit(element)"
                    >
                        {{ element.name }}
                    </button>
                    <span class="text-xs text-bo-muted">
                        {{ (element.items ?? []).length }} поз.
                    </span>
                    <div class="flex flex-wrap gap-1">
                        <button
                            v-for="chip in CATEGORY_FLAG_CHIPS"
                            :key="chip.key"
                            type="button"
                            class="inline-flex h-7 items-center border px-2 text-[11px] font-medium transition-colors disabled:cursor-not-allowed disabled:opacity-40"
                            :class="chipClass(categoryChipOn(element, chip.key))"
                            :disabled="flagsBusyById[Number(element.id)]"
                            @click.stop="toggleCategoryChip(element, chip.key)"
                        >
                            {{ chip.label }}
                        </button>
                    </div>
                    <div class="flex flex-wrap gap-1">
                        <UiButton class="!h-9 !px-2.5" @click.stop="openEdit(element)">
                            <ShellIcon name="edit" class="h-4 w-4" />
                        </UiButton>
                        <UiButton class="!h-9 !px-2.5" @click.stop="deleteTarget = element">
                            <ShellIcon name="trash" class="h-4 w-4" />
                        </UiButton>
                    </div>
                </div>
            </template>
        </draggable>
        <ul v-else class="divide-y divide-bo-border border border-bo-border">
            <li
                v-for="element in filteredRows"
                :key="element.id"
                class="flex flex-wrap items-center gap-2 px-3 py-2.5"
            >
                <button
                    type="button"
                    class="min-w-0 flex-1 text-left text-sm font-medium text-bo-fg"
                    @click="openEdit(element)"
                >
                    {{ element.name }}
                </button>
                <span class="text-xs text-bo-muted">{{ (element.items ?? []).length }} поз.</span>
                <div class="flex flex-wrap gap-1">
                    <button
                        v-for="chip in CATEGORY_FLAG_CHIPS"
                        :key="chip.key"
                        type="button"
                        class="inline-flex h-7 items-center border px-2 text-[11px] font-medium transition-colors disabled:cursor-not-allowed disabled:opacity-40"
                        :class="chipClass(categoryChipOn(element, chip.key))"
                        :disabled="flagsBusyById[Number(element.id)]"
                        @click.stop="toggleCategoryChip(element, chip.key)"
                    >
                        {{ chip.label }}
                    </button>
                </div>
                <div class="flex flex-wrap gap-1">
                    <UiButton class="!h-9 !px-2.5" @click.stop="openEdit(element)">
                        <ShellIcon name="edit" class="h-4 w-4" />
                    </UiButton>
                    <UiButton class="!h-9 !px-2.5" @click.stop="deleteTarget = element">
                        <ShellIcon name="trash" class="h-4 w-4" />
                    </UiButton>
                </div>
            </li>
        </ul>

        <UiConfirmDialog
            :open="deleteTarget !== null"
            title="Удаление категории"
            :message="confirmMessage"
            @confirm="confirmDelete"
            @cancel="deleteTarget = null"
        />
    </UiCard>
</template>
