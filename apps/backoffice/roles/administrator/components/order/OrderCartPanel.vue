<script setup>
import { computed, ref } from "vue";
import OrderMenuDropdown from "../../../../shell/components/menu/OrderMenuDropdown.vue";

const props = defineProps({
    /**
     * @type {Array<{
     *   key: string,
     *   id: number,
     *   kind: string,
     *   name: string,
     *   quantity: number,
     *   size_code?: string|null,
     *   size_label?: string|null,
     *   composition?: Array<{ product_id: number, name?: string, quantity: number, size_code?: string|null, size_label?: string|null }>,
     * }>}
     */
    cart: { type: Array, default: () => [] },
    /** Сформированные бесплатные линии (quote / view). */
    freeComplementLines: { type: Array, default: () => [] },
    giftLines: { type: Array, default: () => [] },
    /** Пул комплектных из quote.benefits.complements */
    complementOffers: {
        type: Array,
        default: () => [],
    },
    /** productId → выбранное qty free (пустое хранилище = авто max на quote) */
    complementSelections: {
        type: Object,
        default: () => ({}),
    },
    complementEntitled: { type: Number, default: 0 },
    /** Категории меню филиала */
    categories: { type: Array, default: () => [] },
    /** Плоский список меню (fallback) */
    menuItems: {
        type: Array,
        default: () => [],
    },
    menuLoading: { type: Boolean, default: false },
    readonly: { type: Boolean, default: false },
    emptyText: { type: String, default: "Добавь позиции в заказ." },
});

const emit = defineEmits(["change-qty", "remove", "add", "change-complement-qty"]);

/** Ключи раскрытых наборов (свёрнуты по умолчанию). */
const expandedSetKeys = ref(/** @type {Record<string, boolean>} */ ({}));

const entitled = computed(() => Math.max(0, Number(props.complementEntitled) || 0));

/**
 * @param {{ key: string, kind?: string, id?: number, composition?: unknown }} line
 */
function compositionOf(line) {
    if (Array.isArray(line?.composition) && line.composition.length > 0) {
        return line.composition;
    }
    if (String(line?.kind) !== "set") {
        return [];
    }
    const fromMenu = (props.menuItems || []).find(
        (item) => String(item?.kind) === "set" && Number(item?.id) === Number(line.id),
    );
    return Array.isArray(fromMenu?.composition) ? fromMenu.composition : [];
}

/**
 * @param {string} key
 */
function isSetExpanded(key) {
    return expandedSetKeys.value[key] === true;
}

/**
 * @param {string} key
 */
function toggleSetExpanded(key) {
    expandedSetKeys.value = {
        ...expandedSetKeys.value,
        [key]: !isSetExpanded(key),
    };
}

/**
 * @param {{ name?: string, size_label?: string|null, quantity?: number }} part
 */
function compositionPartLabel(part) {
    const name = String(part?.name || "").trim() || "Позиция";
    const size = String(part?.size_label || "").trim();
    const qty = Math.max(1, Number(part?.quantity) || 1);
    const title = size ? `${name} · ${size}` : name;
    return `${title} · ×${qty}`;
}

const selectionsEmpty = computed(
    () => Object.keys(props.complementSelections || {}).length === 0,
);

/**
 * Free qty: явный selection, иначе авто entitled, иначе qty из quote-линий.
 * @param {number} productId
 */
function freeQtyFor(productId) {
    const id = Number(productId);
    if (Object.prototype.hasOwnProperty.call(props.complementSelections || {}, id)) {
        return Math.max(0, Number(props.complementSelections[id]) || 0);
    }
    if (Object.prototype.hasOwnProperty.call(props.complementSelections || {}, String(id))) {
        return Math.max(0, Number(props.complementSelections[String(id)]) || 0);
    }
    if (selectionsEmpty.value && entitled.value > 0) {
        return entitled.value;
    }
    const formed = (props.freeComplementLines || []).find(
        (line) => Number(line.product_id) === id,
    );
    return Math.max(0, Number(formed?.quantity) || 0);
}

/**
 * Платные линии того же SKU в user-корзине.
 * @param {number} productId
 */
function paidQtyFor(productId) {
    const id = Number(productId);
    return (props.cart || [])
        .filter((line) => Number(line.id) === id && line.kind !== "set")
        .reduce((sum, line) => sum + Math.max(0, Number(line.quantity) || 0), 0);
}

const complementRows = computed(() => {
    const offers = Array.isArray(props.complementOffers) ? props.complementOffers : [];
    if (offers.length === 0 && entitled.value <= 0) {
        return [];
    }
    if (offers.length > 0) {
        return offers.map((row) => {
            const id = Number(row.product_id ?? row.id) || 0;
            const freeQty = freeQtyFor(id);
            const paidQty = paidQtyFor(id);
            return {
                product_id: id,
                name: String(row.name || `Товар #${id}`),
                freeQty,
                paidQty,
                quantity: freeQty + paidQty,
            };
        });
    }
    return (props.freeComplementLines || []).map((line) => {
        const id = Number(line.product_id) || 0;
        const freeQty = Math.max(0, Number(line.quantity) || 0);
        const paidQty = paidQtyFor(id);
        return {
            product_id: id,
            name: String(line.product_name || line.name || ""),
            freeQty,
            paidQty,
            quantity: freeQty + paidQty,
        };
    });
});

const showComplementBlock = computed(
    () => entitled.value > 0 || complementRows.value.some((row) => row.quantity > 0),
);

/**
 * @param {{ name?: string, size_label?: string|null }} line
 */
function lineTitle(line) {
    const name = String(line?.name || "").trim();
    const label = String(line?.size_label || "").trim();
    if (!label) {
        return name;
    }
    if (name.includes(` · ${label}`)) {
        return name;
    }
    return name !== "" ? `${name} · ${label}` : label;
}

/**
 * @param {{ freeQty: number, paidQty: number, product_id: number, name: string }} row
 */
function canIncrementComplement(row) {
    if (props.readonly) {
        return false;
    }
    if (row.freeQty < entitled.value) {
        return true;
    }
    return true; // сверх entitled → paid
}

/**
 * @param {{ freeQty: number, paidQty: number, product_id: number, name: string }} row
 */
function canDecrementComplement(row) {
    return !props.readonly && (row.freeQty > 0 || row.paidQty > 0);
}

/**
 * + : сначала free до entitled, потом paid add.
 * @param {{ freeQty: number, paidQty: number, product_id: number, name: string }} row
 */
function onComplementIncrement(row) {
    if (row.freeQty < entitled.value) {
        emit("change-complement-qty", row.product_id, row.freeQty + 1);
        return;
    }
    emit("add", {
        kind: "product",
        id: row.product_id,
        product_id: row.product_id,
        name: row.name,
        size_code: null,
        size_label: null,
    });
}

/**
 * − : сначала paid, потом free.
 * @param {{ freeQty: number, paidQty: number, product_id: number, name: string }} row
 */
function onComplementDecrement(row) {
    if (row.paidQty > 0) {
        const paidLine = (props.cart || []).find(
            (line) => Number(line.id) === Number(row.product_id) && line.kind !== "set",
        );
        if (paidLine) {
            emit("change-qty", paidLine.key, -1);
        }
        return;
    }
    if (row.freeQty > 0) {
        emit("change-complement-qty", row.product_id, row.freeQty - 1);
    }
}
</script>

<template>
    <div class="space-y-3">
        <OrderMenuDropdown
            v-if="!readonly"
            :categories="categories"
            :menu-items="menuItems"
            :loading="menuLoading"
            :disabled="readonly"
            @add="$emit('add', $event)"
        />

        <p
            v-if="cart.length === 0 && !showComplementBlock && giftLines.length === 0"
            class="text-sm text-bo-muted"
        >
            {{ emptyText }}
        </p>
        <div v-else class="max-h-[36rem] space-y-2 overflow-y-auto">
            <div
                v-for="line in cart"
                :key="line.key"
                class="border border-bo-border bg-bo-field"
            >
                <div class="flex items-center justify-between gap-2 px-3 py-2">
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <button
                                v-if="line.kind === 'set' && compositionOf(line).length > 0"
                                type="button"
                                class="inline-flex h-6 w-6 shrink-0 items-center justify-center border border-bo-border text-bo-muted"
                                :aria-expanded="isSetExpanded(line.key)"
                                :aria-label="isSetExpanded(line.key) ? 'Свернуть состав' : 'Развернуть состав'"
                                @click="toggleSetExpanded(line.key)"
                            >
                                <span
                                    class="text-xs leading-none transition-transform"
                                    :class="isSetExpanded(line.key) ? 'rotate-90' : ''"
                                >▸</span>
                            </button>
                            <div class="truncate text-sm text-bo-fg">
                                {{ lineTitle(line) }}
                            </div>
                            <span
                                v-if="line.kind === 'set'"
                                class="shrink-0 border border-amber-500/40 bg-amber-500/12 px-1.5 py-0.5 text-[10px] font-medium uppercase tracking-wide text-amber-300"
                            >
                                Набор
                            </span>
                        </div>
                        <div class="text-xs text-bo-muted">
                            <template v-if="line.size_label">Размер: {{ line.size_label }} · </template>
                            {{ line.kind === "set" ? "коммерческая позиция" : "Товар" }}
                        </div>
                    </div>
                    <div v-if="!readonly" class="flex shrink-0 items-center gap-1">
                        <button
                            type="button"
                            class="h-8 w-8 border border-bo-border text-bo-fg"
                            @click="$emit('change-qty', line.key, -1)"
                        >
                            −
                        </button>
                        <span class="w-6 text-center text-sm">{{ line.quantity }}</span>
                        <button
                            type="button"
                            class="h-8 w-8 border border-bo-border text-bo-fg"
                            @click="$emit('change-qty', line.key, 1)"
                        >
                            +
                        </button>
                        <button
                            type="button"
                            class="ml-1 h-8 px-2 text-xs text-bo-muted"
                            @click="$emit('remove', line.key)"
                        >
                            ×
                        </button>
                    </div>
                    <span v-else class="shrink-0 text-sm text-bo-fg">× {{ line.quantity }}</span>
                </div>
                <ul
                    v-if="line.kind === 'set' && isSetExpanded(line.key) && compositionOf(line).length > 0"
                    class="space-y-1 border-t border-bo-border px-3 py-2"
                >
                    <li
                        v-for="(part, idx) in compositionOf(line)"
                        :key="`${line.key}-part-${part.product_id}-${idx}`"
                        class="truncate text-xs text-bo-muted"
                    >
                        {{ compositionPartLabel(part) }}
                    </li>
                </ul>
            </div>

            <template v-if="showComplementBlock">
                <p class="pt-1 text-[11px] font-medium uppercase tracking-wide text-bo-muted">
                    Комплект
                    <span v-if="entitled > 0" class="normal-case tracking-normal">
                        · до {{ entitled }} бесплатно на товар
                    </span>
                </p>
                <div
                    v-for="row in complementRows"
                    :key="`free-c-${row.product_id}`"
                    class="flex items-center justify-between gap-2 border border-dashed border-bo-border bg-white/[0.02] px-3 py-2"
                >
                    <div class="min-w-0">
                        <div class="truncate text-sm text-bo-fg">
                            {{ row.name }}
                        </div>
                        <div class="text-xs text-bo-muted">
                            <template v-if="row.freeQty > 0">бесплатно × {{ row.freeQty }}</template>
                            <template v-if="row.freeQty > 0 && row.paidQty > 0"> · </template>
                            <template v-if="row.paidQty > 0">платно × {{ row.paidQty }}</template>
                            <template v-if="row.quantity === 0">0 ₽</template>
                        </div>
                    </div>
                    <div
                        v-if="!readonly && (entitled > 0 || row.quantity > 0)"
                        class="flex shrink-0 items-center gap-1"
                    >
                        <button
                            type="button"
                            class="h-8 w-8 border border-bo-border text-bo-fg"
                            :disabled="!canDecrementComplement(row)"
                            @click="onComplementDecrement(row)"
                        >
                            −
                        </button>
                        <span class="w-6 text-center text-sm">{{ row.quantity }}</span>
                        <button
                            type="button"
                            class="h-8 w-8 border border-bo-border text-bo-fg"
                            :disabled="!canIncrementComplement(row)"
                            @click="onComplementIncrement(row)"
                        >
                            +
                        </button>
                    </div>
                    <span v-else class="shrink-0 text-sm text-bo-muted">
                        × {{ row.quantity }} · 0 ₽
                    </span>
                </div>
            </template>

            <template v-if="giftLines.length > 0">
                <p class="pt-1 text-[11px] font-medium uppercase tracking-wide text-bo-muted">
                    Подарок
                </p>
                <div
                    v-for="(line, idx) in giftLines"
                    :key="`gift-${line.product_id}-${idx}`"
                    class="flex items-center justify-between gap-2 border border-dashed border-bo-border bg-white/[0.02] px-3 py-2"
                >
                    <div class="truncate text-sm text-bo-fg">
                        {{ line.product_name || line.name }} × {{ line.quantity }}
                    </div>
                    <span class="shrink-0 text-sm text-bo-muted">0 ₽</span>
                </div>
            </template>
        </div>
    </div>
</template>
