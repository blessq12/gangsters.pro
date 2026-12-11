<script setup>
import { storeToRefs } from "pinia";
import { computed, ref } from "vue";
import { useAppDesign } from "../../design/useAppDesign";
import { findCatalogProductById } from "../../modules/catalog/domain/findCatalogProduct";
import { useCatalogStore } from "../../modules/catalog/store";
import { useCheckoutFlowContext } from "../../modules/checkout/application/flowContext";
import { CHECKOUT_NAV_LABELS } from "../../modules/checkout/application/session";
import {
    CHECKOUT_PERSONS_MAX,
    CHECKOUT_PERSONS_MIN,
} from "../../modules/checkout/domain/checkoutServerMappers";
import { useCheckoutStore } from "../../modules/checkout/store";
import ProductDetailModalBase from "../catalog/ProductDetailModalBase.vue";
import CheckoutComplementOffers from "./CheckoutComplementOffers.vue";
import CheckoutSection from "./CheckoutSection.vue";
import CheckoutStepFrame from "./CheckoutStepFrame.vue";
import CheckoutStepNav from "./CheckoutStepNav.vue";

const DESKTOP_MEDIA_QUERY = "(min-width: 768px)";

const chk = useAppDesign().components.checkout;
const c = chk.cart;

const { checkoutState, handleStartCheckout, setDeliveryPersons } =
    useCheckoutFlowContext();

const catalogStore = useCatalogStore();
const cartStore = useCheckoutStore();
const { userItems: userCartItems } = storeToRefs(cartStore);
const { complementProducts, accompanyingCategories } = storeToRefs(catalogStore);

const { formatPrice, checkoutIntent } = checkoutState;

const personsCount = computed(
    () => Number(checkoutIntent.deliveryInfo.persons) || CHECKOUT_PERSONS_MIN,
);

const canDecrementPersons = computed(
    () => personsCount.value > CHECKOUT_PERSONS_MIN,
);

const canIncrementPersons = computed(
    () => personsCount.value < CHECKOUT_PERSONS_MAX,
);

const showProductDetailModal = ref(false);
const detailProduct = ref(null);

const modalVariant = computed(() => {
    if (typeof window === "undefined") {
        return "mobile";
    }
    try {
        return window.matchMedia(DESKTOP_MEDIA_QUERY).matches
            ? "desktop"
            : "mobile";
    } catch {
        return "mobile";
    }
});

const catalogLookup = computed(() => ({
    flatProducts: catalogStore.flatProducts,
    accompanyingCategories: accompanyingCategories.value,
    complementProducts: complementProducts.value,
}));

const complementRelatedProductIds = computed(() => {
    const ids = new Set();
    for (const product of complementProducts.value || []) {
        if (product?.id != null) ids.add(Number(product.id));
        const twinId = Number(product?.paidTwinProductId);
        if (Number.isFinite(twinId) && twinId > 0) ids.add(twinId);
    }
    return ids;
});

/** Комплектные и их платные близнецы — только в блоке комплекта. */
const menuUserCartItems = computed(() =>
    (userCartItems.value || []).filter(
        (item) => !complementRelatedProductIds.value.has(Number(item.productId)),
    ),
);

const isCartEmpty = computed(() => (userCartItems.value || []).length === 0);
const hasUserLines = computed(() => menuUserCartItems.value.length > 0);
const canStartCheckout = computed(() => (userCartItems.value || []).length > 0);

function catalogProductForLine(item) {
    return findCatalogProductById(catalogLookup.value, item?.productId);
}

function thumbUrl(item) {
    const product = catalogProductForLine(item);
    const fromImages = Array.isArray(product?.images) ? product.images[0] : null;
    const raw = fromImages ?? product?.imageUrl ?? product?.image_url ?? null;
    if (raw == null) return null;
    const url = String(raw).trim();
    return url !== "" ? url : null;
}

function openProductDetail(item) {
    const product = catalogProductForLine(item);
    if (!product) return;
    detailProduct.value = product;
    showProductDetailModal.value = true;
}

function onDetailModalUpdate(open) {
    showProductDetailModal.value = open;
    if (!open) {
        detailProduct.value = null;
    }
}

function decrementCart(productId) {
    void cartStore.decrementCart(productId);
}

function incrementCart(productId) {
    void cartStore.incrementCart(productId);
}

function unitPriceRub(item) {
    const kopecks = Number(item?.pricing?.finalUnitPriceKopecks);
    if (Number.isFinite(kopecks)) return kopecks / 100;
    return Number(item?.productSnapshot?.price) || 0;
}
</script>

<template>
    <CheckoutStepFrame group="cart">
        <div v-if="isCartEmpty" :class="c.emptyState">Корзина пуста</div>

        <CheckoutSection v-else-if="hasUserLines" title="">
            <ul :class="c.userList">
                <li
                    v-for="item in menuUserCartItems"
                    :key="item.lineKey"
                    :class="c.userLineItem"
                >
                    <button
                        type="button"
                        :class="c.lineOpenHit"
                        :aria-label="`Открыть ${item.productSnapshot?.name || 'товар'}`"
                        @click="openProductDetail(item)"
                    >
                        <img
                            v-if="thumbUrl(item)"
                            :src="thumbUrl(item)"
                            alt=""
                            :class="c.lineThumb"
                            loading="lazy"
                        >
                        <div
                            v-else
                            :class="c.lineThumbPlaceholder"
                            aria-hidden="true"
                        >
                            —
                        </div>

                        <div :class="c.lineTextCol">
                            <p :class="c.lineTitle">
                                {{
                                    item.productSnapshot?.name ||
                                    `Товар #${item.productId}`
                                }}
                            </p>
                            <p :class="c.lineSub">
                                {{ formatPrice(unitPriceRub(item)) }} ₽
                            </p>
                        </div>
                    </button>

                    <div :class="c.lineQtySlot">
                        <div :class="c.qtyBar">
                            <button
                                type="button"
                                :class="c.qtyBtn"
                                @click="decrementCart(item.productId)"
                            >
                                –
                            </button>
                            <span :class="c.qtyLabel">
                                {{ item.qty }}
                            </span>
                            <button
                                type="button"
                                :class="c.qtyBtn"
                                @click="incrementCart(item.productId)"
                            >
                                +
                            </button>
                        </div>
                    </div>
                </li>
            </ul>
        </CheckoutSection>

        <p v-else-if="!isCartEmpty" :class="chk.shared.introMuted">
            Добавь блюда из меню
        </p>

        <CheckoutComplementOffers />

        <CheckoutSection
            v-if="!isCartEmpty"
            title="Количество персон"
        >
            <div :class="c.personsQtyBar">
                <button
                    type="button"
                    :class="c.qtyBtn"
                    :disabled="!canDecrementPersons"
                    @click="setDeliveryPersons(personsCount - 1)"
                >
                    –
                </button>
                <span :class="c.personsQtyLabel">
                    {{ personsCount }}
                </span>
                <button
                    type="button"
                    :class="c.qtyBtn"
                    :disabled="!canIncrementPersons"
                    @click="setDeliveryPersons(personsCount + 1)"
                >
                    +
                </button>
            </div>
        </CheckoutSection>

        <template v-if="canStartCheckout" #nav>
            <CheckoutStepNav
                :show-back="false"
                :primary-label="CHECKOUT_NAV_LABELS.cartPrimary"
                @primary="handleStartCheckout"
            />
        </template>
    </CheckoutStepFrame>

    <ProductDetailModalBase
        :model-value="showProductDetailModal"
        :product="detailProduct"
        :variant="modalVariant"
        @update:model-value="onDetailModalUpdate"
    />
</template>
