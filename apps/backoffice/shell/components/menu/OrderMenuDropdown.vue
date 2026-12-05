<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from "vue";
import UiButton from "../ui/UiButton.vue";
import UiInput from "../ui/UiInput.vue";
import { useBranchMenuSearch } from "../../composables/useBranchMenuSearch.js";
import BranchMenuProductTile from "./BranchMenuProductTile.vue";

const props = defineProps({
    /** Категории меню филиала (предпочтительно) */
    categories: { type: Array, default: () => [] },
    /** Плоский fallback, если категорий нет */
    menuItems: { type: Array, default: () => [] },
    loading: { type: Boolean, default: false },
    disabled: { type: Boolean, default: false },
});

/**
 * Emit add: BranchMenuSelectPayload
 */
const emit = defineEmits(["add"]);

const pickerOpen = ref(false);
const rootEl = ref(/** @type {HTMLElement|null} */ (null));
/** @type {import('vue').Ref<Record<string, unknown>|null>} */
const sizePickItem = ref(null);
const sizeCode = ref("");

const categoriesForSearch = computed(() => {
    if (Array.isArray(props.categories) && props.categories.length > 0) {
        return props.categories;
    }
    const items = Array.isArray(props.menuItems) ? props.menuItems : [];
    if (items.length === 0) {
        return [];
    }
    return [{ id: "all", label: "Меню", items }];
});

const { query, dropdownHits, resetSearch } = useBranchMenuSearch({
    categories: categoriesForSearch,
});

const sizeOptions = computed(() =>
    Array.isArray(sizePickItem.value?.sizes) ? sizePickItem.value.sizes : [],
);

function openPicker() {
    if (props.disabled) {
        return;
    }
    pickerOpen.value = true;
    sizePickItem.value = null;
    sizeCode.value = "";
    resetSearch();
}

function closePicker() {
    pickerOpen.value = false;
    sizePickItem.value = null;
    sizeCode.value = "";
    resetSearch();
}

/**
 * @param {Record<string, unknown>} item
 */
function openItem(item) {
    if (item.kind === "product" && item.has_sizes) {
        sizePickItem.value = item;
        sizeCode.value = String(item.sizes?.[0]?.code || "");
        return;
    }
    /** @type {Record<string, unknown>} */
    const payload = {
        kind: String(item.kind || "product"),
        id: Number(item.id),
        product_id: Number(item.id),
        name: String(item.name || `Товар #${item.id}`),
        size_code: null,
        size_label: null,
        price_rubles: item.price_rubles ?? null,
        price_kopecks: item.price_kopecks ?? null,
    };
    if (payload.kind === "set") {
        payload.composition = Array.isArray(item.composition) ? item.composition : [];
    }
    emit("add", payload);
    closePicker();
}

function confirmSize() {
    const item = sizePickItem.value;
    if (!item) {
        return;
    }
    const size = sizeOptions.value.find((row) => String(row.code) === sizeCode.value);
    if (!size) {
        return;
    }
    emit("add", {
        kind: "product",
        id: Number(item.id),
        product_id: Number(item.id),
        name: `${item.name} · ${size.label}`,
        size_code: String(size.code),
        size_label: String(size.label),
        price_rubles: size.price_rubles ?? null,
        price_kopecks: size.price_kopecks ?? null,
    });
    closePicker();
}

/**
 * @param {MouseEvent} event
 */
function onDocumentClick(event) {
    if (!pickerOpen.value || !rootEl.value) {
        return;
    }
    const target = event.target;
    if (target instanceof Node && !rootEl.value.contains(target)) {
        closePicker();
    }
}

watch(
    () => props.disabled,
    (value) => {
        if (value) {
            closePicker();
        }
    },
);

onMounted(() => {
    document.addEventListener("click", onDocumentClick);
});

onBeforeUnmount(() => {
    document.removeEventListener("click", onDocumentClick);
});
</script>

<template>
    <div ref="rootEl" class="relative">
        <UiButton
            class="!h-11 !bg-white/10 !text-bo-fg"
            :disabled="disabled"
            @click.stop="openPicker"
        >
            Добавить товар
        </UiButton>

        <div
            v-if="pickerOpen"
            class="absolute left-0 right-0 z-30 mt-2 border border-bo-border bg-bo-elevated shadow-bo-lg"
            @click.stop
        >
            <div class="border-b border-bo-border p-3">
                <UiInput
                    v-model="query"
                    type="search"
                    placeholder="Поиск: название, состав, техкарта"
                />
            </div>

            <div v-if="sizePickItem" class="space-y-3 border-b border-bo-border p-3">
                <button
                    type="button"
                    class="text-sm text-bo-muted hover:text-bo-fg"
                    @click="sizePickItem = null"
                >
                    ← {{ sizePickItem.name }}
                </button>
                <p class="text-xs uppercase tracking-wide text-bo-muted">Выбери размер</p>
                <div class="flex flex-wrap gap-2">
                    <button
                        v-for="size in sizeOptions"
                        :key="size.code"
                        type="button"
                        class="border px-3 py-2 text-sm"
                        :class="
                            sizeCode === size.code
                                ? 'border-bo-accent bg-bo-accent/15 text-bo-fg'
                                : 'border-bo-border text-bo-muted'
                        "
                        @click="sizeCode = size.code"
                    >
                        {{ size.label }} · {{ size.price_rubles }} ₽
                    </button>
                </div>
                <UiButton :disabled="!sizeCode" @click="confirmSize">Добавить</UiButton>
            </div>

            <template v-else>
                <p v-if="loading" class="px-3 py-4 text-sm text-bo-muted">Загрузка меню…</p>
                <p v-else-if="dropdownHits.length === 0" class="px-3 py-4 text-sm text-bo-muted">
                    Ничего не найдено
                </p>
                <ul v-else class="max-h-64 overflow-y-auto">
                    <li v-for="item in dropdownHits" :key="item.key || `${item.kind}:${item.id}`">
                        <BranchMenuProductTile :item="item" dense @open="openItem" />
                    </li>
                </ul>
            </template>
        </div>
    </div>
</template>
