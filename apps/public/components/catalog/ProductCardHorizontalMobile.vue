<script setup>
import { computed } from "vue";
import { useCatalogCardView } from "../../modules/catalog/application/models";
import { useProductActions } from "../../modules/catalog/application/models";
import { useAppDesign } from "../../design/useAppDesign";
import { useUiStore } from "../../modules/shell/store/uiStore";

const props = defineProps({
    product: {
        type: Object,
        required: true,
    },
});

const emit = defineEmits(["imageClick"]);

const h = useAppDesign().components.catalog.cards.horizontalMobile;
const cs = useAppDesign().components.catalog.cards.shared;

const { primaryThumb, imageSrcset, imageObjectPosition } = useCatalogCardView(
    computed(() => props.product),
);

const imageSizes = "(max-width: 640px) 40vw, 240px";

const imageStyle = computed(() => ({
    objectPosition: imageObjectPosition.value || "50% 50%",
}));

const uiStore = useUiStore();
const { qtyInCart, isFav, addToCart, incrementCart, decrementCart, toggleFavorite } =
    useProductActions(computed(() => props.product));

const displayWeight = computed(() => {
    const grams = Number(props.product?.weight);
    if (!Number.isFinite(grams) || grams <= 0) return null;
    return Math.round(grams);
});

function openSizePicker() {
    uiStore.openSizePicker({ product: props.product });
}

function handleAddToCart() {
    if (props.product?.hasSizeGrid) {
        openSizePicker();
        return;
    }
    addToCart(1);
}

function handleIncrement() {
    if (props.product?.hasSizeGrid) {
        openSizePicker();
        return;
    }
    incrementCart();
}

function handleDecrement() {
    if (props.product?.hasSizeGrid) {
        openSizePicker();
        return;
    }
    decrementCart();
}
</script>

<template>
    <article :class="h.article">
        <div :class="h.thumbCol" @click.stop="emit('imageClick', product)">
            <img
                v-if="primaryThumb"
                :src="primaryThumb"
                :srcset="imageSrcset || undefined"
                :sizes="imageSrcset ? imageSizes : undefined"
                alt=""
                :class="h.thumbImg"
                :style="imageStyle"
                loading="lazy"
                decoding="async"
                fetchpriority="low"
            />
            <div v-else :class="h.thumbPlaceholder">
                {{ cs.noPhotoText }}
            </div>
            <div :class="h.thumbGradient" />
        </div>

        <div :class="h.body">
            <div :class="h.titleRow">
                <p :class="h.title" :title="product.name">
                    {{ product.name }}
                </p>
                <span v-if="displayWeight != null" :class="h.weightInline">
                    {{ displayWeight }}&nbsp;г
                </span>
            </div>

            <div :class="h.actionsBar">
                <button
                    type="button"
                    :class="[h.favBtn, isFav ? h.favBtnActive : '']"
                    aria-label="Избранное"
                    @click.stop="toggleFavorite"
                >
                    <i :class="[h.favIcon, isFav ? 'mdi-heart' : 'mdi-heart-outline']" />
                </button>

                <CatalogCardCommerce
                    :price="product.fromPrice ?? product.price"
                    :old-price="product.hasSizeGrid ? null : product.oldPrice"
                    :price-prefix="product.hasSizeGrid ? 'от\u00a0' : ''"
                    :qty-in-cart="qtyInCart"
                    variant="horizontal"
                    @add-to-cart="handleAddToCart"
                    @increment="handleIncrement"
                    @decrement="handleDecrement"
                />
            </div>
        </div>
    </article>
</template>

<style scoped></style>
