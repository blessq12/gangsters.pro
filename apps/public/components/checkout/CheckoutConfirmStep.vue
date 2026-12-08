<script setup>
import { computed, onMounted, ref, watch } from "vue";
import { storeToRefs } from "pinia";
import { useAppDesign } from "../../design/useAppDesign";
import { useRuPhoneModel } from "../../modules/client/application/useRuPhoneModel";
import { useCheckoutFlowContext } from "../../modules/checkout/application/flowContext";
import {
    CHECKOUT_LOADING_LABELS,
    CHECKOUT_NAV_LABELS,
} from "../../modules/checkout/application/session";
import {
    CHECKOUT_DELIVERY_COMMENT_MAX,
    CHECKOUT_DELIVERY_METHOD_META,
} from "../../modules/checkout/domain/checkoutServerMappers";
import {
    formatServerDeliveryLine,
    formatServerPaymentLine,
} from "../../modules/checkout/domain/checkoutServerMappers";
import { useCheckoutStore } from "../../modules/checkout/store";
import { useUserStore } from "../../modules/client/store/userStore";
import { useUiStore } from "../../modules/shell/store/uiStore";
import { useOrderPreview } from "../../modules/checkout/application/preview";
import { useCheckoutNavTotal } from "../../modules/checkout/application/preview";
import { CONSENT_PERSONAL_DATA_LABEL } from "../../platform/consentPersonalData";
import { formatRuPhoneCanonical } from "../../platform/ruPhone";
import AppCheckbox from "../ui/AppCheckbox.vue";
import FormField from "../ui/FormField.vue";
import CheckoutOrderReview from "./CheckoutOrderReview.vue";
import CheckoutPromoStrip from "./CheckoutPromoStrip.vue";
import CheckoutSection from "./CheckoutSection.vue";
import CheckoutStepFrame from "./CheckoutStepFrame.vue";
import CheckoutStepNav from "./CheckoutStepNav.vue";
import CheckoutSummaryRow from "./CheckoutSummaryRow.vue";
import CheckoutTotalsBlock from "./CheckoutTotalsBlock.vue";

const chk = useAppDesign().components.checkout;
const s = chk.shared;
const cf = chk.confirm;
const c = chk.cart;

const {
    checkoutState,
    goToCart,
    goToFulfillment,
    goToConfirmBack,
    handleConfirmOrder,
    confirmLoading,
    confirmError,
    canConfirmOrder,
    confirmBlockedHint,
    giftSelectionRequired,
    setDeliveryComment,
    setConsentPersonalData,
    setGuestContact,
    flushGuestContactRecompute,
} = useCheckoutFlowContext();

const uiStore = useUiStore();

const checkoutStore = useCheckoutStore();
const userStore = useUserStore();
const { formedDelivery, formedPayment } = storeToRefs(checkoutStore);
const { previewLoading } = useOrderPreview();
const { navTotalLabel } = useCheckoutNavTotal();

const { formatPrice, guestFieldErrors, consentPersonalData, isAuthenticated } = checkoutState;

const commentOpen = ref(Boolean(String(checkoutStore.deliveryInfo?.comment || "").trim()));

const phoneForm = ref({
    phone: formatRuPhoneCanonical(checkoutStore.guestContact.phone),
});
const { phoneMask, phoneMaskOptions } = useRuPhoneModel(phoneForm, "phone");

watch(
    () => phoneForm.value.phone,
    (digits) => {
        const formatted = formatRuPhoneCanonical(digits);
        const cur = checkoutStore.guestContact.phone;
        if (formatted && formatted !== cur) {
            setGuestContact({ phone: formatted });
        }
    },
);

watch(
    () => checkoutStore.guestContact.phone,
    (p) => {
        const formatted = formatRuPhoneCanonical(p);
        if (formatted && formatted !== phoneForm.value.phone) {
            phoneForm.value.phone = formatted;
        }
    },
);

const deliveryMethodLabel = computed(() => {
    const method = formedDelivery.value?.method;
    if (method === "courier" || method === "pickup") {
        return CHECKOUT_DELIVERY_METHOD_META[method]?.label ?? method;
    }
    return "—";
});

const isCourierDelivery = computed(() => formedDelivery.value?.method === "courier");

const deliveryAddressLine = computed(() => {
    if (!isCourierDelivery.value) {
        return "";
    }
    return formatServerDeliveryLine(formedDelivery.value);
});

const paymentLine = computed(() => formatServerPaymentLine(formedPayment.value, formatPrice));

const personsLabel = computed(() => {
    const persons = Number(
        checkoutStore.deliveryInfo?.persons ?? formedDelivery.value?.persons,
    );
    if (!Number.isFinite(persons) || persons < 1) {
        return null;
    }
    return String(Math.trunc(persons));
});

const scheduleLabel = computed(() => {
    const raw = String(checkoutStore.deliveryInfo?.scheduledAt || "").trim();
    if (!raw) {
        return "Ближайшее";
    }
    const date = new Date(raw);
    if (Number.isNaN(date.getTime())) {
        return raw;
    }
    return date.toLocaleString("ru-RU", {
        day: "2-digit",
        month: "2-digit",
        hour: "2-digit",
        minute: "2-digit",
    });
});

function openGiftModal() {
    uiStore.openGiftSelectionModal({ source: "manual" });
}

onMounted(() => {
    if (
        isAuthenticated.value &&
        !String(checkoutStore.guestContact?.phone || "").trim() &&
        String(userStore.profile?.phone || "").trim()
    ) {
        setGuestContact({ phone: formatRuPhoneCanonical(userStore.profile.phone) });
    }
    if (checkoutStore.hasCartItems) {
        void flushGuestContactRecompute();
    }
    if (giftSelectionRequired.value) {
        uiStore.openGiftSelectionModal({ source: "auto" });
    }
});
</script>

<template>
    <CheckoutStepFrame group="confirm">
        <div :class="cf.stack">
            <p v-if="previewLoading" :class="c.previewLoading">
                {{ CHECKOUT_LOADING_LABELS.orderRecalc }}
            </p>

            <CheckoutSection title="Состав" variant="quiet">
                <CheckoutOrderReview />
            </CheckoutSection>

            <CheckoutSection title="Заказ" variant="quiet">
                <div :class="cf.reviewList">
                    <CheckoutSummaryRow
                        label="Получение"
                        :value="deliveryMethodLabel"
                        @edit="goToFulfillment"
                    />
                    <CheckoutSummaryRow
                        v-if="isCourierDelivery"
                        label="Адрес"
                        :value="deliveryAddressLine || '—'"
                        @edit="goToFulfillment"
                    />
                    <CheckoutSummaryRow
                        label="Время"
                        :value="scheduleLabel"
                        @edit="goToFulfillment"
                    />
                    <CheckoutSummaryRow
                        label="Оплата"
                        :value="paymentLine"
                        @edit="goToFulfillment"
                    />
                    <CheckoutSummaryRow
                        v-if="personsLabel"
                        label="Персон"
                        :value="personsLabel"
                        @edit="goToCart"
                    />
                </div>
            </CheckoutSection>

            <CheckoutPromoStrip variant="confirm" />

            <div :class="cf.submitAnchor">
                <CheckoutSection title="Телефон" variant="quiet">
                    <FormField :error="guestFieldErrors.get('phone')">
                        <template #default="{ id, invalid, invalidClass, describedBy, ariaInvalid }">
                            <input
                                :id="id"
                                v-model="phoneMask.masked"
                                v-maska:[phoneMaskOptions]="phoneMask"
                                type="tel"
                                placeholder="+7 (___) ___-__-__"
                                :class="[s.primaryField, invalid && invalidClass]"
                                :aria-invalid="ariaInvalid"
                                :aria-describedby="describedBy"
                            />
                        </template>
                    </FormField>
                </CheckoutSection>

                <CheckoutSection title="Комментарий" variant="quiet">
                    <button
                        type="button"
                        :class="s.expandRowBtn"
                        @click="commentOpen = !commentOpen"
                    >
                        <span>{{ commentOpen ? "Скрыть" : "Добавить комментарий" }}</span>
                        <span :class="s.expandRowChevronMuted">
                            {{ commentOpen ? "▴" : "▾" }}
                        </span>
                    </button>
                    <textarea
                        v-if="commentOpen"
                        rows="2"
                        :class="s.secondaryField"
                        placeholder="Пожелания к заказу"
                        :maxlength="CHECKOUT_DELIVERY_COMMENT_MAX"
                        :value="checkoutStore.deliveryInfo.comment"
                        @input="setDeliveryComment($event.target.value)"
                    />
                </CheckoutSection>

                <CheckoutSection title="Сумма" variant="quiet">
                    <CheckoutTotalsBlock depth="full" surface="light" :wrap-section="false" />
                </CheckoutSection>

                <FormField error-size="xs" :error="guestFieldErrors.get('consent_personal_data')">
                    <template #default>
                        <label :class="s.checkboxLabelRow">
                            <AppCheckbox
                                :model-value="consentPersonalData"
                                @update:model-value="setConsentPersonalData"
                            />
                            <span>{{ CONSENT_PERSONAL_DATA_LABEL }}</span>
                        </label>
                    </template>
                </FormField>

                <div v-if="confirmError" :class="s.errorBanner">
                    {{ confirmError }}
                </div>

                <p
                    v-else-if="!canConfirmOrder && confirmBlockedHint"
                    :class="s.fieldHintMuted"
                >
                    {{ confirmBlockedHint }}
                    <button
                        v-if="giftSelectionRequired"
                        type="button"
                        class="ml-1 underline text-app-accent"
                        @click="openGiftModal"
                    >
                        Выбрать
                    </button>
                </p>
            </div>
        </div>

        <template #nav>
            <CheckoutStepNav
                :primary-label="CHECKOUT_NAV_LABELS.confirm"
                :primary-loading="confirmLoading"
                :primary-disabled="!canConfirmOrder"
                :primary-busy-label="CHECKOUT_LOADING_LABELS.orderSubmit"
                show-nav-total
                :total-label="navTotalLabel"
                @back="goToConfirmBack"
                @primary="handleConfirmOrder"
            />
        </template>
    </CheckoutStepFrame>
</template>
