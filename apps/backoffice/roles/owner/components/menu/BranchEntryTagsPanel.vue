<script setup>
import { computed, onMounted, reactive, ref, watch } from "vue";
import { listCatalogSets, listCatalogTags } from "../../../../api/catalog.js";
import { getBranchEntryTags, syncBranchEntryTags } from "../../../../api/company.js";
import { useApi } from "../../../../shell/composables/useApi.js";
import { useToast } from "../../../../shell/composables/useToast.js";
import UiBadge from "../../../../shell/components/ui/UiBadge.vue";
import UiButton from "../../../../shell/components/ui/UiButton.vue";
import UiCard from "../../../../shell/components/ui/UiCard.vue";
import { fetchAllProducts } from "../../composables/fetchAllProducts.js";
import { useOwnerBranchContext } from "../../composables/useOwnerBranchContext.js";
import { isSystemEligibilityCode } from "../../../../shell/menu/eligibilityTags.js";

defineProps({
    embedded: { type: Boolean, default: false },
});

const toast = useToast();
const loadApi = useApi();
const saveApi = useApi();
const { selectedBranchId, ensureLoaded } = useOwnerBranchContext();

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
    const branchId = selectedBranchId.value;
    const entryId = Number(form.entry_id);
    if (!branchId || !entryId) {
        form.tag_ids = [];
        return;
    }
    try {
        const payload = await loadApi.run(() =>
            getBranchEntryTags(branchId, {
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
    const branchId = selectedBranchId.value;
    const entryId = Number(form.entry_id);
    if (!branchId) {
        toast.error("Выбери филиал");
        return;
    }
    if (!entryId) {
        toast.error("Выбери позицию");
        return;
    }
    try {
        await saveApi.run(() =>
            syncBranchEntryTags(branchId, {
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
    () => [selectedBranchId.value, form.entry_kind, form.entry_id],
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

onMounted(async () => {
    await ensureLoaded();
    await loadDictionaries();
});
</script>

<template>
    <UiCard title="Теги на позициях">
        <p class="mb-4 text-sm text-bo-muted">
            Витринные tag-assign на позиции филиала. Eligibility (complement/gift/accompanying) —
            только на карточке товара в справочнике, здесь их нет.
        </p>

        <div class="grid gap-4 md:grid-cols-2">
            <label class="space-y-1 text-sm">
                <span class="text-bo-muted">Тип позиции</span>
                <select
                    v-model="form.entry_kind"
                    class="h-11 w-full border border-bo-border bg-bo-bg px-3 text-bo-fg"
                >
                    <option value="product">Товар</option>
                    <option value="set">Набор</option>
                </select>
            </label>
            <label class="space-y-1 text-sm">
                <span class="text-bo-muted">Позиция</span>
                <select
                    v-model="form.entry_id"
                    class="h-11 w-full border border-bo-border bg-bo-bg px-3 text-bo-fg"
                >
                    <option value="">Выбери…</option>
                    <option
                        v-for="option in entryOptions"
                        :key="option.id"
                        :value="String(option.id)"
                    >
                        {{ option.label }}
                    </option>
                </select>
            </label>
        </div>

        <div class="mt-6 space-y-3">
            <div class="text-sm font-medium text-bo-fg">Теги словаря</div>
            <div v-if="tags.length === 0" class="text-sm text-bo-muted">
                В справочнике пока нет тегов.
            </div>
            <div v-else class="flex flex-wrap gap-2">
                <button
                    v-for="tag in tags"
                    :key="tag.id"
                    type="button"
                    class="inline-flex items-center gap-2 border px-3 py-2 text-sm transition-colors"
                    :class="
                        selectedTagSet.has(Number(tag.id))
                            ? 'border-bo-accent bg-bo-accent/15 text-bo-fg'
                            : 'border-bo-border bg-white/[0.03] text-bo-muted hover:text-bo-fg'
                    "
                    :disabled="!form.entry_id"
                    @click="toggleTag(tag.id)"
                >
                    <span
                        class="inline-block h-3 w-3 border border-bo-border"
                        :style="{ backgroundColor: tag.color }"
                    />
                    {{ tag.label }}
                    <UiBadge
                        v-if="!tag.is_active"
                        variant="neutral"
                        text="выкл"
                    />
                </button>
            </div>
        </div>

        <div class="mt-6">
            <UiButton
                :disabled="!form.entry_id || saveApi.loading"
                @click="save"
            >
                Сохранить назначения
            </UiButton>
        </div>
    </UiCard>
</template>
