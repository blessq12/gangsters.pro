<script setup>
import { computed, onMounted, ref, watch } from "vue";
import { listCatalogSets } from "../../../../api/catalog.js";
import {
    deleteBranchSet,
    listBranchSets,
    upsertBranchSetOffer,
} from "../../../../api/company.js";
import { useApi } from "../../../../shell/composables/useApi.js";
import { useClientList } from "../../../../shell/composables/useClientList.js";
import { useToast } from "../../../../shell/composables/useToast.js";
import UiBadge from "../../../../shell/components/ui/UiBadge.vue";
import UiButton from "../../../../shell/components/ui/UiButton.vue";
import UiCard from "../../../../shell/components/ui/UiCard.vue";
import UiConfirmDialog from "../../../../shell/components/ui/UiConfirmDialog.vue";
import UiInput from "../../../../shell/components/ui/UiInput.vue";
import UiPagination from "../../../../shell/components/ui/UiPagination.vue";
import UiTable from "../../../../shell/components/ui/UiTable.vue";
import UiToggle from "../../../../shell/components/ui/UiToggle.vue";
import { useOwnerBranchContext } from "../../composables/useOwnerBranchContext.js";

defineProps({
    embedded: { type: Boolean, default: false },
});

const toast = useToast();
const loadApi = useApi();
const { selectedBranchId, ensureLoaded } = useOwnerBranchContext();

const { searchQuery, page, perPage, total, pageItems, setItems } = useClientList({
    perPage: 20,
    getHaystack: (row) => `${row.name ?? ""} ${row.id ?? ""}`,
});

const removeTarget = ref(null);

const columns = [
    { key: "name", label: "Набор" },
    { key: "isAvailable", label: "В продаже", width: "170px" },
    { key: "priceRubles", label: "Цена в филиале (₽)", width: "190px" },
    { key: "actions", label: "", width: "220px" },
];

const confirmMessage = computed(() =>
    removeTarget.value ? `Убрать «${removeTarget.value.name}» из продажи филиала?` : "",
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

function compositionLabel(set) {
    const lines = Array.isArray(set?.lines) ? set.lines : [];
    if (lines.length === 0) {
        return "";
    }
    return lines
        .map((line) => {
            const size =
                line.size_code != null && String(line.size_code) !== ""
                    ? ` · ${line.size_code}`
                    : "";
            return `#${line.catalog_item_id}${size}×${line.quantity}`;
        })
        .join(", ");
}

function buildRow(set, offerById) {
    const offer = offerById.get(Number(set.id));
    const priceRubles = offer ? kopecksToRubles(offer.price_kopecks) : "";
    const isAvailable = offer ? Boolean(offer.is_available) : false;
    return {
        id: Number(set.id),
        name: set.name ?? `#${set.id}`,
        composition: compositionLabel(set),
        inSale: Boolean(offer),
        isAvailable,
        priceRubles,
        saved: { isAvailable, priceRubles },
        saving: false,
        error: "",
    };
}

async function load() {
    const branchId = selectedBranchId.value;
    if (!branchId) {
        setItems([]);
        return;
    }
    try {
        const [catalogSets, branchSets] = await loadApi.run(() =>
            Promise.all([listCatalogSets(), listBranchSets(branchId)]),
        );
        if (branchId !== selectedBranchId.value) {
            return;
        }
        const offerById = new Map(
            (Array.isArray(branchSets?.items) ? branchSets.items : []).map((row) => [
                Number(row.id),
                row,
            ]),
        );
        setItems(
            (Array.isArray(catalogSets?.items) ? catalogSets.items : []).map((set) =>
                buildRow(set, offerById),
            ),
        );
    } catch (err) {
        toast.error(err instanceof Error ? err.message : "Не удалось загрузить офферы наборов");
    }
}

function isDirty(row) {
    return row.isAvailable !== row.saved.isAvailable || row.priceRubles !== row.saved.priceRubles;
}

async function saveRow(row) {
    const branchId = selectedBranchId.value;
    if (!branchId) {
        toast.error("Выбери филиал");
        return;
    }
    const priceKopecks = rublesToKopecks(row.priceRubles);
    if (priceKopecks === null) {
        row.error = "Укажите цену ≥ 0";
        return;
    }
    row.error = "";
    row.saving = true;
    try {
        const saved = await upsertBranchSetOffer(branchId, row.id, {
            is_available: row.isAvailable,
            price_kopecks: priceKopecks,
        });
        row.inSale = true;
        row.isAvailable = Boolean(saved?.is_available ?? row.isAvailable);
        row.priceRubles = kopecksToRubles(saved?.price_kopecks ?? priceKopecks);
        row.saved = { isAvailable: row.isAvailable, priceRubles: row.priceRubles };
        toast.success("Оффер сохранён");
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
        await deleteBranchSet(branchId, row.id);
        row.inSale = false;
        row.isAvailable = false;
        row.priceRubles = "";
        row.saved = { isAvailable: false, priceRubles: "" };
        toast.success("Набор убран из продажи филиала");
    } catch (err) {
        toast.error(err instanceof Error ? err.message : "Ошибка удаления");
    } finally {
        row.saving = false;
    }
}

watch(selectedBranchId, load);
onMounted(async () => {
    await ensureLoaded();
    await load();
});
</script>

<template>
    <UiCard title="Наборы в продаже">
        <p class="mb-4 text-sm text-bo-muted">
            Цена и доступность на филиале. Состав — в режиме «Справочник».
        </p>

        <div class="mb-4 max-w-md">
            <UiInput v-model="searchQuery" type="search" placeholder="Поиск по названию" />
        </div>

        <UiTable
            :columns="columns"
            :rows="pageItems"
            :loading="loadApi.loading"
            empty-text="Нет наборов в справочнике"
        >
            <template #cell-name="{ row }">
                <div class="space-y-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <span>{{ row.name }}</span>
                        <UiBadge
                            :variant="row.inSale ? 'success' : 'neutral'"
                            :text="row.inSale ? 'в продаже' : 'не продаётся'"
                        />
                    </div>
                    <p v-if="row.composition" class="text-xs text-bo-muted">
                        Состав: {{ row.composition }}
                    </p>
                </div>
            </template>
            <template #cell-isAvailable="{ row }">
                <UiToggle v-model="row.isAvailable" aria-label="В продаже" :disabled="row.saving" />
            </template>
            <template #cell-priceRubles="{ row }">
                <UiInput v-model="row.priceRubles" type="text" class="!w-28" :disabled="row.saving" />
                <p v-if="row.error" class="mt-1 text-xs text-bo-danger">{{ row.error }}</p>
            </template>
            <template #cell-actions="{ row }">
                <div class="flex flex-wrap gap-1">
                    <UiButton
                        class="!h-9 !px-3"
                        :disabled="row.saving || !isDirty(row)"
                        @click="saveRow(row)"
                    >
                        Сохранить
                    </UiButton>
                    <UiButton
                        v-if="row.inSale"
                        class="!h-9 !px-3"
                        :disabled="row.saving"
                        @click="removeTarget = row"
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

        <UiConfirmDialog
            :open="removeTarget !== null"
            title="Убрать из продажи"
            :message="confirmMessage"
            @confirm="confirmRemove"
            @cancel="removeTarget = null"
        />
    </UiCard>
</template>
