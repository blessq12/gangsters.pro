import { deletePushSubscription } from "../../../api/push.js";

const STORAGE_ENDPOINT_KEY = "public-push-endpoint";
const REVOKE_TIMEOUT_MS = 1500;

export function rememberClientPushEndpoint(endpoint) {
    try {
        if (endpoint) {
            localStorage.setItem(STORAGE_ENDPOINT_KEY, endpoint);
        } else {
            localStorage.removeItem(STORAGE_ENDPOINT_KEY);
        }
    } catch {
        /* noop */
    }
}

export function rememberedClientPushEndpoint() {
    try {
        return localStorage.getItem(STORAGE_ENDPOINT_KEY) || "";
    } catch {
        return "";
    }
}

/**
 * @param {number} ms
 * @returns {Promise<never>}
 */
function timeoutReject(ms) {
    return new Promise((_, reject) => {
        setTimeout(() => reject(new Error("client push revoke timeout")), ms);
    });
}

async function unsubscribeBrowserPush() {
    if (!("serviceWorker" in navigator)) {
        return;
    }

    let registrations = [];
    try {
        registrations = await navigator.serviceWorker.getRegistrations();
    } catch {
        return;
    }

    for (const registration of registrations) {
        try {
            if (!registration?.pushManager) {
                continue;
            }
            const subscription = await registration.pushManager.getSubscription();
            if (subscription) {
                await subscription.unsubscribe();
            }
        } catch {
            /* best-effort */
        }
    }
}

/**
 * DELETE подписки + unsubscribe в браузере (best-effort, с таймаутом).
 */
export async function revokeClientPushSubscriptionOnLogout() {
    const run = async () => {
        const endpoint = rememberedClientPushEndpoint();
        try {
            if (endpoint) {
                await deletePushSubscription(endpoint);
            }
        } catch {
            /* logout не блокируем */
        }

        await unsubscribeBrowserPush();
        rememberClientPushEndpoint("");
    };

    try {
        await Promise.race([run(), timeoutReject(REVOKE_TIMEOUT_MS)]);
    } catch {
        rememberClientPushEndpoint("");
    }
}
