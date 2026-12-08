<script setup>
import { storeToRefs } from "pinia";
import { computed } from "vue";
import { useAppDesign } from "../../design/useAppDesign";
import { useCatalogStore } from "../../modules/catalog/store";
import { useCheckoutFlowContext } from "../../modules/checkout/application/flowContext";
import { CHECKOUT_NAV_LABELS } from "../../modules/checkout/application/session";
import {
    CHECKOUT_PERSONS_MAX,
    CHECKOUT_PERSONS_MIN,
} from "../../modules/checkout/domain/checkoutServerMappers";
import { resolveCartLineImageUrl } from "../../modules/checkout/domain/cartLineImage.js";
import { useCheckoutStore } from "../../modules/checkout/store";
import { useUiStore } from "../../modules/shell/store/uiStore";
import CheckoutComplementOffers from "./CheckoutComplementOffers.vue";
import CheckoutSection from "./CheckoutSection.vue";
import CheckoutStepFrame from "./CheckoutStepFrame.vue";
import CheckoutStepNav from "./CheckoutStepNav.vue";

const chk = useAppDesign().components.checkout;
const c = chk.cart;

const { checkoutState, handleStartCheckout, setDeliveryPersons } = useCheckoutFlowContext();

const catalogStore = useCatalogStore();
const cartStore = useCheckoutStore();
const uiStore = useUiStore();
const { userItems: userCartItems } = storeToRefs(cartStore);
const { complementProducts, accompanyingCategories } = storeToRefs(catalogStore);

const { formatPrice } = checkoutState;

const complementProductIds = computed(() => {
    const ids = new Set();
    for (const product of complementProducts.value || []) {
        if (product?.id != null) {
            ids.add(Number(product.id));
        }
    }
    return ids;
});

/** Основные блюда меню (без комплектных). */
const menuFoodItems = computed(() =>
    (userCartItems.value || []).filter(
        (item) => !complementProductIds.value.has(Number(item.productId)),
    ),
);

/** Комплектные, добавленные как платные ordinary-линии. */
const paidComplementItems = computed(() =>
    (userCartItems.value || []).filter((item) =>
        complementProductIds.value.has(Number(item.productId)),
    ),
);

/** Все платные линии корзины: блюда + докупленные комплектные. */
const displayCartItems = computed(() => [...menuFoodItems.value, ...paidComplementItems.value]);

const isCartEmpty = computed(() => (userCartItems.value || []).length === 0);
const hasMenuFood = computed(() => menuFoodItems.value.length > 0);
const canStartCheckout = computed(() => hasMenuFood.value);

const catalogImageSource = computed(() => ({
    flatProducts: catalogStore.flatProducts,
    accompanyingCategories: accompanyingCategories.value,
    complementProducts: complementProducts.value,
}));

function lineImageUrl(item) {
    return resolveCartLineImageUrl(item, catalogImageSource.value);
}

function lineSizeCode(item) {
    const code = String(item?.payload?.size_code ?? "").trim();
    return code !== "" ? code : null;
}

function lineSizeLabel(item) {
    const label = String(item?.payload?.size_label ?? lineSizeCode(item) ?? "").trim();
    return label !== "" ? label : null;
}

function catalogProductFor(item) {
    const id = Number(item?.productId);
    if (!Number.isFinite(id) || id < 1) {
        return null;
    }
    return catalogStore.flatProducts.find((entry) => Number(entry.id) === id) ?? null;
}

function canChangeSize(item) {
    const product = catalogProductFor(item);
    return Boolean(product?.hasSizeGrid) || lineSizeCode(item) != null;
}

function displayTitle(item) {
    const name = String(item?.productSnapshot?.name || "").trim();
    const label = lineSizeLabel(item);
    if (!label) {
        return name || `Товар #${item.productId}`;
    }
    if (name.includes(` · ${label}`)) {
        return name;
    }
    return name !== "" ? `${name} · ${label}` : `Товар #${item.productId} · ${label}`;
}

function decrementCart(item) {
    void cartStore.decrementCart(item.productId, lineSizeCode(item));
}

function incrementCart(item) {
    void cartStore.incrementCart(item.productId, lineSizeCode(item));
}

function openSizePicker(item) {
    const product = catalogProductFor(item);
    if (!product?.hasSizeGrid) {
        return;
    }
    uiStore.openSizePicker({
        product,
        preselectCode: lineSizeCode(item),
        replace: {
            productId: item.productId,
            sizeCode: lineSizeCode(item),
            qty: Math.max(1, Number(item.qty) || 1),
        },
    });
}

function unitPriceRub(item) {
    const kopecks = Number(item?.pricing?.finalUnitPriceKopecks);
    if (Number.isFinite(kopecks)) {
        return kopecks / 100;
    }
    return Number(item?.productSnapshot?.price) || 0;
}

const personsCount = computed(
    () => Number(cartStore.deliveryInfo.persons) || CHECKOUT_PERSONS_MIN,
);

const canDecrementPersons = computed(() => personsCount.value > CHECKOUT_PERSONS_MIN);

const canIncrementPersons = computed(() => personsCount.value < CHECKOUT_PERSONS_MAX);
</script>

<template>
    <CheckoutStepFrame group="cart">
        <div v-if="isCartEmpty" :class="c.emptyFill">
            <i :class="c.emptyFillIcon" aria-hidden="true" />
            <p :class="c.emptyFillText">Корзина пуста. Загляни в меню — и позиции появятся здесь.</p>
        </div>

        <CheckoutSection v-else-if="displayCartItems.length > 0" title="">
            <ul :class="c.userList">
                <li v-for="item in displayCartItems" :key="item.lineKey" :class="c.userLineItem">
                    <div :class="c.lineThumb" aria-hidden="true">
                        <img
                            v-if="lineImageUrl(item)"
                            :src="lineImageUrl(item)"
                            :alt="item.productSnapshot?.name || ''"
                            :class="c.lineThumbImg"
                            loading="lazy"
                        />
                        <span v-else :class="c.lineThumbPlaceholder">—</span>
                    </div>

                    <div class="min-w-0 flex-1">
                        <p :class="c.lineTitle">
                            {{ displayTitle(item) }}
                        </p>
                        <p v-if="lineSizeLabel(item)" :class="c.sizeLabelChip">
                            {{ lineSizeLabel(item) }}
                        </p>
                        <p :class="c.lineSub">{{ formatPrice(unitPriceRub(item)) }} ₽</p>
                    </div>

                    <div :class="c.lineActions">
                        <div :class="c.qtyBar">
                            <button
                                type="button"
                                :class="c.qtyBtn"
                                @click="decrementCart(item)"
                            >
                                –
                            </button>
                            <span :class="c.qtyLabel">
                                {{ item.qty }}
                            </span>
                            <button
                                type="button"
                                :class="c.qtyBtn"
                                @click="incrementCart(item)"
                            >
                                +
                            </button>
                        </div>

                        <button
                            v-if="canChangeSize(item)"
                            type="button"
                            :class="c.sizeChangeLink"
                            @click="openSizePicker(item)"
                        >
                            Размер
                        </button>
                    </div>
                </li>
            </ul>
        </CheckoutSection>

        <p v-else-if="!isCartEmpty" :class="chk.shared.introMuted">Добавь блюда из меню</p>

        <CheckoutComplementOffers />

        <div v-if="!isCartEmpty" :class="c.personsCompactRow">
            <span :class="c.personsCompactLabel">Персон</span>
            <div :class="c.personsCompactBar">
                <button
                    type="button"
                    :class="c.personsCompactBtn"
                    :disabled="!canDecrementPersons"
                    @click="setDeliveryPersons(personsCount - 1)"
                >
                    –
                </button>
                <span :class="c.personsCompactValue">
                    {{ personsCount }}
                </span>
                <button
                    type="button"
                    :class="c.personsCompactBtn"
                    :disabled="!canIncrementPersons"
                    @click="setDeliveryPersons(personsCount + 1)"
                >
                    +
                </button>
            </div>
        </div>

        <template v-if="canStartCheckout" #nav>
            <CheckoutStepNav
                :show-back="false"
                :primary-label="CHECKOUT_NAV_LABELS.cartPrimary"
                @primary="handleStartCheckout"
            />
        </template>
    </CheckoutStepFrame>
</template>
