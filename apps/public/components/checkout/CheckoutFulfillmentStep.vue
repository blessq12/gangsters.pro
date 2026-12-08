<script setup>
import { computed, onMounted } from "vue";
import { storeToRefs } from "pinia";
import { useAppDesign } from "../../design/useAppDesign";
import { useCheckoutFlowContext } from "../../modules/checkout/application/flowContext";
import { CHECKOUT_NAV_LABELS } from "../../modules/checkout/application/session";
import { useCheckoutNavTotal } from "../../modules/checkout/application/preview";
import {
    CHECKOUT_DELIVERY_METHOD_IDS,
    CHECKOUT_DELIVERY_METHOD_META,
    CHECKOUT_PAYMENT_METHOD_IDS,
    CHECKOUT_PAYMENT_METHOD_META,
} from "../../modules/checkout/domain/checkoutServerMappers";
import { useContentStore } from "../../modules/content/store";
import { branchAddressLabelOrFallback } from "../../modules/content/application/company";
import FormField from "../ui/FormField.vue";
import CheckoutAddressFormFields from "./CheckoutAddressFormFields.vue";
import CheckoutAuthAddressSection from "./CheckoutAuthAddressSection.vue";
import CheckoutDeliveryZoneStatus from "./CheckoutDeliveryZoneStatus.vue";
import CheckoutInlineOptionSelect from "./CheckoutInlineOptionSelect.vue";
import CheckoutSchedulePicker from "./CheckoutSchedulePicker.vue";
import CheckoutSection from "./CheckoutSection.vue";
import CheckoutStepFrame from "./CheckoutStepFrame.vue";
import CheckoutStepNav from "./CheckoutStepNav.vue";
import { useOrderPreview } from "../../modules/checkout/application/preview";

const checkoutDesign = useAppDesign().components.checkout;
const s = checkoutDesign.shared;

const {
    checkoutState,
    goToFulfillmentBack,
    goToFulfillmentNext,
    setDeliveryMethod,
    setDeliveryScheduledAt,
    guestAddressDraft,
    patchGuestAddressDraft,
    applyGuestSuggestion,
    clearGuestCoords,
    scheduleDeliveryPreview,
    setPaymentMethod,
} = useCheckoutFlowContext();
const { totals } = useOrderPreview();

const contentStore = useContentStore();
const { deliveryFacts } = storeToRefs(contentStore);
const branchCity = computed(() =>
    String(contentStore.branch?.city ?? deliveryFacts.value?.city ?? "").trim(),
);

onMounted(() => {
    scheduleDeliveryPreview();
});

const { checkoutIntent, deliveryFieldErrors, paymentFieldErrors, isGuestCheckout } = checkoutState;
const { flushing } = storeToRefs(checkoutIntent);
const { navTotalLabel } = useCheckoutNavTotal();

const isCourier = computed(() => checkoutIntent.deliveryInfo.method === "courier");

const isPickup = computed(() => checkoutIntent.deliveryInfo.method === "pickup");

const branchAddressLabel = computed(() => branchAddressLabelOrFallback(deliveryFacts.value));

const paymentOptions = computed(() =>
    CHECKOUT_PAYMENT_METHOD_IDS.map((id) => {
        const meta = CHECKOUT_PAYMENT_METHOD_META[id];
        return {
            id,
            label: meta.inlineLabel,
            icon: meta.icon,
        };
    }),
);

const deliveryOptions = computed(() =>
    CHECKOUT_DELIVERY_METHOD_IDS.map((id) => {
        const meta = CHECKOUT_DELIVERY_METHOD_META[id];
        return {
            id,
            label: meta.inlineLabel,
            icon: meta.icon,
        };
    }),
);

const deliveryUnavailable = computed(() => isCourier.value && totals.value.inZone === false);

const isPreorder = computed(() =>
    Boolean(String(checkoutIntent.deliveryInfo.scheduledAt || "").trim()),
);

const scheduleModeOptions = computed(() => [
    { id: "asap", label: "Ближайшее", icon: "mdi mdi-flash-outline" },
    { id: "preorder", label: "Предзаказ", icon: "mdi mdi-clock-outline" },
]);

const scheduledAtStore = computed(() => {
    const raw = String(checkoutIntent.deliveryInfo.scheduledAt || "").trim();
    if (!raw) {
        return "";
    }
    if (/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}/.test(raw)) {
        return raw.slice(0, 16);
    }
    const date = new Date(raw);
    if (Number.isNaN(date.getTime())) {
        return "";
    }
    const pad = (n) => String(n).padStart(2, "0");
    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`;
});

/**
 * @param {Date} date
 */
function formatLocalStore(date) {
    const pad = (n) => String(n).padStart(2, "0");
    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`;
}

function onScheduleModeSelect(id) {
    if (id === "asap") {
        setDeliveryScheduledAt(null);
        return;
    }
    if (!isPreorder.value) {
        const next = new Date(Date.now() + 60 * 60 * 1000);
        setDeliveryScheduledAt(formatLocalStore(next));
    }
}

function onScheduledAtUpdate(value) {
    const raw = String(value || "").trim();
    setDeliveryScheduledAt(raw !== "" ? raw : null);
}

function onGuestStreetUpdate(value) {
    patchGuestAddressDraft({ street: value });
}

function onGuestHouseUpdate(value) {
    patchGuestAddressDraft({ house: value });
}

function onGuestEntranceUpdate(value) {
    patchGuestAddressDraft({ entrance: value });
}

function onGuestFloorUpdate(value) {
    patchGuestAddressDraft({ floor: value });
}

function onGuestApartmentUpdate(value) {
    patchGuestAddressDraft({ apartment: value });
}
</script>

<template>
    <CheckoutStepFrame group="fulfillment">
        <div :class="s.blockGap">
            <CheckoutSection title="Когда" variant="quiet">
                <CheckoutInlineOptionSelect
                    aria-label="Время получения"
                    :options="scheduleModeOptions"
                    :selected-id="isPreorder ? 'preorder' : 'asap'"
                    @select="onScheduleModeSelect"
                />
                <FormField
                    v-if="isPreorder"
                    :class="s.spaceField"
                    :error="deliveryFieldErrors.get('scheduled_at')"
                >
                    <template #default>
                        <CheckoutSchedulePicker
                            :model-value="scheduledAtStore"
                            active
                            @update:model-value="onScheduledAtUpdate"
                        />
                    </template>
                </FormField>
            </CheckoutSection>

            <FormField :error="paymentFieldErrors.get('method')">
                <template #default>
                    <CheckoutSection title="Оплата" variant="quiet">
                        <CheckoutInlineOptionSelect
                            aria-label="Способ оплаты"
                            :options="paymentOptions"
                            :selected-id="checkoutIntent.paymentInfo.method"
                            @select="setPaymentMethod"
                        />
                    </CheckoutSection>
                </template>
            </FormField>

            <FormField :error="deliveryFieldErrors.get('method')">
                <template #default>
                    <CheckoutSection title="Получение" variant="quiet">
                        <CheckoutInlineOptionSelect
                            aria-label="Способ получения заказа"
                            :options="deliveryOptions"
                            :selected-id="checkoutIntent.deliveryInfo.method"
                            @select="setDeliveryMethod"
                        />
                        <p v-if="isPickup" :class="[s.stepHint, s.spaceField]">
                            Заказ готовим на кухне. Заберёшь сам по адресу:
                            {{ branchAddressLabel }}.
                        </p>
                    </CheckoutSection>
                </template>
            </FormField>

            <CheckoutSection
                v-if="isCourier && isGuestCheckout"
                title="Куда"
                variant="form"
            >
                <CheckoutAddressFormFields
                    :street="guestAddressDraft.street"
                    :house="guestAddressDraft.house"
                    :entrance="guestAddressDraft.entrance"
                    :floor="guestAddressDraft.floor"
                    :apartment="guestAddressDraft.apartment"
                    :latitude="guestAddressDraft.latitude"
                    :longitude="guestAddressDraft.longitude"
                    :branch-city="branchCity"
                    :street-error="deliveryFieldErrors.get('street')"
                    :house-error="deliveryFieldErrors.get('house')"
                    @update:street="onGuestStreetUpdate"
                    @update:house="onGuestHouseUpdate"
                    @update:entrance="onGuestEntranceUpdate"
                    @update:floor="onGuestFloorUpdate"
                    @update:apartment="onGuestApartmentUpdate"
                    @apply-suggestion="applyGuestSuggestion"
                    @clear-coords="clearGuestCoords"
                />
            </CheckoutSection>

            <CheckoutAuthAddressSection v-if="isCourier && !isGuestCheckout" />

            <CheckoutDeliveryZoneStatus v-if="isCourier" />

            <p v-if="deliveryFieldErrors.formError" :class="s.errorLine">
                {{ deliveryFieldErrors.formError }}
            </p>
        </div>

        <template #nav>
            <CheckoutStepNav
                :primary-label="CHECKOUT_NAV_LABELS.next"
                :primary-loading="flushing"
                :primary-disabled="deliveryUnavailable"
                show-nav-total
                :total-label="navTotalLabel"
                @back="goToFulfillmentBack"
                @primary="goToFulfillmentNext"
            />
        </template>
    </CheckoutStepFrame>
</template>
