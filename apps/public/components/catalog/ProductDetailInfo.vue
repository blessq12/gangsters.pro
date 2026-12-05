<script setup>
import { computed } from "vue";
import { useCatalogItemDisplay } from "../../modules/catalog/application/models";
import { formatMoneyRublesRu } from "../../platform/moneyFormat";
import { useAppDesign } from "../../design/useAppDesign";

const props = defineProps({
    product: {
        type: Object,
        default: null,
    },
    qtyInCart: {
        type: Number,
        default: 0,
    },
    selectedSizeCode: {
        type: String,
        default: null,
    },
    canAdd: {
        type: Boolean,
        default: true,
    },
});

const emit = defineEmits(["add-to-cart", "increment", "decrement", "update:selectedSizeCode"]);

const di = useAppDesign().components.catalog.modal.detailInfo;

const { description } = useCatalogItemDisplay(computed(() => props.product));

const sizes = computed(() =>
    Array.isArray(props.product?.sizes) ? props.product.sizes.filter(Boolean) : [],
);
const hasSizeGrid = computed(() => sizes.value.length > 0);

const selectedSize = computed(() => {
    if (!hasSizeGrid.value) {
        return null;
    }
    const code = String(props.selectedSizeCode || "").trim();
    return sizes.value.find((size) => size.code === code) ?? null;
});

const displayPrice = computed(() => {
    if (selectedSize.value) {
        return Number(selectedSize.value.price) || 0;
    }
    if (hasSizeGrid.value) {
        return Number(props.product?.fromPrice ?? props.product?.price) || 0;
    }
    return Number(props.product?.price) || 0;
});

const pricePrefix = computed(() =>
    hasSizeGrid.value && !selectedSize.value ? "от\u00a0" : "",
);

const formattedOldPrice = computed(() => {
    if (hasSizeGrid.value) {
        return null;
    }
    const current = Number(props.product?.price) || 0;
    const previous = Number(props.product?.oldPrice);
    if (!Number.isFinite(previous) || previous <= 0 || previous <= current) {
        return null;
    }
    return `${formatMoneyRublesRu(previous)}\u00a0₽`;
});

function selectSize(code) {
    emit("update:selectedSizeCode", code);
}

function sizeMeta(size) {
    const parts = [];
    if (size.amount != null && size.unit) {
        parts.push(`${size.amount}\u00a0${size.unit}`);
    } else if (size.unit) {
        parts.push(size.unit);
    }
    parts.push(`${formatMoneyRublesRu(size.price)}\u00a0₽`);
    return parts.join(" · ");
}

function handleAddToCart() {
    if (!props.canAdd) {
        return;
    }
    emit("add-to-cart");
}

function handlePriceClick() {
    if (!props.canAdd && props.qtyInCart === 0) {
        return;
    }
    if (props.qtyInCart === 0) {
        handleAddToCart();
        return;
    }
    emit("increment");
}

function handleIncrement() {
    emit("increment");
}

function handleDecrement() {
    emit("decrement");
}
</script>

<template>
    <div v-if="product" :class="di.card">
        <div v-if="description" :class="di.titleCol">
            <p :class="di.description">
                {{ description }}
            </p>
        </div>

        <div v-if="hasSizeGrid" :class="di.sizeChipsRow" role="listbox" aria-label="Размер порции">
            <button
                v-for="size in sizes"
                :key="size.code"
                type="button"
                role="option"
                :aria-selected="selectedSize?.code === size.code ? 'true' : 'false'"
                :class="[
                    di.sizeChip,
                    selectedSize?.code === size.code ? di.sizeChipActive : '',
                ]"
                @click.stop="selectSize(size.code)"
            >
                <span :class="di.sizeChipLabel">{{ size.label }}</span>
                <span
                    :class="[
                        di.sizeChipMeta,
                        selectedSize?.code === size.code ? di.sizeChipMetaActive : '',
                    ]"
                >
                    {{ sizeMeta(size) }}
                </span>
            </button>
        </div>

        <div :class="di.controlsRow">
            <div :class="di.actionIsland">
                <div v-if="displayPrice != null" :class="di.priceHeaderChip">
                    <span v-if="formattedOldPrice" :class="di.oldPriceHeader">
                        {{ formattedOldPrice }}
                    </span>
                    <button
                        type="button"
                        :class="di.priceHeaderBtn"
                        :disabled="!canAdd && qtyInCart === 0"
                        :aria-label="
                            qtyInCart === 0 ? 'Добавить в корзину' : 'Увеличить количество'
                        "
                        @click.stop="handlePriceClick"
                    >
                        {{ pricePrefix }}{{ formatMoneyRublesRu(displayPrice) }}&nbsp;₽
                    </button>
                </div>

                <div :class="di.cartIconOuter">
                    <button
                        v-if="qtyInCart === 0"
                        type="button"
                        :class="di.cartAddIconBtn"
                        :disabled="!canAdd"
                        aria-label="Добавить в корзину"
                        @click.stop="handleAddToCart"
                    >
                        В корзину
                    </button>
                    <div v-else :class="di.qtyCluster">
                        <button
                            type="button"
                            :class="di.qtyMiniBtn"
                            aria-label="Уменьшить количество"
                            @click.stop="handleDecrement"
                        >
                            –
                        </button>
                        <span :class="di.qtyNum">
                            {{ qtyInCart }}
                        </span>
                        <button
                            type="button"
                            :class="di.qtyMiniBtn"
                            aria-label="Увеличить количество"
                            @click.stop="handleIncrement"
                        >
                            +
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
