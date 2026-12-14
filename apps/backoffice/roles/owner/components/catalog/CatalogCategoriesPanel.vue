<script setup>
import { computed, onMounted, ref } from "vue";
import { useRouter } from "vue-router";
import draggable from "vuedraggable";
import {
    deleteCatalogCategory,
    listCatalogCategories,
    reorderCatalogCategories,
} from "../../../../api/catalog.js";
import { useApi } from "../../../../shell/composables/useApi.js";
import { useToast } from "../../../../shell/composables/useToast.js";
import ShellIcon from "../../../../shell/components/ShellIcon.vue";
import UiBadge from "../../../../shell/components/ui/UiBadge.vue";
import UiButton from "../../../../shell/components/ui/UiButton.vue";
import UiCard from "../../../../shell/components/ui/UiCard.vue";
import UiConfirmDialog from "../../../../shell/components/ui/UiConfirmDialog.vue";
import UiInput from "../../../../shell/components/ui/UiInput.vue";

const router = useRouter();
const toast = useToast();
const loadApi = useApi();
const reorderApi = useApi();

const searchQuery = ref("");
const rows = ref([]);
const deleteTarget = ref(null);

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
        const hay = `${row.name ?? ""} ${row.slug ?? ""}`.toLowerCase();
        return hay.includes(q);
    });
});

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
                    <UiBadge
                        :variant="element.is_active ? 'success' : 'neutral'"
                        :text="element.is_active ? 'активна' : 'выкл'"
                    />
                    <UiBadge v-if="element.is_on_vitrine" variant="success" text="витрина" />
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
                <UiBadge
                    :variant="element.is_active ? 'success' : 'neutral'"
                    :text="element.is_active ? 'активна' : 'выкл'"
                />
                <UiBadge v-if="element.is_on_vitrine" variant="success" text="витрина" />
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
