<script setup>
import { computed, onMounted, reactive, ref } from "vue";
import draggable from "vuedraggable";
import {
    deleteFilterTag,
    listFilterTags,
    reorderFilterTags,
    storeFilterTag,
    updateFilterTag,
} from "../../../../api/catalog.js";
import { useApi } from "../../../../shell/composables/useApi.js";
import { useToast } from "../../../../shell/composables/useToast.js";
import ShellIcon from "../../../../shell/components/ShellIcon.vue";
import UiBadge from "../../../../shell/components/ui/UiBadge.vue";
import UiButton from "../../../../shell/components/ui/UiButton.vue";
import UiCard from "../../../../shell/components/ui/UiCard.vue";
import UiConfirmDialog from "../../../../shell/components/ui/UiConfirmDialog.vue";
import UiFormField from "../../../../shell/components/ui/UiFormField.vue";
import UiInput from "../../../../shell/components/ui/UiInput.vue";
import UiToggle from "../../../../shell/components/ui/UiToggle.vue";

const toast = useToast();
const loadApi = useApi();
const saveApi = useApi();
const reorderApi = useApi();

const searchQuery = ref("");
const rows = ref([]);
const deleteTarget = ref(null);
const editorOpen = ref(false);
const editingId = ref(/** @type {number|null} */ (null));
const fieldErrors = reactive({});
const form = reactive({
    name: "",
    is_active: true,
});

const confirmMessage = computed(() =>
    deleteTarget.value ? `Удалить тег «${deleteTarget.value.name}»?` : "",
);

const isSearching = computed(() => searchQuery.value.trim() !== "");

const filteredRows = computed(() => {
    const q = searchQuery.value.trim().toLowerCase();
    if (!q) {
        return rows.value;
    }
    return rows.value.filter((row) => String(row.name ?? "").toLowerCase().includes(q));
});

const editorTitle = computed(() => (editingId.value ? "Редактировать тег" : "Новый тег"));

function clearErrors() {
    Object.keys(fieldErrors).forEach((key) => {
        delete fieldErrors[key];
    });
}

function openCreate() {
    editingId.value = null;
    form.name = "";
    form.is_active = true;
    clearErrors();
    editorOpen.value = true;
}

function openEdit(row) {
    editingId.value = Number(row.id);
    form.name = String(row.name ?? "");
    form.is_active = row.is_active !== false;
    clearErrors();
    editorOpen.value = true;
}

function closeEditor() {
    editorOpen.value = false;
    editingId.value = null;
}

function validate() {
    clearErrors();
    if (!String(form.name).trim()) {
        fieldErrors.name = "Обязательное поле";
    }
    return Object.keys(fieldErrors).length === 0;
}

async function load() {
    try {
        const payload = await loadApi.run(() => listFilterTags());
        const items = Array.isArray(payload?.items) ? payload.items : [];
        rows.value = items
            .slice()
            .sort((a, b) => Number(a.sort_order) - Number(b.sort_order));
    } catch (err) {
        toast.error(err instanceof Error ? err.message : "Не удалось загрузить теги");
    }
}

async function save() {
    if (!validate()) {
        toast.error("Проверьте поля");
        return;
    }
    const body = {
        name: form.name.trim(),
        is_active: Boolean(form.is_active),
        sort_order: editingId.value
            ? Number(rows.value.find((row) => Number(row.id) === editingId.value)?.sort_order ?? 0)
            : rows.value.length,
    };
    try {
        await saveApi.run(async () => {
            if (editingId.value) {
                await updateFilterTag(editingId.value, body);
            } else {
                await storeFilterTag(body);
            }
        });
        toast.success(editingId.value ? "Сохранено" : "Создано");
        closeEditor();
        await load();
    } catch (err) {
        toast.error(err instanceof Error ? err.message : "Ошибка сохранения");
    }
}

async function onReorder() {
    if (isSearching.value) {
        return;
    }
    try {
        await reorderApi.run(() => reorderFilterTags(rows.value.map((row) => Number(row.id))));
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
        await deleteFilterTag(target.id);
        toast.success("Удалено");
        await load();
    } catch (err) {
        toast.error(err instanceof Error ? err.message : "Не удалось удалить");
    }
}

onMounted(load);
</script>

<template>
    <UiCard title="Теги витрины">
        <template #actions>
            <UiButton @click="openCreate">+ Тег</UiButton>
        </template>

        <p class="mb-4 text-sm text-bo-muted">
            Якоря группировок для покупателя. Не свойства товара и не бизнес-пулы.
        </p>

        <div class="mb-4 max-w-md">
            <UiInput v-model="searchQuery" type="search" placeholder="Поиск по названию" />
        </div>

        <div
            v-if="editorOpen"
            class="mb-4 space-y-3 border border-bo-border bg-white/[0.03] p-4"
        >
            <h3 class="text-sm font-semibold text-bo-fg">{{ editorTitle }}</h3>
            <UiFormField label="Название" required :error="fieldErrors.name">
                <UiInput v-model="form.name" />
            </UiFormField>
            <UiToggle v-model="form.is_active" label-on="Активен" label-off="Выключен" />
            <div class="flex flex-wrap gap-2">
                <UiButton :disabled="saveApi.loading" @click="save">Сохранить</UiButton>
                <UiButton class="!bg-white/10 !text-bo-fg" @click="closeEditor">Отмена</UiButton>
            </div>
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
                    <UiBadge
                        :variant="element.is_active ? 'success' : 'neutral'"
                        :text="element.is_active ? 'активен' : 'выкл'"
                    />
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
                <UiBadge
                    :variant="element.is_active ? 'success' : 'neutral'"
                    :text="element.is_active ? 'активен' : 'выкл'"
                />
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
            title="Удаление тега"
            :message="confirmMessage"
            @confirm="confirmDelete"
            @cancel="deleteTarget = null"
        />
    </UiCard>
</template>
