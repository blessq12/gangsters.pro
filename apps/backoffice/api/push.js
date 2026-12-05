import { request } from "../http/transport.js";

export function fetchVapidPublicKey() {
    return request("GET", "/push/vapid-public-key");
}

/**
 * @param {{
 *   endpoint: string,
 *   keys: { p256dh: string, auth: string },
 *   content_encoding?: string,
 * }} subscription
 */
export function savePushSubscription(subscription) {
    return request("POST", "/push/subscriptions", subscription);
}

/** @param {string} endpoint */
export function deletePushSubscription(endpoint) {
    return request("DELETE", "/push/subscriptions", { endpoint });
}
