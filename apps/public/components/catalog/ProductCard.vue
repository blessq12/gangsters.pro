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
    compact: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits(["imageClick"]);

const d = useAppDesign().components.catalog.cards.desktop;
const cs = useAppDesign().components.catalog.cards.shared;

const { primaryThumb, imageSrcset, imageObjectPosition } = useCatalogCardView(
    computed(() => props.product),
);

const imageSizes = "(max-width: 640px) 100vw, (max-width: 1024px) 50vw, 33vw";

const imageStyle = computed(() => ({
    objectPosition: imageObjectPosition.value || "50% 50%",
}));

const uiStore = useUiStore();
const { qtyInCart, isFav, addToCart, incrementCart, decrementCart, toggleFavorite } =
    useProductActions(computed(() => props.product));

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
    <article :class="d.article">
        <div :class="d.mediaWrap">
            <img
                v-if="primaryThumb"
                :src="primaryThumb"
                :srcset="imageSrcset || undefined"
                :sizes="imageSrcset ? imageSizes : undefined"
                alt=""
                :class="d.img"
                :style="imageStyle"
                loading="lazy"
                decoding="async"
                fetchpriority="low"
            />
            <div v-else :class="d.placeholder">
                {{ cs.noPhotoText }}
            </div>

            <div :class="d.gradient" />

            <CatalogCardBadges :product="product" variant="desktop" />

            <div
                :class="d.imageHit"
                aria-label="Открыть карточку товара"
                @click.stop="emit('imageClick', product)"
            />

            <div :class="d.mediaFooterGradient" aria-hidden="true" />

            <div :class="d.mediaFooterStack">
                <div :class="d.titleRow">
                    <div :class="d.titleText">
                        <h3 :class="d.titleUnderPhoto">
                            {{ product.name }}
                        </h3>
                    </div>
                    <button
                        type="button"
                        :class="[d.favBtn, isFav ? d.favBtnActive : '']"
                        aria-label="Избранное"
                        @click.stop="toggleFavorite"
                    >
                        <i :class="['mdi', isFav ? 'mdi-heart' : 'mdi-heart-outline']" />
                    </button>
                </div>

                <CatalogCardCommerce
                    :price="product.fromPrice ?? product.price"
                    :old-price="product.hasSizeGrid ? null : product.oldPrice"
                    :price-prefix="product.hasSizeGrid ? 'от\u00a0' : ''"
                    :qty-in-cart="qtyInCart"
                    variant="desktop"
                    :compact="compact"
                    @add-to-cart="handleAddToCart"
                    @increment="handleIncrement"
                    @decrement="handleDecrement"
                />
            </div>
        </div>
    </article>
</template>

<style scoped></style>
