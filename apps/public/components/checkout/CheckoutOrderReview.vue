<script setup>
import { computed, unref } from "vue";
import { storeToRefs } from "pinia";
import { useAppDesign } from "../../design/useAppDesign";
import { useCatalogStore } from "../../modules/catalog/store";
import { useCheckoutFlowContext } from "../../modules/checkout/application/flowContext";
import { useSelectedGiftSummary } from "../../modules/checkout/application/preview";
import {
    isComplementCartLine,
    isGiftCartLine,
    wizardNonComplementSystemItems,
} from "../../modules/checkout/domain/normalizeCheckoutCart";

const cf = useAppDesign().components.checkout.confirm;
const s = useAppDesign().components.checkout.shared;

const { checkoutState } = useCheckoutFlowContext();
const { userCartItems, systemCartItems, formatPrice } = checkoutState;
const catalogStore = useCatalogStore();
const { complementProducts } = storeToRefs(catalogStore);

const selectedGiftSummary = useSelectedGiftSummary();

const complementProductIds = computed(() => {
    const ids = new Set();
    for (const product of complementProducts.value || []) {
        if (product?.id != null) {
            ids.add(Number(product.id));
        }
    }
    return ids;
});

const allUserLines = computed(() => unref(userCartItems) ?? []);
const systemLines = computed(() => unref(systemCartItems) ?? []);

/** Основные блюда меню (без платных комплектных). */
const menuLines = computed(() =>
    allUserLines.value.filter((item) => !complementProductIds.value.has(Number(item.productId))),
);

/** Платные комплектные в user-линиях — quieter. */
const paidComplementUserLines = computed(() =>
    allUserLines.value.filter((item) => complementProductIds.value.has(Number(item.productId))),
);

const complementLines = computed(() =>
    systemLines.value.filter((item) => isComplementCartLine(item)),
);

const giftLines = computed(() => systemLines.value.filter((item) => isGiftCartLine(item)));

const giftLineForOrder = computed(() => {
    if (giftLines.value.length > 0) {
        return giftLines.value.map((item) => ({
            key: item.lineKey,
            name: item.productSnapshot?.name || `Товар #${item.productId}`,
            qty: item.qty,
        }));
    }

    const summary = selectedGiftSummary.value;
    if (!summary) {
        return [];
    }

    return [
        {
            key: `gift:${summary.productId}`,
            name: summary.name,
            qty: summary.qty,
        },
    ];
});

const hasGiftInSummary = computed(() => giftLineForOrder.value.length > 0);

const autoLines = computed(() => wizardNonComplementSystemItems(systemLines.value));

function unitPriceRub(item) {
    const kopecks = Number(item?.pricing?.finalUnitPriceKopecks);
    if (Number.isFinite(kopecks)) return kopecks / 100;
    return Number(item?.productSnapshot?.price) || 0;
}

function linePriceLabel(item) {
    if (isComplementCartLine(item) || isGiftCartLine(item)) {
        return "Бесплатно";
    }
    return `${formatPrice(unitPriceRub(item))} ₽`;
}
</script>

<template>
    <ul :class="cf.orderList">
        <li v-for="item in menuLines" :key="item.lineKey" :class="cf.orderLineRow">
            <span :class="cf.orderLineTruncate">
                {{ item.productSnapshot?.name || `Товар #${item.productId}` }}
            </span>
            <span :class="cf.orderLineMuted">
                {{ item.qty }} × {{ formatPrice(unitPriceRub(item)) }} ₽
            </span>
        </li>

        <li
            v-for="item in paidComplementUserLines"
            :key="item.lineKey"
            :class="cf.orderLineComplement"
        >
            <span :class="cf.orderLineComplementName">
                {{ item.productSnapshot?.name || `Товар #${item.productId}` }}
                <span :class="cf.badgeTiny">комплект</span>
            </span>
            <span :class="cf.orderLineComplementMeta">
                {{ item.qty }} × {{ formatPrice(unitPriceRub(item)) }} ₽
            </span>
        </li>

        <li
            v-for="item in complementLines"
            :key="item.lineKey"
            :class="cf.orderLineComplement"
        >
            <span :class="cf.orderLineComplementName">
                {{ item.productSnapshot?.name || `Товар #${item.productId}` }}
                <span :class="cf.badgeTiny">комплект</span>
            </span>
            <span :class="cf.orderLineComplementMeta">
                {{ item.qty }} × {{ linePriceLabel(item) }}
            </span>
        </li>

        <li v-for="gift in giftLineForOrder" :key="gift.key" :class="cf.orderLineComplement">
            <span :class="cf.orderLineComplementName">
                {{ gift.name }}
                <span :class="cf.badgeTiny">подарок</span>
            </span>
        </li>

        <li v-for="item in autoLines" :key="item.lineKey" :class="cf.orderLineComplement">
            <span :class="cf.orderLineComplementName">
                {{ item.productSnapshot?.name || `Товар #${item.productId}` }}
            </span>
            <span :class="cf.orderLineComplementMeta">
                {{ item.qty }} × {{ linePriceLabel(item) }}
            </span>
        </li>

        <li
            v-if="
                !menuLines.length &&
                !paidComplementUserLines.length &&
                !complementLines.length &&
                !autoLines.length &&
                !hasGiftInSummary
            "
            :class="s.textMutedLine"
        >
            Пусто
        </li>
    </ul>
</template>
