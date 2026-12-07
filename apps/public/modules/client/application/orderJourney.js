/**
 * Facade клиентского journey статуса заказа (не BO enum labels).
 */

/** @type {ReadonlySet<string>} */
export const TERMINAL_ORDER_STATUSES = Object.freeze(
    new Set(["delivered", "cancelled", "written_off"]),
);

/**
 * @param {string|null|undefined} status
 * @returns {boolean}
 */
export function isActiveOrderStatus(status) {
    const key = String(status || "").trim();
    if (!key) {
        return false;
    }
    return !TERMINAL_ORDER_STATUSES.has(key);
}

/**
 * @typedef {{ id: string, label: string, statuses: string[] }} OrderJourneyStep
 */

/**
 * @param {string|null|undefined} deliveryMethod
 * @returns {OrderJourneyStep[]}
 */
export function getOrderJourneySteps(deliveryMethod) {
    const pickup = String(deliveryMethod || "") === "pickup";

    if (pickup) {
        return [
            { id: "accepted", label: "Принят", statuses: ["new", "preorder", "confirmed"] },
            { id: "cooking", label: "Готовим", statuses: ["preparing"] },
            {
                id: "pickup_ready",
                label: "Можно забирать",
                statuses: ["ready", "packed"],
            },
            { id: "done", label: "Готово", statuses: ["delivered"] },
        ];
    }

    return [
        { id: "accepted", label: "Принят", statuses: ["new", "preorder", "confirmed"] },
        { id: "cooking", label: "Готовим", statuses: ["preparing"] },
        { id: "packed", label: "Собран", statuses: ["ready", "packed"] },
        {
            id: "transit",
            label: "В пути",
            statuses: ["assigned_to_route", "in_transit"],
        },
        { id: "done", label: "Готово", statuses: ["delivered"] },
    ];
}

/**
 * @param {string|null|undefined} status
 * @param {string|null|undefined} deliveryMethod
 * @returns {number} индекс ступени; -1 если terminal cancel/write-off или неизвестно вне трека
 */
export function resolveOrderJourneyStepIndex(status, deliveryMethod) {
    const key = String(status || "").trim();
    if (!key) {
        return 0;
    }
    if (key === "cancelled" || key === "written_off") {
        return -1;
    }

    const steps = getOrderJourneySteps(deliveryMethod);
    for (let i = 0; i < steps.length; i += 1) {
        if (steps[i].statuses.includes(key)) {
            return i;
        }
    }

    // неизвестный non-terminal — считаем «принят»
    if (isActiveOrderStatus(key)) {
        return 0;
    }

    return -1;
}

/**
 * @param {string|null|undefined} status
 * @param {string|null|undefined} deliveryMethod
 * @returns {string}
 */
export function formatOrderJourneyStepRu(status, deliveryMethod) {
    const steps = getOrderJourneySteps(deliveryMethod);
    const index = resolveOrderJourneyStepIndex(status, deliveryMethod);
    if (index < 0 || index >= steps.length) {
        return "";
    }
    return steps[index].label;
}

/**
 * Доля заполнения progress-bar strip (0…100).
 * percent = index < 0 ? 0 : ((index + 1) / steps.length) * 100
 *
 * @param {string|null|undefined} status
 * @param {string|null|undefined} deliveryMethod
 * @returns {number}
 */
export function progressPercentForOrderStatus(status, deliveryMethod) {
    const steps = getOrderJourneySteps(deliveryMethod);
    if (!steps.length) {
        return 0;
    }
    const index = resolveOrderJourneyStepIndex(status, deliveryMethod);
    if (index < 0) {
        return 0;
    }
    return ((index + 1) / steps.length) * 100;
}

/**
 * @param {unknown} createdAt
 * @returns {number}
 */
function orderRecencyTs(createdAt) {
    if (!createdAt) {
        return 0;
    }
    const ts = new Date(createdAt).getTime();
    return Number.isFinite(ts) ? ts : 0;
}

/**
 * Один незавершённый заказ; tie-break по свежести, затем id.
 *
 * @param {Array<Record<string, unknown>>|null|undefined} orders
 * @returns {Record<string, unknown>|null}
 */
export function pickActiveOrder(orders) {
    const list = Array.isArray(orders) ? orders : [];
    const active = list.filter((order) => isActiveOrderStatus(order?.status));
    if (!active.length) {
        return null;
    }

    active.sort((a, b) => {
        const byTime = orderRecencyTs(b?.created_at) - orderRecencyTs(a?.created_at);
        if (byTime !== 0) {
            return byTime;
        }
        return Number(b?.id || 0) - Number(a?.id || 0);
    });

    return active[0] ?? null;
}
