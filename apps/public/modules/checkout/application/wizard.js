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
import { useCheckoutSession, recomputeCheckout } from "./session";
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

/** Единый flow: guest и auth отличаются данными, не набором шагов. */
const CHECKOUT_WIZARD_FLOW = Object.freeze(["upsell", "fulfillment", "confirm"]);
export function mapServerWizardStep(serverStep) {
    if (serverStep == null || serverStep === "") return null;
    if (serverStep === "guest") return "fulfillment";
    if (["upsell", "fulfillment", "confirm"].includes(serverStep)) return serverStep;
    return (
        { delivery: "fulfillment", payment: "fulfillment", drinks: "upsell" }[serverStep] ?? null
    );
}
function resolveWizardFlowSteps(options = {}) {
    return options.includeUpsell === false
        ? Object.freeze(CHECKOUT_WIZARD_FLOW.filter((step) => step !== "upsell"))
        : CHECKOUT_WIZARD_FLOW;
}
function resolveWizardStepMeta(step, options = {}) {
    const flow = resolveWizardFlowSteps(options);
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
    contactStep,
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
        const meta = resolveWizardStepMeta(activeStep.value, {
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
        return includeUpsellStep.value ? "upsell" : "fulfillment";
    }

    function nextAfterUpsell() {
        return "fulfillment";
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
        const profilePhone = String(userStore.profile?.phone || "").trim();
        if (profilePhone && !String(checkoutIntent.guestContact?.phone || "").trim()) {
            checkoutIntent.setGuestContact({ phone: profilePhone });
        }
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
        if (authed && isGuestCheckout.value && activeStep.value !== "cart" && activeStep.value !== "success") {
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

    const confirmBlockedHint = computed(() => {
        if (canConfirmOrder.value) {
            return "";
        }
        if (giftSelectionRequired.value) {
            return "Выбери подарок, чтобы отправить заказ.";
        }
        const blocks = Array.isArray(wizardMissingBlocks.value)
            ? wizardMissingBlocks.value
            : [];
        if (blocks.includes("client")) {
            return "Укажи телефон для связи.";
        }
        if (blocks.includes("delivery_zone")) {
            return "Доставка по этому адресу невозможна. Вернись к получению.";
        }
        if (blocks.includes("delivery")) {
            return "Заполни получение и адрес.";
        }
        if (blocks.includes("payment")) {
            return "Выбери способ оплаты.";
        }
        if (!hasCartItems.value) {
            return "Корзина пуста.";
        }
        return "Заполни все шаги оформления.";
    });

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

    function goToFulfillment() {
        if (!hasCartItems.value) {
            activeStep.value = "cart";
            return;
        }
        activeStep.value = "fulfillment";
    }

    function goToFulfillmentBack() {
        activeStep.value = includeUpsellStep.value ? "upsell" : "cart";
    }

    async function goToFulfillmentNext() {
        if (!paymentStep.validatePaymentStep()) {
            return;
        }

        if (!deliveryStep.validateScheduledAtStep()) {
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
        if (!contactStep.validateContactPhone()) {
            confirmError.value = "Укажи телефон для связи.";
            return;
        }

        if (!contactStep.validateConsentPersonalData()) {
            confirmError.value = CONSENT_PERSONAL_DATA_REQUIRED_MESSAGE;
            return;
        }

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
        goToFulfillment,
        goToFulfillmentBack,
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
        confirmBlockedHint,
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
    const contactStep = useCheckoutContactStep(checkoutIntent);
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
        contactStep,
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
        ...contactStep,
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

/**
 * Контакт checkout: телефон на confirm, согласие ПДн на confirm.
 * Имя не собираем и не требуем.
 */
function useCheckoutContactStep(checkoutIntent) {
    const guestFieldErrors = useFormFieldErrors();
    const consentPersonalData = ref(true);
    const CONTACT_PREVIEW_DEBOUNCE_MS = 300;
    /** @type {ReturnType<typeof setTimeout> | null} */
    let contactPreviewTimer = null;

    function scheduleGuestContactRecompute() {
        if (contactPreviewTimer != null) {
            clearTimeout(contactPreviewTimer);
        }
        contactPreviewTimer = setTimeout(() => {
            contactPreviewTimer = null;
            void recomputeCheckout(checkoutIntent);
        }, CONTACT_PREVIEW_DEBOUNCE_MS);
    }

    function flushGuestContactRecompute() {
        if (contactPreviewTimer != null) {
            clearTimeout(contactPreviewTimer);
            contactPreviewTimer = null;
        }
        return recomputeCheckout(checkoutIntent);
    }

    function validateContactPhone() {
        guestFieldErrors.clearField("phone");

        const phoneCheck = validateRuPhoneForSubmit(checkoutIntent.guestContact?.phone);
        if (!phoneCheck.ok) {
            guestFieldErrors.setFieldError("phone", phoneCheck.message);
            return false;
        }

        return true;
    }

    function validateConsentPersonalData() {
        guestFieldErrors.clearField("consent_personal_data");

        if (!consentPersonalData.value) {
            guestFieldErrors.setFieldError(
                "consent_personal_data",
                CONSENT_PERSONAL_DATA_REQUIRED_MESSAGE,
            );
            return false;
        }

        return true;
    }

    function setGuestContact(payload) {
        const prevPhone = String(checkoutIntent.guestContact?.phone || "").trim();
        checkoutIntent.setGuestContact(payload);
        if (payload?.phone != null) {
            guestFieldErrors.clearField("phone");
            const nextPhone = String(payload.phone || "").trim();
            if (nextPhone !== prevPhone) {
                scheduleGuestContactRecompute();
            }
        }
    }

    function setConsentPersonalData(value) {
        consentPersonalData.value = Boolean(value);
        guestFieldErrors.clearField("consent_personal_data");
    }

    return {
        guestFieldErrors,
        consentPersonalData,
        validateContactPhone,
        validateConsentPersonalData,
        setGuestContact,
        setConsentPersonalData,
        flushGuestContactRecompute,
        scheduleGuestContactRecompute,
    };
}
