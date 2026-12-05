/**
 * Strategy-предикаты match для useOpsListSync на ops-листингах.
 * @param {Record<string, unknown>|null|undefined} payload
 */

/**
 * @param {unknown} payload
 * @returns {{ context: string, type: string }}
 */
function parts(payload) {
    if (!payload || typeof payload !== "object") {
        return { context: "", type: "" };
    }
    const row = /** @type {Record<string, unknown>} */ (payload);
    return {
        context: String(row.context || ""),
        type: String(row.type || ""),
    };
}

/**
 * @param {string} type
 * @param {string} prefix
 */
function typeStarts(type, prefix) {
    return type === prefix || type.startsWith(`${prefix}.`) || type.startsWith(prefix);
}

/** @param {Record<string, unknown>|null|undefined} payload */
export function matchLiveOrders(payload) {
    const { context, type } = parts(payload);
    if (
        context === "orders" ||
        context === "packing" ||
        context === "delivery" ||
        context === "kitchen"
    ) {
        return true;
    }
    return (
        typeStarts(type, "order.") ||
        typeStarts(type, "kitchen.") ||
        typeStarts(type, "packing.") ||
        typeStarts(type, "delivery.")
    );
}

/** @param {Record<string, unknown>|null|undefined} payload */
export function matchPacking(payload) {
    const { context, type } = parts(payload);
    if (context === "packing") {
        return true;
    }
    return typeStarts(type, "kitchen.ticket_completed") || typeStarts(type, "packing.");
}

/** @param {Record<string, unknown>|null|undefined} payload */
export function matchTopbarReady(payload) {
    const { context, type } = parts(payload);
    return (
        context === "packing" ||
        type.includes("ticket_completed") ||
        type.includes("fully_packed")
    );
}

/** @param {Record<string, unknown>|null|undefined} payload */
export function matchQueue(payload) {
    const { context, type } = parts(payload);
    if (context === "kitchen") {
        return true;
    }
    return (
        type === "order.confirmed.kitchen" ||
        type === "order.lines_changed" ||
        type === "order.cancelled" ||
        typeStarts(type, "kitchen.ticket_") ||
        type === "kitchen.line_done"
    );
}

/**
 * @param {number|string|null|undefined} currentOrderId
 * @returns {(payload: Record<string, unknown>|null|undefined) => boolean}
 */
export function matchTicketForOrder(currentOrderId) {
    return (payload) => {
        if (currentOrderId == null || currentOrderId === "") {
            return false;
        }
        if (!payload || typeof payload !== "object") {
            return false;
        }
        if (Number(payload.order_id) !== Number(currentOrderId)) {
            return false;
        }
        const type = String(payload.type || "");
        return (
            type === "kitchen.line_done" ||
            type === "order.lines_changed" ||
            type === "order.note_added"
        );
    };
}

/** @param {Record<string, unknown>|null|undefined} payload */
export function matchLogistics(payload) {
    const { type } = parts(payload);
    return (
        typeStarts(type, "delivery.") ||
        type === "packing.order_fully_packed" ||
        type === "order.cancelled" ||
        type === "order.picked_up"
    );
}

/** @param {Record<string, unknown>|null|undefined} payload */
export function matchAssembleReady(payload) {
    const { type } = parts(payload);
    return (
        type === "packing.order_fully_packed" ||
        type === "kitchen.ticket_completed" ||
        type === "order.cancelled"
    );
}

/** @param {Record<string, unknown>|null|undefined} payload */
export function matchDeliveries(payload) {
    const { type } = parts(payload);
    return typeStarts(type, "delivery.");
}

/**
 * @param {number|string|null|undefined} currentSheetId
 * @returns {(payload: Record<string, unknown>|null|undefined) => boolean}
 */
export function matchCourierSheet(currentSheetId) {
    return (payload) => {
        if (currentSheetId == null || currentSheetId === "") {
            return false;
        }
        if (!payload || typeof payload !== "object") {
            return false;
        }
        if (Number(payload.route_sheet_id) !== Number(currentSheetId)) {
            return false;
        }
        const type = String(payload.type || "");
        return (
            type === "delivery.sheet_taken" ||
            type === "delivery.stop_settled" ||
            type === "order.note_added"
        );
    };
}
