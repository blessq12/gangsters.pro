import { formatOrderStatusRu } from "./orderDisplay.js";

/** Антидубль Echo + client.push (один toast на order_id+status). */
const DEDUPE_MS = 2000;

/** @type {string} */
let lastKey = "";
/** @type {number} */
let lastAt = 0;

/**
 * @param {{ info: (msg: string) => void }} toast
 * @param {{ orderId?: number|string|null, status?: string|null, number?: string|null }} payload
 * @returns {boolean} true если toast показан
 */
export function showClientOrderStatusToastOnce(toast, payload) {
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

    const label = status ? formatOrderStatusRu(status) : "Статус обновлён";
    const title = number ? `Заказ ${number}` : "Заказ";
    toast.info(`${title}: ${label}`);
    return true;
}
