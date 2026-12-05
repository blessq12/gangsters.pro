import { deletePushSubscription } from "../../api/push.js";

const STORAGE_ENDPOINT_KEY = "bo-push-endpoint";
const REVOKE_TIMEOUT_MS = 1500;

export function rememberPushEndpoint(endpoint) {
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

export function rememberedPushEndpoint() {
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
        setTimeout(() => reject(new Error("push revoke timeout")), ms);
    });
}

/**
 * Unsubscribe через уже известные registrations — без голого ready.
 */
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

    if (!Array.isArray(registrations) || registrations.length === 0) {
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
            /* best-effort per registration */
        }
    }
}

/**
 * DELETE подписки на сервере + unsubscribe в браузере (best-effort, с таймаутом).
 * Не блокирует logout дольше REVOKE_TIMEOUT_MS.
 */
export async function revokePushSubscriptionOnLogout() {
    const run = async () => {
        const endpoint = rememberedPushEndpoint();
        try {
            if (endpoint) {
                await deletePushSubscription(endpoint);
            }
        } catch {
            /* logout не блокируем */
        }

        await unsubscribeBrowserPush();
        rememberPushEndpoint("");
    };

    try {
        await Promise.race([run(), timeoutReject(REVOKE_TIMEOUT_MS)]);
    } catch {
        rememberPushEndpoint("");
    }
}
