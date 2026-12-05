<script setup>
import { computed, ref, watch } from "vue";
import { storeToRefs } from "pinia";
import BaseModal from "../ui/BaseModal.vue";
import { useAppDesign } from "../../design/useAppDesign";
import { useCheckoutStore } from "../../modules/checkout/store";
import { useUiStore } from "../../modules/shell/store/uiStore";
import { formatMoneyRublesRu } from "../../platform/moneyFormat";

const chk = useAppDesign().components.checkout;
const c = chk.cart;

const uiStore = useUiStore();
const checkoutStore = useCheckoutStore();
const { sizePickerProduct, sizePickerPreselectCode, sizePickerReplace } = storeToRefs(uiStore);

const selectedCode = ref(null);
const applying = ref(false);

const sizes = computed(() => {
    const list = Array.isArray(sizePickerProduct.value?.sizes)
        ? sizePickerProduct.value.sizes
        : [];
    return list.filter((size) => size && String(size.code || "").trim() !== "");
});

const isOpen = computed({
    get() {
        return uiStore.showSizePickerModal;
    },
    set(next) {
        if (!next) {
            uiStore.closeSizePicker();
        }
    },
});

const canConfirm = computed(() => {
    const code = String(selectedCode.value || "").trim();
    return code !== "" && sizes.value.some((size) => size.code === code) && !applying.value;
});

watch(
    () => uiStore.showSizePickerModal,
    (opened) => {
        if (!opened) {
            selectedCode.value = null;
            applying.value = false;
            return;
        }
        const preselect = String(sizePickerPreselectCode.value || "").trim();
        if (preselect !== "" && sizes.value.some((size) => size.code === preselect)) {
            selectedCode.value = preselect;
            return;
        }
        selectedCode.value = null;
    },
);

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

async function confirmSize() {
    const product = sizePickerProduct.value;
    const code = String(selectedCode.value || "").trim();
    const size = sizes.value.find((entry) => entry.code === code);
    if (!product || !size || applying.value) {
        return;
    }

    applying.value = true;
    const options = {
        size_code: size.code,
        size_label: size.label || size.code,
        unitPrice: Number(size.price) || null,
    };

    try {
        const replace = sizePickerReplace.value;
        if (replace && typeof replace === "object") {
            await checkoutStore.replaceSizedCartLine(product, {
                fromSizeCode: replace.sizeCode ?? null,
                qty: Math.max(1, Number(replace.qty) || 1),
                ...options,
            });
        } else {
            await checkoutStore.addToCart(product, 1, options);
        }
        uiStore.closeSizePicker();
    } catch {
        // ошибка уже в checkoutStore.cartError
    } finally {
        applying.value = false;
    }
}
</script>

<template>
    <BaseModal v-model="isOpen" size="md">
        <template #header>
            {{ sizePickerProduct?.name ? `Размер · ${sizePickerProduct.name}` : "Выберите размер" }}
        </template>

        <div v-if="sizes.length > 0" :class="c.sizePickerList" role="listbox" aria-label="Размер порции">
            <button
                v-for="size in sizes"
                :key="size.code"
                type="button"
                role="option"
                :aria-selected="selectedCode === size.code ? 'true' : 'false'"
                :class="[
                    c.sizePickerOption,
                    selectedCode === size.code ? c.sizePickerOptionActive : '',
                ]"
                :disabled="applying"
                @click="selectedCode = size.code"
            >
                <span :class="c.sizePickerOptionLabel">{{ size.label || size.code }}</span>
                <span :class="c.sizePickerOptionMeta">{{ sizeMeta(size) }}</span>
            </button>
        </div>
        <p v-else class="text-sm text-app-muted">Для этого товара размеры недоступны.</p>

        <template #footer>
            <button
                type="button"
                :class="c.sizePickerApplyBtn"
                :disabled="!canConfirm"
                @click="confirmSize"
            >
                {{ applying ? "Добавляем..." : sizePickerReplace ? "Сменить размер" : "В корзину" }}
            </button>
        </template>
    </BaseModal>
</template>
