/** Способы оплаты в UI (маппинг на Checkout BC). */

export const CHECKOUT_PAYMENT_METHOD_IDS = ["cash", "card"];

export const CHECKOUT_PAYMENT_METHOD_LABELS = {
    cash: "Наличными",
    card: "Банковской картой",
};

/** UI: заголовок, подсказка и иконка для карточек выбора на шаге оплаты. */
export const CHECKOUT_PAYMENT_METHOD_META = {
    cash: {
        label: CHECKOUT_PAYMENT_METHOD_LABELS.cash,
        inlineLabel: "Наличные",
        hint: "Оплата курьеру при получении заказа",
        icon: "mdi mdi-cash",
    },
    card: {
        label: CHECKOUT_PAYMENT_METHOD_LABELS.card,
        inlineLabel: "Картой",
        hint: "Терминал у курьера при доставке",
        icon: "mdi mdi-credit-card-outline",
    },
};

/**
 * @param {unknown} id
 * @returns {id is string}
 */
export function isCheckoutPaymentMethod(id) {
    return typeof id === "string" && CHECKOUT_PAYMENT_METHOD_IDS.includes(id);
}

/**
 * @param {unknown} method
 * @returns {"cash"|"card"}
 */
export function normalizeCheckoutPaymentMethod(method) {
    return isCheckoutPaymentMethod(method) ? method : "card";
}

/**
 * @param {unknown} method
 * @returns {string}
 */
function toServerCheckoutPaymentMethod(method) {
    const normalized = normalizeCheckoutPaymentMethod(method);
    return normalized === "cash" ? "cash" : "card_courier";
}

/**
 * @param {unknown} method
 * @returns {"cash"|"card"}
 */
function fromServerCheckoutPaymentMethod(method) {
    if (method === "cash") {
        return "cash";
    }
    if (method === "card_courier" || method === "card_online") {
        return "card";
    }
    return "card";
}

/** Способы доставки в UI визарда. */

export const CHECKOUT_DELIVERY_METHOD_IDS = ["courier", "pickup"];

export const CHECKOUT_DELIVERY_METHOD_META = {
    courier: {
        label: "Курьер",
        inlineLabel: "Курьером",
        hint: "Доставка по адресу",
        icon: "mdi mdi-moped",
    },
    pickup: {
        label: "Самовывоз",
        inlineLabel: "Самовывоз",
        hint: "Заберёшь заказ сам",
        icon: "mdi mdi-store-outline",
    },
};

export const CHECKOUT_PERSONS_MIN = 1;
export const CHECKOUT_PERSONS_MAX = 99;
export const CHECKOUT_PERSONS_DEFAULT = 1;
export const CHECKOUT_DELIVERY_COMMENT_MAX = 100;

export function normalizeDeliveryComment(value) {
    return String(value ?? "").slice(0, CHECKOUT_DELIVERY_COMMENT_MAX);
}

export function normalizePersonsCount(value) {
    const n = Number(value);
    if (!Number.isFinite(n)) {
        return CHECKOUT_PERSONS_DEFAULT;
    }

    return Math.min(CHECKOUT_PERSONS_MAX, Math.max(CHECKOUT_PERSONS_MIN, Math.trunc(n)));
}

export function buildClientPayload(
    store,
    { clientId = null, isGuest = false, profile = null } = {},
) {
    if (clientId != null) {
        const name = String(profile?.name || store.guestContact?.name || "").trim();
        const phone = String(profile?.phone || store.guestContact?.phone || "").trim();
        const email = String(profile?.email || store.guestContact?.email || "").trim();

        return {
            kind: "registered",
            client_id: Number(clientId),
            ...(name !== "" ? { name } : {}),
            ...(phone !== "" ? { phone } : {}),
            ...(email !== "" ? { email } : {}),
        };
    }

    if (!isGuest) {
        return {
            kind: "guest",
            client_id: null,
            name: store.guestContact?.name || undefined,
            phone: store.guestContact?.phone || undefined,
            email: store.guestContact?.email || undefined,
        };
    }

    return {
        kind: "guest",
        name: store.guestContact.name,
        phone: store.guestContact.phone,
        email: store.guestContact.email || undefined,
    };
}

function toCoordOrNull(value) {
    if (value === null || value === undefined || value === "") {
        return null;
    }
    const number = Number(value);
    return Number.isFinite(number) ? number : null;
}

function buildDeliveryAddressPayload(source) {
    if (!source || typeof source !== "object") {
        return null;
    }

    const lat = toCoordOrNull(source.lat ?? source.latitude);
    const lng = toCoordOrNull(source.lng ?? source.longitude);

    return {
        street: source.street ?? "",
        house: source.house ?? "",
        entrance: source.entrance ?? null,
        floor: source.floor ?? null,
        apartment: source.apartment ?? null,
        lat,
        lng,
    };
}

export function buildDeliveryPayload(store, selectedAddress = null) {
    const method = store.deliveryInfo.method;
    let address = store.deliveryInfo.address;

    if (method === "courier" && selectedAddress && typeof selectedAddress === "object") {
        address = buildDeliveryAddressPayload(selectedAddress);
    } else if (method === "courier" && address && typeof address === "object") {
        address = buildDeliveryAddressPayload(address);
    }

    return {
        method,
        address: method === "courier" ? address : null,
        comment: normalizeDeliveryComment(store.deliveryInfo.comment).trim() || undefined,
        persons: normalizePersonsCount(store.deliveryInfo.persons),
        scheduled_at: store.deliveryInfo.scheduledAt || undefined,
    };
}

export function buildPaymentPayload(store) {
    return {
        method: toServerCheckoutPaymentMethod(store.paymentInfo.method),
        change_from_rubles:
            store.paymentInfo.changeFrom != null ? Number(store.paymentInfo.changeFrom) : undefined,
    };
}

export function normalizePaymentPatch(patch) {
    const next = { ...(patch || {}) };
    if (next.method != null) {
        next.method = normalizeCheckoutPaymentMethod(next.method);
    }

    return next;
}

/**
 * @param {object|null|undefined} delivery
 */
export function formatServerDeliveryLine(delivery) {
    if (!delivery || typeof delivery !== "object") {
        return "—";
    }

    if (delivery.method === "pickup") {
        return "Самовывоз";
    }

    const address = delivery.address;
    if (!address || typeof address !== "object") {
        return "Курьер";
    }

    return [
        address.street,
        address.house && `д. ${address.house}`,
        address.floor && `эт. ${address.floor}`,
        address.apartment && `кв. ${address.apartment}`,
    ]
        .filter(Boolean)
        .join(", ");
}

/**
 * @param {object|null|undefined} payment
 * @param {(value: number) => string} formatPrice
 */
export function formatServerPaymentLine(payment, formatPrice) {
    if (!payment || typeof payment !== "object") {
        return "—";
    }

    const method = fromServerCheckoutPaymentMethod(payment.method);
    const label = CHECKOUT_PAYMENT_METHOD_LABELS[method] ?? method;

    if (method === "cash" && payment.change_from_rubles != null) {
        return `${label} · сдача с ${formatPrice(Number(payment.change_from_rubles))} ₽`;
    }

    return label;
}

/**
 * Нормализованный size_code линии (пусто = без сетки).
 * @param {object|null|undefined} payload
 * @param {string|null|undefined} sizeCode
 */
export function normalizeCartSizeCode(payload = null, sizeCode = null) {
    const raw =
        sizeCode != null && String(sizeCode).trim() !== ""
            ? String(sizeCode).trim()
            : payload && typeof payload === "object"
              ? String(payload.size_code ?? "").trim()
              : "";
    return raw !== "" ? raw : null;
}

/**
 * Ключ user-линии: product + size (разные sizes не сливаются).
 * @param {number|string} productId
 * @param {string|null|undefined} sizeCode
 */
export function userCartLineKey(productId, sizeCode = null) {
    const size = normalizeCartSizeCode(null, sizeCode) ?? "";
    return `user:${Number(productId)}:${size}`;
}

/**
 * @param {object|null|undefined} product
 * @param {{
 *   size_code?: string|null,
 *   size_label?: string|null,
 *   unit_price?: number|null,
 * }|null|undefined} options
 * @param {object|null|undefined} existingPayload
 * @returns {object|null}
 */
export function buildCatalogCartLinePayload(product, options = null, existingPayload = null) {
    if (existingPayload && typeof existingPayload === "object" && !options?.size_code) {
        return existingPayload;
    }

    if (product?.kind === "set") {
        return { catalog_kind: "set", kind: "set" };
    }

    const sizeCode = normalizeCartSizeCode(options, options?.size_code ?? null);
    if (sizeCode) {
        const sizeLabel = String(options?.size_label ?? sizeCode).trim() || sizeCode;
        return {
            catalog_kind: "product",
            kind: "product",
            size_code: sizeCode,
            size_label: sizeLabel,
        };
    }

    return { catalog_kind: "product", kind: "product" };
}
