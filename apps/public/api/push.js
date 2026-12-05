import { http } from "../http/transport.js";

export async function fetchVapidPublicKey() {
    const response = await http.get("/push/vapid-public-key");
    return response.data;
}

/**
 * @param {{
 *   endpoint: string,
 *   keys: { p256dh: string, auth: string },
 *   content_encoding?: string,
 * }} subscription
 */
export async function savePushSubscription(subscription) {
    const response = await http.post("/push/subscriptions", subscription);
    return response.data;
}

/** @param {string} endpoint */
export async function deletePushSubscription(endpoint) {
    const response = await http.delete("/push/subscriptions", { data: { endpoint } });
    return response.data;
}
