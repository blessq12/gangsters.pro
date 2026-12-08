import { computed, defineAsyncComponent, ref, watch } from "vue";
import { useFormFieldErrors } from "../../../platform/useFormFieldErrors";
import { CONSENT_PERSONAL_DATA_REQUIRED_MESSAGE } from "../../../platform/consentPersonalData";
import { validateRuPhoneForSubmit } from "../../../platform/ruPhone";
import {
    isCheckoutPaymentMethod,
    normalizeCheckoutPaymentMethod,
} from "../domain/checkoutServerMappers";
import { storeToRefs } from "pinia";
import { formatMoneyRublesRu } from "../../../platform/moneyFormat";
import { formatRuPhone } from "../../../platform/ruPhone";
import { DOMAIN_EVENTS, emitDomainEvent } from "../../../platform/domainEvents";
import { useCatalogStore } from "../../catalog/store";
import { useOrderStore } from "../../client/store/orderStore";
import { useUserStore } from "../../client/store/userStore";
import { useUiStore } from "../../shell/store/uiStore";
import { useCheckoutStore } from "../store";
import { resolveGiftSelectionRequired, isCheckoutUpsellStepAvailable } from "./preview";
import { useCheckoutSession } from "./session";
import { CHECKOUT_WAITER_LINES, CHECKOUT_WIZARD_GROUPS } from "./session";
import { useCheckoutDeliveryStep } from "./delivery";
import { formatServerDeliveryLine } from "../domain/checkoutServerMappers";
import { CHECKOUT_PAYMENT_METHOD_LABELS } from "../domain/checkoutServerMappers";
import { CHECKOUT_DELIVERY_METHOD_META } from "../domain/checkoutServerMappers";

/**
 * id → dynamic import() only (no static step SFC).
 * Chunks реальны, пока app.js glob не dual-import'ит те же файлы.
 *
 * @type {Readonly<Record<string, () => Promise<{ default: import('vue').Component }>>>}
 */
const CHECKOUT_STEP_LOADERS = Object.freeze({
    cart: () => import("../../../components/checkout/CheckoutCartStep.vue"),
    upsell: () => import("../../../components/checkout/CheckoutUpsellStep.vue"),
    guest: () => import("../../../components/checkout/CheckoutGuestStep.vue"),
    fulfillment: () => import("../../../components/checkout/CheckoutFulfillmentStep.vue"),
    confirm: () => import("../../../components/checkout/CheckoutConfirmStep.vue"),
    success: () => import("../../../components/checkout/CheckoutSuccessStep.vue"),
});

/** @type {Map<string, import('vue').Component>} */
const checkoutStepComponents = new Map();

/**
 * @param {string} id
 * @returns {import('vue').Component|null}
 */
function resolveCheckoutStepComponent(id) {
    const loader = CHECKOUT_STEP_LOADERS[id];
    if (!loader) {
        return null;
    }
    let component = checkoutStepComponents.get(id);
    if (!component) {
        component = defineAsyncComponent(loader);
        checkoutStepComponents.set(id, component);
    }
    return component;
}

const CHECKOUT_WIZARD_FLOW_GUEST = Object.freeze(["upsell", "guest", "fulfillment", "confirm"]);
const CHECKOUT_WIZARD_FLOW_AUTH = Object.freeze(["upsell", "fulfillment", "confirm"]);
export function mapServerWizardStep(serverStep) {
    if (serverStep == null || serverStep === "") return null;
    if (["upsell", "guest", "fulfillment", "confirm"].includes(serverStep)) return serverStep;
    return (
        { delivery: "fulfillment", payment: "fulfillment", drinks: "upsell" }[serverStep] ?? null
    );
}
function resolveWizardFlowSteps(isGuestCheckout, options = {}) {
    const base = isGuestCheckout ? CHECKOUT_WIZARD_FLOW_GUEST : CHECKOUT_WIZARD_FLOW_AUTH;
    return options.includeUpsell === false
        ? Object.freeze(base.filter((step) => step !== "upsell"))
        : base;
}
function resolveWizardStepMeta(step, isGuestCheckout, options = {}) {
    const flow = resolveWizardFlowSteps(isGuestCheckout, options);
    const index = flow.indexOf(step);
    return index === -1
        ? null
        : { n: index + 1, total: flow.length, label: CHECKOUT_WIZARD_GROUPS[step] };
}
export function resolveCheckoutDockTitle(step) {
    return CHECKOUT_WIZARD_GROUPS[step] ?? CHECKOUT_WIZARD_GROUPS.cart;
}
function defineCheckoutWizardStep(definition) {
    if (
        !definition ||
        typeof definition !== "object" ||
        !definition.id ||
        !definition.component ||
        !definition.title
    )
        throw new Error("Invalid checkout wizard step");
    return Object.freeze({
        id: definition.id,
        component: definition.component,
        title: definition.title,
        hint: definition.hint ?? null,
    });
}
/** @type {Readonly<Record<string, { title: string, hint: string|null }>>} */
const CHECKOUT_STEP_META = Object.freeze({
    cart: { title: CHECKOUT_WIZARD_GROUPS.cart, hint: CHECKOUT_WAITER_LINES.cart },
    upsell: { title: CHECKOUT_WIZARD_GROUPS.upsell, hint: CHECKOUT_WAITER_LINES.upsell },
    guest: { title: CHECKOUT_WIZARD_GROUPS.guest, hint: CHECKOUT_WAITER_LINES.guest },
    fulfillment: {
        title: CHECKOUT_WIZARD_GROUPS.fulfillment,
        hint: CHECKOUT_WAITER_LINES.fulfillment,
    },
    confirm: { title: CHECKOUT_WIZARD_GROUPS.confirm, hint: CHECKOUT_WAITER_LINES.confirm },
    success: { title: CHECKOUT_WIZARD_GROUPS.success, hint: CHECKOUT_WAITER_LINES.success },
});

/**
 * @param {string|null|undefined} id
 * @returns {{ id: string, component: import('vue').Component, title: string, hint: string|null }|null}
 */
export function getCheckoutWizardStep(id) {
    if (!id || typeof id !== "string") {
        return null;
    }
    const meta = CHECKOUT_STEP_META[id];
    const component = resolveCheckoutStepComponent(id);
    if (!meta || !component) {
        return null;
    }
    return defineCheckoutWizardStep({
        id,
        component,
        title: meta.title,
        hint: meta.hint,
    });
}

function useCheckoutWizard({
    checkoutIntent,
    userStore,
    uiStore,
    isAuthenticated,
    cartView,
    guestStep,
    deliveryStep,
    paymentStep,
    isGuestCheckout,
}) {
    const { hasCartItems } = cartView;
    const catalogStore = useCatalogStore();

    const activeStep = ref("cart");
    const confirmLoading = ref(false);
    const confirmError = ref(null);
    const lastCreatedOrder = ref(null);
    const successSummary = ref(null);
    const includeUpsellStep = computed(() =>
        isCheckoutUpsellStepAvailable(catalogStore.accompanyingCategories),
    );

    const checkoutStepMeta = computed(() => {
        const meta = resolveWizardStepMeta(activeStep.value, isGuestCheckout.value, {
            includeUpsell: includeUpsellStep.value,
        });
        if (meta) {
            return { [activeStep.value]: meta };
        }
        return {};
    });

    const formatPrice = (value) => formatMoneyRublesRu(value);

    function formatPhone(raw) {
        return formatRuPhone(raw);
    }

    function ensureCheckoutDefaults() {
        deliveryStep.ensureDeliveryDefaults();
        paymentStep.ensurePaymentDefaults();
    }

    function firstCheckoutStep() {
        return includeUpsellStep.value ? "upsell" : nextAfterUpsell();
    }

    function nextAfterUpsell() {
        return isGuestCheckout.value ? "guest" : "fulfillment";
    }

    function beginGuestCheckout() {
        if (!hasCartItems.value) return;
        ensureCheckoutDefaults();
        isGuestCheckout.value = true;
        activeStep.value = firstCheckoutStep();
    }

    function beginAuthenticatedCheckout() {
        if (!hasCartItems.value) return;
        ensureCheckoutDefaults();
        isGuestCheckout.value = false;
        activeStep.value = firstCheckoutStep();
        deliveryStep.ensureAuthAddressUi();
        void checkoutIntent.recompute(null, {
            clientId: userStore.profile.id,
        });
    }

    watch(
        () => [checkoutIntent.checkoutId, checkoutIntent.status],
        ([checkoutId, status]) => {
            if (checkoutId && status === "draft" && activeStep.value === "success") {
                activeStep.value = "cart";
                isGuestCheckout.value = false;
            }
        },
    );

    watch(isAuthenticated, (authed) => {
        if (authed && activeStep.value === "guest") {
            beginAuthenticatedCheckout();
        }
    });

    const { orderPreview, promoState, wizardMissingBlocks, cartItems, wizardCanConfirm } =
        storeToRefs(checkoutIntent);

    const giftSelectionRequired = computed(() =>
        resolveGiftSelectionRequired({
            giftCta: orderPreview.value?.giftCta,
            promoState: promoState.value,
            wizardMissingBlocks: wizardMissingBlocks.value,
            cartItems: cartItems.value,
            giftSummary: orderPreview.value?.giftSummary,
        }),
    );

    const canConfirmOrder = computed(
        () => hasCartItems.value && wizardCanConfirm.value && !giftSelectionRequired.value,
    );

    watch(
        activeStep,
        (step) => {
            uiStore.setCheckoutWizardStep(step);
            if (step !== "confirm") {
                uiStore.closeGiftSelectionModal({ dismissAuto: false });
            }
            if (step === "fulfillment") {
                deliveryStep.ensureAuthAddressUi();
            }
            if (step === "confirm" && giftSelectionRequired.value) {
                uiStore.openGiftSelectionModal({ source: "auto" });
            }
        },
        { immediate: true },
    );

    watch(includeUpsellStep, (available) => {
        if (!available && activeStep.value === "upsell") {
            activeStep.value = nextAfterUpsell();
        }
    });

    watch(giftSelectionRequired, (required, wasRequired) => {
        if (required && wasRequired === false && activeStep.value === "confirm") {
            uiStore.openGiftSelectionModal({ source: "auto" });
        }
    });

    function handleStartCheckout() {
        if (!hasCartItems.value) return;
        if (isAuthenticated.value) {
            beginAuthenticatedCheckout();
        } else {
            beginGuestCheckout();
        }
    }

    function handleContinueAsGuest() {
        beginGuestCheckout();
    }

    function openProfileDock() {
        if (uiStore.dockActiveId !== "profile") {
            uiStore.setDockActive("profile");
        }
    }

    function buildSuccessSummary(order, store) {
        if (!order || typeof order !== "object") {
            return null;
        }

        const deliveryMethod = order.delivery?.method;
        const deliveryLine =
            deliveryMethod === "pickup"
                ? CHECKOUT_DELIVERY_METHOD_META.pickup.label
                : formatServerDeliveryLine(order.delivery);

        const paymentMethod = order.payment?.method;
        const paymentLabel =
            paymentMethod === "cash"
                ? CHECKOUT_PAYMENT_METHOD_LABELS.cash
                : CHECKOUT_PAYMENT_METHOD_LABELS.card;

        return {
            orderId: order.id ?? null,
            orderNumber: order.number ?? null,
            totalRubles: Number(order.total) || store.itemsTotalRubles || 0,
            deliveryLine,
            paymentLine: paymentLabel,
        };
    }

    function goToCart() {
        activeStep.value = "cart";
    }

    function goToUpsell() {
        if (!hasCartItems.value) {
            activeStep.value = "cart";
            return;
        }
        // Назад с гостя / вход в upsell: без товаров upsell — в корзину.
        activeStep.value = includeUpsellStep.value ? "upsell" : "cart";
    }

    function goToUpsellNext() {
        activeStep.value = nextAfterUpsell();
    }

    function goToGuest() {
        if (!hasCartItems.value) {
            activeStep.value = "cart";
            return;
        }
        if (isGuestCheckout.value) {
            activeStep.value = "guest";
            return;
        }
        activeStep.value = includeUpsellStep.value ? "upsell" : "fulfillment";
    }

    function goToFulfillment() {
        if (!hasCartItems.value) {
            activeStep.value = "cart";
            return;
        }
        if (isGuestCheckout.value) {
            activeStep.value = isGuestContactComplete(checkoutIntent.guestContact)
                ? "fulfillment"
                : "guest";
            return;
        }
        activeStep.value = "fulfillment";
    }

    function goToFulfillmentBack() {
        if (isGuestCheckout.value) {
            activeStep.value = "guest";
            return;
        }
        activeStep.value = includeUpsellStep.value ? "upsell" : "cart";
    }

    async function goToGuestNext() {
        if (!guestStep.validateGuestStep()) {
            return;
        }
        await checkoutIntent.recompute(null, { isGuest: true });
        activeStep.value = "fulfillment";
    }

    async function goToFulfillmentNext() {
        if (!paymentStep.validatePaymentStep()) {
            return;
        }

        const selectedAddress = deliveryStep.addressSelection.selectedAddress.value;
        if (!deliveryStep.validateDeliveryStep(selectedAddress)) {
            return;
        }

        try {
            await deliveryStep.flushDeliveryPreview();
        } catch (e) {
            deliveryStep.deliveryFieldErrors.setFormError(
                e?.response?.data?.message || "Не удалось сохранить адрес доставки.",
            );
            return;
        }

        const deliveryMethod = checkoutIntent.deliveryInfo?.method;
        const inZone =
            orderPreview.value?.totals?.inZone ?? checkoutIntent.deliveryPricing?.inZone ?? null;
        if (deliveryMethod === "courier" && inZone === false) {
            deliveryStep.deliveryFieldErrors.setFormError(
                "Доставка по этому адресу невозможна. Укажи адрес ближе или выбери самовывоз.",
            );
            return;
        }

        activeStep.value = "confirm";
    }

    function goToConfirmBack() {
        activeStep.value = "fulfillment";
    }

    function goToSuccess() {
        isGuestCheckout.value = false;
        activeStep.value = "success";
    }

    async function handleConfirmOrder() {
        if (giftSelectionRequired.value) {
            confirmError.value = "Выбери подарок, чтобы подтвердить заказ.";
            uiStore.openGiftSelectionModal({ source: "auto" });
            return;
        }

        if (!canConfirmOrder.value) {
            if (wizardMissingBlocks.value.includes("delivery_zone")) {
                confirmError.value =
                    "Доставка по этому адресу невозможна. Укажи адрес ближе или выбери самовывоз.";
                activeStep.value = "fulfillment";
                return;
            }
            confirmError.value = "Заполни все шаги оформления.";
            return;
        }

        confirmLoading.value = true;
        confirmError.value = null;

        try {
            const confirmed = await checkoutIntent.confirmCheckout();
            lastCreatedOrder.value = confirmed.order ?? null;
            successSummary.value = buildSuccessSummary(lastCreatedOrder.value, checkoutIntent);
            emitDomainEvent(DOMAIN_EVENTS.ORDER_CREATED, {
                order: lastCreatedOrder.value,
            });
            goToSuccess();
        } catch (e) {
            confirmError.value =
                e?.response?.data?.message ||
                checkoutIntent.error ||
                "Не удалось подтвердить оформление.";
        } finally {
            confirmLoading.value = false;
        }
    }

    return {
        activeStep,
        isGuestCheckout,
        isAuthenticated,
        checkoutStepMeta,
        formatPrice,
        formatPhone,
        handleStartCheckout,
        handleContinueAsGuest,
        openProfileDock,
        goToCart,
        goToUpsell,
        goToUpsellNext,
        goToGuest,
        goToFulfillment,
        goToFulfillmentBack,
        goToGuestNext,
        goToFulfillmentNext,
        goToConfirmBack,
        goToSuccess,
        handleConfirmOrder,
        confirmLoading,
        confirmError,
        lastCreatedOrder,
        successSummary,
        giftSelectionRequired,
        canConfirmOrder,
    };
}

export function useCheckout() {
    const checkoutIntent = useCheckoutStore();
    const orderStore = useOrderStore();
    const userStore = useUserStore();
    const uiStore = useUiStore();
    const isGuestCheckout = ref(false);
    const isAuthenticated = computed(
        () => Boolean(userStore.token) && Boolean(userStore.profile?.id),
    );

    const cartView = useCheckoutSession();
    const guestStep = useCheckoutGuestStep(checkoutIntent);
    const paymentStep = useCheckoutPaymentStep(checkoutIntent);
    const deliveryStep = useCheckoutDeliveryStep({
        checkoutIntent,
        userStore,
        isGuestCheckout,
        isAuthenticated,
    });
    const wizard = useCheckoutWizard({
        checkoutIntent,
        userStore,
        uiStore,
        isAuthenticated,
        cartView,
        guestStep,
        deliveryStep,
        paymentStep,
        isGuestCheckout,
    });

    return {
        cartStore: checkoutIntent,
        checkoutIntent,
        checkoutStore: checkoutIntent,
        orderStore,
        userStore,
        ...cartView,
        ...wizard,
        ...deliveryStep,
        ...guestStep,
        ...paymentStep,
    };
}
function useCheckoutPaymentStep(checkoutIntent) {
    const paymentFieldErrors = useFormFieldErrors();

    function validatePaymentStep() {
        paymentFieldErrors.clearAll();

        if (!checkoutIntent.paymentInfo.method) {
            paymentFieldErrors.setFieldError("method", "Выбери способ оплаты.");
        }

        return !paymentFieldErrors.hasAny.value;
    }

    function ensurePaymentDefaults() {
        if (!isCheckoutPaymentMethod(checkoutIntent.paymentInfo.method)) {
            checkoutIntent.setPaymentInfo({
                method: normalizeCheckoutPaymentMethod(checkoutIntent.paymentInfo.method),
            });
        }
    }

    function setPaymentMethod(method) {
        checkoutIntent.setPaymentInfo({
            method: normalizeCheckoutPaymentMethod(method),
        });
        paymentFieldErrors.clearField("method");
    }

    function setPaymentChangeFrom(changeFrom) {
        checkoutIntent.setPaymentInfo({ changeFrom });
    }

    return {
        paymentFieldErrors,
        validatePaymentStep,
        ensurePaymentDefaults,
        setPaymentMethod,
        setPaymentChangeFrom,
    };
}

function isGuestContactComplete(guestContact) {
    const name = String(guestContact?.name || "").trim();
    const phone = String(guestContact?.phone || "").trim();

    return name !== "" && phone !== "";
}

function useCheckoutGuestStep(checkoutIntent) {
    const guestFieldErrors = useFormFieldErrors();
    const consentPersonalData = ref(true);

    function validateGuestStep() {
        guestFieldErrors.clearAll();

        const guestContact = checkoutIntent.guestContact;
        if (!String(guestContact?.name || "").trim()) {
            guestFieldErrors.setFieldError("name", "Укажи имя для связи.");
        }

        const phoneCheck = validateRuPhoneForSubmit(guestContact?.phone);
        if (!phoneCheck.ok) {
            guestFieldErrors.setFieldError("phone", phoneCheck.message);
        }

        if (!consentPersonalData.value) {
            guestFieldErrors.setFieldError(
                "consent_personal_data",
                CONSENT_PERSONAL_DATA_REQUIRED_MESSAGE,
            );
        }

        return !guestFieldErrors.hasAny.value;
    }

    function setGuestContact(payload) {
        checkoutIntent.setGuestContact(payload);
        if (payload?.name != null) {
            guestFieldErrors.clearField("name");
        }
        if (payload?.phone != null) {
            guestFieldErrors.clearField("phone");
        }
    }

    function setConsentPersonalData(value) {
        consentPersonalData.value = Boolean(value);
        guestFieldErrors.clearField("consent_personal_data");
    }

    return {
        guestFieldErrors,
        consentPersonalData,
        validateGuestStep,
        setGuestContact,
        setConsentPersonalData,
    };
}
