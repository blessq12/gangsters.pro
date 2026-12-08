import { computed, ref, watch } from "vue";
import { storeToRefs } from "pinia";
import { useFormFieldErrors } from "../../../platform/useFormFieldErrors";
import { applyApiFieldErrors } from "../../../platform/extractApiFieldErrors";
import { useClientAddressSelectionModel } from "../../client/application/useClientAddressSelectionModel";
import { useCheckoutStore } from "../store";
import { useUserStore } from "../../client/store/userStore";
import { useCheckoutFlowContext } from "./flowContext";
import { useOrderPreview } from "./preview";
import { CHECKOUT_LOADING_LABELS, recomputeCheckout } from "./session";
import { normalizeDeliveryComment, normalizePersonsCount } from "../domain/checkoutServerMappers";
const GUEST_ADDRESS_ZONE_KEYS = new Set(["street", "house"]);

function createEmptyGuestAddressDraft() {
    return {
        street: "",
        house: "",
        entrance: "",
        floor: "",
        apartment: "",
        latitude: null,
        longitude: null,
    };
}

function readCoord(value) {
    if (value === null || value === undefined || value === "") {
        return null;
    }
    const number = Number(value);
    return Number.isFinite(number) ? number : null;
}

function readGuestAddressDraftFromStore(checkoutIntent) {
    const address = checkoutIntent.deliveryInfo.address;
    if (!address || typeof address !== "object") {
        return createEmptyGuestAddressDraft();
    }

    return {
        street: address.street ?? "",
        house: address.house ?? "",
        entrance: address.entrance ?? "",
        floor: address.floor ?? "",
        apartment: address.apartment ?? "",
        latitude: readCoord(address.latitude ?? address.lat),
        longitude: readCoord(address.longitude ?? address.lng),
    };
}

function addressHasCoords(address) {
    const lat = readCoord(address?.latitude ?? address?.lat);
    const lng = readCoord(address?.longitude ?? address?.lng);
    return lat !== null && lng !== null;
}

export function useCheckoutDeliveryStep({
    checkoutIntent,
    userStore,
    isGuestCheckout,
    isAuthenticated,
}) {
    const addressSelection = useClientAddressSelectionModel();
    const deliveryFieldErrors = useFormFieldErrors();
    const newAddressFieldErrors = useFormFieldErrors();

    const newAddressForm = ref({
        street: "",
        house: "",
        entrance: "",
        floor: "",
        apartment: "",
        make_default: true,
        latitude: null,
        longitude: null,
    });
    const newAddressLoading = ref(false);
    const isNewAddressOpen = ref(false);
    const guestAddressDraft = ref(readGuestAddressDraftFromStore(checkoutIntent));

    function syncGuestAddressDraftToStore() {
        checkoutIntent.patchDeliveryAddress({ ...guestAddressDraft.value });
        checkoutIntent.persistSession();
    }

    function resolveGuestAddressForValidation() {
        return guestAddressDraft.value;
    }

    function resolvePreviewAddress() {
        if (isGuestCheckout.value) {
            return null;
        }

        return addressSelection.selectedAddress.value ?? null;
    }

    function scheduleDeliveryPreview() {
        if (!checkoutIntent.deliveryInfo.method) {
            return;
        }

        if (isGuestCheckout.value) {
            syncGuestAddressDraftToStore();
        }
        void recomputeCheckout(checkoutIntent, resolvePreviewAddress());
    }

    function validateDeliveryStep(selectedAddress) {
        deliveryFieldErrors.clearAll();

        if (isGuestCheckout.value) {
            syncGuestAddressDraftToStore();
        }

        if (!checkoutIntent.deliveryInfo.method) {
            deliveryFieldErrors.setFieldError("method", "Выбери способ доставки.");
            return false;
        }

        if (checkoutIntent.deliveryInfo.method !== "courier") {
            return true;
        }

        if (isGuestCheckout.value) {
            const address = resolveGuestAddressForValidation();
            if (!String(address?.street || "").trim()) {
                deliveryFieldErrors.setFieldError("street", "Укажи улицу.");
            }
            if (!String(address?.house || "").trim()) {
                deliveryFieldErrors.setFieldError("house", "Укажи дом.");
            }
            if (!deliveryFieldErrors.hasAny.value && !addressHasCoords(address)) {
                deliveryFieldErrors.setFieldError(
                    "street",
                    "Выбери адрес из подсказок — нужны координаты.",
                );
            }
            return !deliveryFieldErrors.hasAny.value;
        }

        const addressCount = userStore.addresses?.length ?? 0;
        if (addressCount === 0) {
            if (!String(newAddressForm.value.street || "").trim()) {
                newAddressFieldErrors.setFieldError("street", "Укажи улицу.");
            }
            if (!String(newAddressForm.value.house || "").trim()) {
                newAddressFieldErrors.setFieldError("house", "Укажи дом.");
            }
            if (!newAddressFieldErrors.hasAny.value && !addressHasCoords(newAddressForm.value)) {
                newAddressFieldErrors.setFieldError(
                    "street",
                    "Выбери адрес из подсказок — нужны координаты.",
                );
            }
            if (!newAddressFieldErrors.hasAny.value) {
                deliveryFieldErrors.setFormError("Сохрани адрес перед продолжением.");
            }
            return false;
        }

        if (!selectedAddress) {
            deliveryFieldErrors.setFieldError(
                "selectedAddress",
                "Выбери адрес доставки или добавь новый.",
            );
            return false;
        }

        if (!addressHasCoords(selectedAddress)) {
            deliveryFieldErrors.setFieldError(
                "selectedAddress",
                "У адреса нет координат — добавь новый через подсказки.",
            );
            return false;
        }

        return true;
    }

    function ensureDeliveryDefaults() {
        if (!checkoutIntent.deliveryInfo.method) {
            checkoutIntent.setDeliveryInfo({ method: "courier" });
        }
    }

    function ensureAuthAddressUi() {
        if (!isAuthenticated.value || isGuestCheckout.value) {
            return;
        }
        if (checkoutIntent.deliveryInfo.method === "pickup") {
            return;
        }
        const addressCount = userStore.addresses?.length ?? 0;
        isNewAddressOpen.value = addressCount === 0;

        const selectedId = userStore.ensureSelectedAddress();
        if (selectedId != null) {
            deliveryFieldErrors.clearField("selectedAddress");
            scheduleDeliveryPreview();
        }
    }

    async function setDeliveryMethod(method) {
        const normalized = method === "pickup" ? "pickup" : "courier";
        if (checkoutIntent.deliveryInfo.method === normalized) {
            return;
        }

        checkoutIntent.setDeliveryInfo({ method: normalized });
        deliveryFieldErrors.clearField("method");
        ensureAuthAddressUi();
        scheduleDeliveryPreview();
    }

    function toggleNewAddressOpen() {
        isNewAddressOpen.value = !isNewAddressOpen.value;
    }

    function setDeliveryComment(comment) {
        checkoutIntent.setDeliveryInfo({
            comment: normalizeDeliveryComment(comment),
        });
    }

    function setDeliveryPersons(persons) {
        checkoutIntent.setDeliveryInfo({
            persons: normalizePersonsCount(persons),
        });
    }

    /**
     * @param {string|null|undefined} scheduledAt ISO/строка или null (ближайшее)
     */
    function setDeliveryScheduledAt(scheduledAt) {
        const raw = scheduledAt == null ? null : String(scheduledAt).trim();
        checkoutIntent.setDeliveryInfo({
            scheduledAt: raw !== "" ? raw : null,
        });
        deliveryFieldErrors.clearField("scheduled_at");
    }

    function validateScheduledAtStep() {
        deliveryFieldErrors.clearField("scheduled_at");
        const raw = checkoutIntent.deliveryInfo?.scheduledAt;
        if (raw == null || String(raw).trim() === "") {
            return true;
        }
        const parsed = Date.parse(String(raw));
        if (!Number.isFinite(parsed)) {
            deliveryFieldErrors.setFieldError("scheduled_at", "Укажи корректное время предзаказа.");
            return false;
        }
        if (parsed <= Date.now()) {
            deliveryFieldErrors.setFieldError(
                "scheduled_at",
                "Время предзаказа должно быть в будущем.",
            );
            return false;
        }
        return true;
    }

    function patchGuestAddressDraft(partial) {
        if (!partial || typeof partial !== "object") {
            return;
        }

        Object.assign(guestAddressDraft.value, partial);

        if (partial.street != null) {
            deliveryFieldErrors.clearField("street");
        }
        if (partial.house != null) {
            deliveryFieldErrors.clearField("house");
        }

        const touchesZone = Object.keys(partial).some(
            (key) =>
                GUEST_ADDRESS_ZONE_KEYS.has(key) ||
                key === "latitude" ||
                key === "longitude" ||
                key === "lat" ||
                key === "lng",
        );

        syncGuestAddressDraftToStore();

        if (!touchesZone) {
            return;
        }

        scheduleDeliveryPreview();
    }

    /**
     * @param {Record<string, unknown>} hit
     */
    function applyGuestSuggestion(hit) {
        const lat = readCoord(hit.lat);
        const lng = readCoord(hit.lng);
        patchGuestAddressDraft({
            street: String(hit.street ?? ""),
            house: String(hit.house ?? ""),
            entrance: String(hit.entrance ?? guestAddressDraft.value.entrance ?? ""),
            floor: String(hit.floor ?? guestAddressDraft.value.floor ?? ""),
            apartment: String(hit.apartment ?? guestAddressDraft.value.apartment ?? ""),
            latitude: lat,
            longitude: lng,
        });
    }

    function clearGuestCoords() {
        patchGuestAddressDraft({ latitude: null, longitude: null });
    }

    /**
     * @param {Record<string, unknown>} hit
     */
    function applyNewAddressSuggestion(hit) {
        const lat = readCoord(hit.lat);
        const lng = readCoord(hit.lng);
        newAddressForm.value = {
            ...newAddressForm.value,
            street: String(hit.street ?? ""),
            house: String(hit.house ?? ""),
            entrance: String(hit.entrance ?? newAddressForm.value.entrance ?? ""),
            floor: String(hit.floor ?? newAddressForm.value.floor ?? ""),
            apartment: String(hit.apartment ?? newAddressForm.value.apartment ?? ""),
            latitude: lat,
            longitude: lng,
        };
        newAddressFieldErrors.clearField("street");
        newAddressFieldErrors.clearField("house");
    }

    function clearNewAddressCoords() {
        newAddressForm.value = {
            ...newAddressForm.value,
            latitude: null,
            longitude: null,
        };
    }

    function selectAddress(addressId) {
        userStore.selectAddress(addressId);
        deliveryFieldErrors.clearField("selectedAddress");

        const selected = addressSelection.selectedAddress.value;
        if (!selected) {
            scheduleDeliveryPreview();
            return;
        }

        if (!addressHasCoords(selected)) {
            deliveryFieldErrors.setFieldError(
                "selectedAddress",
                "У адреса нет координат — добавь новый через подсказки.",
            );
            return;
        }

        // Гарантируем coords в deliveryInfo для preview intent / fee.
        checkoutIntent.patchDeliveryAddress({
            street: String(selected.street ?? ""),
            house: String(selected.house ?? ""),
            entrance: selected.entrance ?? null,
            floor: selected.floor ?? null,
            apartment: selected.apartment ?? null,
            lat: readCoord(selected.latitude ?? selected.lat),
            lng: readCoord(selected.longitude ?? selected.lng),
            latitude: readCoord(selected.latitude ?? selected.lat),
            longitude: readCoord(selected.longitude ?? selected.lng),
        });
        scheduleDeliveryPreview();
    }

    watch(
        () => checkoutIntent.deliveryInfo.address,
        () => {
            if (isGuestCheckout.value) {
                guestAddressDraft.value = readGuestAddressDraftFromStore(checkoutIntent);
            }
        },
        { deep: true },
    );

    watch(
        newAddressForm,
        (form) => {
            if (form.street) {
                newAddressFieldErrors.clearField("street");
            }
            if (form.house) {
                newAddressFieldErrors.clearField("house");
            }
        },
        { deep: true },
    );

    async function handleCreateAddress() {
        newAddressFieldErrors.clearAll();

        if (!String(newAddressForm.value.street || "").trim()) {
            newAddressFieldErrors.setFieldError("street", "Укажи улицу.");
        }
        if (!String(newAddressForm.value.house || "").trim()) {
            newAddressFieldErrors.setFieldError("house", "Укажи дом.");
        }
        if (newAddressFieldErrors.hasAny.value) {
            return;
        }

        newAddressLoading.value = true;

        if (!addressHasCoords(newAddressForm.value)) {
            newAddressFieldErrors.setFieldError(
                "street",
                "Выбери адрес из подсказок — нужны координаты.",
            );
            return;
        }

        try {
            const data = await userStore.addClientAddress({
                street: newAddressForm.value.street,
                house: newAddressForm.value.house,
                entrance: newAddressForm.value.entrance || null,
                floor: newAddressForm.value.floor || null,
                apartment: newAddressForm.value.apartment || null,
                make_default: newAddressForm.value.make_default,
                lat: newAddressForm.value.latitude,
                lng: newAddressForm.value.longitude,
            });

            isNewAddressOpen.value = false;
            deliveryFieldErrors.clearAll();

            if (!userStore.selectedAddressId && userStore.addresses.length > 0) {
                const fallbackId =
                    data?.client?.default_address_id ??
                    userStore.addresses[userStore.addresses.length - 1]?.id;
                if (fallbackId != null) {
                    userStore.selectAddress(fallbackId);
                }
            }

            newAddressForm.value = {
                street: "",
                house: "",
                entrance: "",
                floor: "",
                apartment: "",
                make_default: true,
                latitude: null,
                longitude: null,
            };

            scheduleDeliveryPreview();
        } catch (e) {
            console.error(e);
            if (
                !applyApiFieldErrors(newAddressFieldErrors, e, {
                    street: "street",
                    house: "house",
                })
            ) {
                newAddressFieldErrors.setFormError(
                    e?.response?.data?.message || "Не удалось сохранить адрес. Попробуй ещё раз.",
                );
            }
        } finally {
            newAddressLoading.value = false;
        }
    }

    async function flushDeliveryPreview() {
        if (isGuestCheckout.value) {
            syncGuestAddressDraftToStore();
        }

        return recomputeCheckout(checkoutIntent, resolvePreviewAddress());
    }

    return {
        addressSelection,
        guestAddressDraft,
        newAddressForm,
        newAddressLoading,
        isNewAddressOpen,
        deliveryFieldErrors,
        newAddressFieldErrors,
        validateDeliveryStep,
        ensureDeliveryDefaults,
        ensureAuthAddressUi,
        setDeliveryMethod,
        toggleNewAddressOpen,
        setDeliveryComment,
        setDeliveryPersons,
        setDeliveryScheduledAt,
        validateScheduledAtStep,
        patchGuestAddressDraft,
        applyGuestSuggestion,
        clearGuestCoords,
        applyNewAddressSuggestion,
        clearNewAddressCoords,
        selectAddress,
        handleCreateAddress,
        scheduleDeliveryPreview,
        flushDeliveryPreview,
    };
}

export const DELIVERY_ZONE_PHASE = Object.freeze({
    HIDDEN: "hidden",
    PICKUP: "pickup",
    IDLE: "idle",
    PENDING: "pending",
    FREE: "free",
    REMOTE: "remote",
    PAID: "paid",
    UNAVAILABLE: "unavailable",
    /** @deprecated alias для совместимости */
    OUT_OF_ZONE: "unavailable",
    /** @deprecated alias для совместимости */
    IN_ZONE: "free",
    UNKNOWN: "unknown",
});

/**
 * @param {{
 *   method: string | null | undefined,
 *   addressReady: boolean,
 *   previewLoading: boolean,
 *   inZone: boolean | null | undefined,
 *   isRemote?: boolean,
 *   isDeliveryFree?: boolean,
 *   deliveryFeeRubles?: number | null,
 * }} input
 * @returns {string}
 */
function resolveDeliveryZonePhase({
    method,
    addressReady,
    previewLoading,
    inZone,
    isRemote = false,
    isDeliveryFree = false,
    deliveryFeeRubles = null,
}) {
    if (method === "pickup") {
        return DELIVERY_ZONE_PHASE.PICKUP;
    }

    if (method !== "courier") {
        return DELIVERY_ZONE_PHASE.HIDDEN;
    }

    if (!addressReady) {
        return DELIVERY_ZONE_PHASE.IDLE;
    }

    if (previewLoading) {
        return DELIVERY_ZONE_PHASE.PENDING;
    }

    if (inZone === false) {
        return DELIVERY_ZONE_PHASE.UNAVAILABLE;
    }

    if (inZone === true) {
        if (isRemote) {
            return DELIVERY_ZONE_PHASE.REMOTE;
        }

        const fee = Number(deliveryFeeRubles);
        if (isDeliveryFree || (Number.isFinite(fee) && fee <= 0)) {
            return DELIVERY_ZONE_PHASE.FREE;
        }

        return DELIVERY_ZONE_PHASE.PAID;
    }

    return DELIVERY_ZONE_PHASE.UNKNOWN;
}

/**
 * @param {{
 *   phase: string,
 *   deliveryFeeRubles?: number | null,
 *   formatPrice?: (value: number) => string,
 * }} input
 * @returns {string | null}
 */
function resolveDeliveryZoneMessage({ phase, deliveryFeeRubles = null, formatPrice = null }) {
    const fee = Number(deliveryFeeRubles);
    const feeLabel =
        Number.isFinite(fee) && fee > 0
            ? typeof formatPrice === "function"
                ? `${formatPrice(fee)} ₽`
                : `${Math.round(fee)} ₽`
            : null;

    switch (phase) {
        case DELIVERY_ZONE_PHASE.IDLE:
            return "Укажи улицу и дом — проверим зону и стоимость доставки.";
        case DELIVERY_ZONE_PHASE.PENDING:
            return CHECKOUT_LOADING_LABELS.zoneCheck;
        case DELIVERY_ZONE_PHASE.FREE:
            return "Доставка бесплатная";
        case DELIVERY_ZONE_PHASE.REMOTE:
            return feeLabel
                ? `Доплата за отдалённый район — ${feeLabel}`
                : "Доплата за отдалённый район";
        case DELIVERY_ZONE_PHASE.PAID:
            return feeLabel ? `Доставка — ${feeLabel}` : "Доставка платная";
        case DELIVERY_ZONE_PHASE.UNAVAILABLE:
            return "Доставка по этому адресу невозможна. Укажи адрес ближе к зоне доставки или забери заказ самовывозом.";
        case DELIVERY_ZONE_PHASE.UNKNOWN:
            return "Не удалось проверить адрес. Уточним доставку при подтверждении заказа.";
        default:
            return null;
    }
}

export const DELIVERY_UNAVAILABLE_COPY = Object.freeze({
    title: "Доставка невозможна",
    body: "Этот адрес вне зон доставки. Укажи адрес ближе или забери заказ самовывозом.",
    pickupCta: "Забрать самовывозом",
});

export function useDeliveryZoneStatus() {
    const checkoutStore = useCheckoutStore();
    const userStore = useUserStore();
    const { checkoutState } = useCheckoutFlowContext();
    const { deliveryInfo, flushing } = storeToRefs(checkoutStore);
    const { totals, previewLoading } = useOrderPreview();
    const { formatPrice } = checkoutState;

    const addressReady = computed(() => {
        if (deliveryInfo.value.method !== "courier") {
            return false;
        }

        if (checkoutState.isGuestCheckout) {
            const draft = checkoutState.guestAddressDraft;
            const street = String(draft?.street ?? "").trim();
            const house = String(draft?.house ?? "").trim();

            return street !== "" && house !== "";
        }

        return userStore.selectedAddressId != null;
    });

    const phase = computed(() =>
        resolveDeliveryZonePhase({
            method: deliveryInfo.value.method,
            addressReady: addressReady.value,
            previewLoading: previewLoading.value || flushing.value,
            inZone: totals.value.inZone,
            isRemote: Boolean(totals.value.isRemote),
            isDeliveryFree: Boolean(totals.value.isDeliveryFree),
            deliveryFeeRubles: totals.value.deliveryFeeRubles,
        }),
    );

    const message = computed(() =>
        resolveDeliveryZoneMessage({
            phase: phase.value,
            deliveryFeeRubles: totals.value.deliveryFeeRubles,
            formatPrice,
        }),
    );

    const showPanel = computed(
        () =>
            deliveryInfo.value.method === "courier" &&
            phase.value !== DELIVERY_ZONE_PHASE.HIDDEN &&
            phase.value !== DELIVERY_ZONE_PHASE.PICKUP,
    );

    return {
        phase,
        message,
        showPanel,
        addressReady,
        totals,
        previewLoading,
    };
}
