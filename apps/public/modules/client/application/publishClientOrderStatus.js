import { formatOrderStatusRu } from "./orderDisplay.js";
import { useOrderStore } from "../store/orderStore.js";
import { useUserStore } from "../store/userStore.js";

/** Антидубль Echo + client.push (один publish на order_id+status). */
const DEDUPE_MS = 2000;
/** Debounce refetch — не затирать hint синхронным stale ответом. */
const FETCH_DEBOUNCE_MS = 400;

/** @type {string} */
let lastKey = "";
/** @type {number} */
let lastAt = 0;
/** @type {ReturnType<typeof setTimeout>|null} */
let fetchTimer = null;

/**
 * @param {ReturnType<typeof useOrderStore>} orderStore
 */
function scheduleFetchOrders(orderStore) {
    if (fetchTimer != null) {
        clearTimeout(fetchTimer);
    }
    fetchTimer = setTimeout(() => {
        fetchTimer = null;
        void orderStore.fetchOrders().catch(() => {});
    }, FETCH_DEBOUNCE_MS);
}

/**
 * Единая точка статуса заказа для Echo и Web Push.
 * Hint + pulse сразу; fetchOrders debounced + merge по rank в store.
 *
 * @param {{ info: (msg: string, opts?: object) => void }} toast
 * @param {{ orderId?: number|string|null, order_id?: number|string|null, status?: string|null, number?: string|null }} payload
 * @returns {boolean} true если событие принято (не отфильтровано dedupe / guest / stale rank)
 */
export function publishClientOrderStatus(toast, payload) {
    const orderId = Number(payload?.orderId ?? payload?.order_id);
    const status = String(payload?.status || "");
    const number = String(payload?.number || "").trim();
    const key = `${Number.isFinite(orderId) ? orderId : 0}:${status}`;
    const now = Date.now();
    if (key === lastKey && now - lastAt < DEDUPE_MS) {
        return false;
    }
    lastKey = key;
    lastAt = now;

    const userStore = useUserStore();
    if (!userStore.token || !userStore.profile?.id) {
        return false;
    }

    const orderStore = useOrderStore();
    const applied = orderStore.applyOrderStatusHint({
        orderId,
        status,
        number,
    });
    if (!applied) {
        return false;
    }

    orderStore.bumpStatusPulse();
    scheduleFetchOrders(orderStore);

    if (typeof toast?.info === "function") {
        const label = status ? formatOrderStatusRu(status) : "Статус обновлён";
        const title = number ? `Заказ ${number}` : "Заказ";
        toast.info(`${title}: ${label}`);
    }

    return true;
}

/** @deprecated используй publishClientOrderStatus */
export function showClientOrderStatusToastOnce(toast, payload) {
    return publishClientOrderStatus(toast, payload);
}
