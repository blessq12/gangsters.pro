/**
 * Монотонный rank клиентского pipeline статуса заказа.
 * Нужен, чтобы stale fetch / out-of-order Echo+Push не откатывали strip назад.
 */

/** Канон прогресса (индекс = rank). */
export const CLIENT_ORDER_STATUS_PIPELINE = Object.freeze([
    "new",
    "preorder",
    "confirmed",
    "preparing",
    "ready",
    "packed",
    "assigned_to_route",
    "in_transit",
    "delivered",
]);

/** Terminal abort — выше любой ступени pipeline. */
const TERMINAL_ABORT_RANK = 1000;

/**
 * @param {string|null|undefined} status
 * @returns {number} -1 если неизвестен
 */
export function clientOrderStatusRank(status) {
    const key = String(status || "").trim();
    if (!key) {
        return -1;
    }
    if (key === "cancelled" || key === "written_off") {
        return TERMINAL_ABORT_RANK;
    }
    const index = CLIENT_ORDER_STATUS_PIPELINE.indexOf(key);
    return index >= 0 ? index : -1;
}

/**
 * true, если incoming не старше current (можно принять).
 *
 * @param {string|null|undefined} current
 * @param {string|null|undefined} incoming
 */
export function isIncomingStatusPreferred(current, incoming) {
    const incomingRank = clientOrderStatusRank(incoming);
    if (incomingRank < 0) {
        return false;
    }
    const currentRank = clientOrderStatusRank(current);
    if (currentRank < 0) {
        return true;
    }
    return incomingRank >= currentRank;
}

/**
 * Merge списка API с локальными status hints.
 * Сервер ≥ hint → берём сервер и чистим hint; иначе оставляем hint.status на заказе.
 *
 * @param {Array<Record<string, unknown>>} serverOrders
 * @param {Record<string, { status: string, at?: number, number?: string|null }>} hints
 * @returns {{ orders: Array<Record<string, unknown>>, hints: Record<string, { status: string, at?: number, number?: string|null }> }}
 */
export function applyStatusHintsToOrders(serverOrders, hints) {
    const list = Array.isArray(serverOrders) ? serverOrders : [];
    /** @type {Record<string, { status: string, at?: number, number?: string|null }> } */
    const nextHints = { ...(hints && typeof hints === "object" ? hints : {}) };

    const orders = list.map((server) => {
        const orderId = Number(server?.id);
        if (!Number.isFinite(orderId) || orderId < 1) {
            return server;
        }
        const key = String(orderId);
        const hint = nextHints[key];
        if (!hint?.status) {
            return server;
        }

        if (isIncomingStatusPreferred(hint.status, server.status)) {
            delete nextHints[key];
            return server;
        }

        return {
            ...server,
            status: hint.status,
            number: hint.number || server.number,
        };
    });

    return { orders, hints: nextHints };
}
