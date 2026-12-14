<script setup>
import { computed, onMounted, reactive, ref, watch } from "vue";
import {
    getEntryTags,
    listCatalogSets,
    listCatalogTags,
    syncEntryTags,
} from "../../../../api/catalog.js";
import { useApi } from "../../../../shell/composables/useApi.js";
import { useToast } from "../../../../shell/composables/useToast.js";
import UiBadge from "../../../../shell/components/ui/UiBadge.vue";
import UiButton from "../../../../shell/components/ui/UiButton.vue";
import UiCard from "../../../../shell/components/ui/UiCard.vue";
import { fetchAllProducts } from "../../composables/fetchAllProducts.js";
import { isSystemEligibilityCode } from "../../../../shell/menu/eligibilityTags.js";

defineProps({
    embedded: { type: Boolean, default: false },
});

const toast = useToast();
const loadApi = useApi();
const saveApi = useApi();

const tags = ref([]);
const products = ref([]);
const sets = ref([]);
const form = reactive({
    entry_kind: "product",
    entry_id: "",
    /** @type {number[]} */
    tag_ids: [],
});

const entryOptions = computed(() => {
    if (form.entry_kind === "set") {
        return sets.value.map((row) => ({
            id: Number(row.id),
            label: row.name ?? `Набор #${row.id}`,
        }));
    }
    return products.value.map((row) => ({
        id: Number(row.id),
        label: row.name ?? `Товар #${row.id}`,
    }));
});

const selectedTagSet = computed(() => new Set(form.tag_ids));

async function loadDictionaries() {
    try {
        const [tagsPayload, catalogSets, allProducts] = await loadApi.run(() =>
            Promise.all([listCatalogTags(), listCatalogSets(), fetchAllProducts()]),
        );
        tags.value = (Array.isArray(tagsPayload?.items) ? tagsPayload.items : []).filter(
            (tag) => !isSystemEligibilityCode(tag?.code),
        );
        sets.value = Array.isArray(catalogSets?.items) ? catalogSets.items : [];
        products.value = allProducts;
    } catch (err) {
        toast.error(err instanceof Error ? err.message : "Не удалось загрузить справочники");
    }
}

async function loadAssign() {
    const entryId = Number(form.entry_id);
    if (!entryId) {
        form.tag_ids = [];
        return;
    }
    try {
        const payload = await loadApi.run(() =>
            getEntryTags({
                entry_kind: form.entry_kind,
                entry_id: entryId,
            }),
        );
        form.tag_ids = Array.isArray(payload?.tag_ids) ? payload.tag_ids.map(Number) : [];
    } catch (err) {
        toast.error(err instanceof Error ? err.message : "Не удалось загрузить назначения");
    }
}

function toggleTag(id) {
    const num = Number(id);
    form.tag_ids = selectedTagSet.value.has(num)
        ? form.tag_ids.filter((value) => value !== num)
        : [...form.tag_ids, num];
}

async function save() {
    const entryId = Number(form.entry_id);
    if (!entryId) {
        toast.error("Выбери позицию");
        return;
    }
    try {
        await saveApi.run(() =>
            syncEntryTags({
                entry_kind: form.entry_kind,
                entry_id: entryId,
                tag_ids: form.tag_ids,
            }),
        );
        toast.success("Теги сохранены");
        await loadAssign();
    } catch (err) {
        toast.error(err instanceof Error ? err.message : "Ошибка сохранения");
    }
}

watch(
    () => [form.entry_kind, form.entry_id],
    () => {
        loadAssign();
    },
);

watch(
    () => form.entry_kind,
    () => {
        form.entry_id = "";
        form.tag_ids = [];
    },
);

onMounted(loadDictionaries);
</script>

<template>
    <UiCard title="Теги на позициях">
        <p class="mb-4 text-sm text-bo-muted">
            Витринные tag-assign на позиции каталога. Eligibility (complement/gift/accompanying) —
            на товаре, не здесь.
        </p>

        <div class="mb-4 flex flex-wrap gap-3">
            <select
                v-model="form.entry_kind"
                class="h-11 border border-bo-border bg-bo-bg px-3 text-sm text-bo-fg"
            >
                <option value="product">Товар</option>
                <option value="set">Набор</option>
            </select>
            <select
                v-model="form.entry_id"
                class="h-11 min-w-[16rem] flex-1 border border-bo-border bg-bo-bg px-3 text-sm text-bo-fg"
            >
                <option value="">Выбери позицию…</option>
                <option v-for="row in entryOptions" :key="row.id" :value="String(row.id)">
                    {{ row.label }}
                </option>
            </select>
        </div>

        <div class="mb-4 flex flex-wrap gap-2">
            <button
                v-for="tag in tags"
                :key="tag.id"
                type="button"
                class="inline-flex items-center gap-2 border px-3 py-2 text-sm transition-colors"
                :class="
                    selectedTagSet.has(Number(tag.id))
                        ? 'border-bo-accent bg-bo-accent/20 text-bo-fg'
                        : 'border-bo-border bg-black/20 text-bo-muted hover:text-bo-fg'
                "
                @click="toggleTag(tag.id)"
            >
                <UiBadge :text="tag.label || tag.code" />
            </button>
            <p v-if="tags.length === 0" class="text-sm text-bo-muted">Нет коммерческих тегов.</p>
        </div>

        <UiButton :disabled="saveApi.loading || !form.entry_id" @click="save">Сохранить</UiButton>
    </UiCard>
</template>
