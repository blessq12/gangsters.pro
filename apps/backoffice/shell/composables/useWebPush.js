import { watch } from "vue";
import { storeToRefs } from "pinia";
import { useAuthStore } from "../store/authStore.js";
import { fetchVapidPublicKey, savePushSubscription } from "../../api/push.js";
import {
    rememberPushEndpoint,
    revokePushSubscriptionOnLogout,
} from "../push/revokePushSubscription.js";

/**
 * @param {string} base64Url
 * @returns {Uint8Array}
 */
function urlBase64ToUint8Array(base64Url) {
    const padding = "=".repeat((4 - (base64Url.length % 4)) % 4);
    const base64 = (base64Url + padding).replace(/-/g, "+").replace(/_/g, "/");
    const raw = atob(base64);
    const output = new Uint8Array(raw.length);
    for (let i = 0; i < raw.length; i += 1) {
        output[i] = raw.charCodeAt(i);
    }
    return output;
}

/**
 * @param {PushSubscription} subscription
 */
function subscriptionPayload(subscription) {
    const json = subscription.toJSON();
    return {
        endpoint: String(json.endpoint || ""),
        keys: {
            p256dh: String(json.keys?.p256dh || ""),
            auth: String(json.keys?.auth || ""),
        },
        content_encoding: "aesgcm",
    };
}

const BO_SW_SCRIPT = "/pwa/backoffice/sw.js";
const BO_SW_SCOPE = "/backoffice";

/**
 * Dual-SW на origin (public scope `/` + BO `/backoffice`).
 * `serviceWorker.ready` может вернуть public registration — push уйдёт не в тот SW.
 *
 * @returns {Promise<ServiceWorkerRegistration|null>}
 */
async function resolveBackofficeRegistration() {
    if (!("serviceWorker" in navigator)) {
        return null;
    }

    try {
        const existing = await navigator.serviceWorker.getRegistration(BO_SW_SCOPE);
        if (existing?.active || existing?.waiting || existing?.installing) {
            return existing;
        }
    } catch {
        /* fall through to register */
    }

    try {
        return await navigator.serviceWorker.register(BO_SW_SCRIPT, { scope: BO_SW_SCOPE });
    } catch (err) {
        if (import.meta.env.DEV) {
            console.warn("[web-push] BO SW register failed", err);
        }
        return null;
    }
}

/**
 * Подписка Web Push после login; DELETE на logout.
 * Только backoffice PWA.
 *
 * 1) Не слать push до конца auth-гейтов (PIN / select-panel / роль).
 * 2) 401 на /push/* в transport не вызывает unauthorizedHandler (side-effect).
 * 3) Подписка только на BO SW registration (не public).
 */
export function useWebPush() {
    const auth = useAuthStore();
    const { bootstrapped, isAuthenticated, needsPinSetup, needsPanelSelect, role } =
        storeToRefs(auth);

    let syncing = false;

    function authGatesPassed() {
        return (
            bootstrapped.value &&
            isAuthenticated.value &&
            !needsPinSetup.value &&
            !needsPanelSelect.value &&
            Boolean(role.value)
        );
    }

    async function ensureSubscription() {
        if (syncing) {
            return;
        }
        if (!authGatesPassed()) {
            return;
        }
        if (!("serviceWorker" in navigator) || !("PushManager" in window)) {
            return;
        }
        if (!window.isSecureContext) {
            return;
        }

        syncing = true;
        try {
            const permission = await Notification.requestPermission();
            if (permission !== "granted") {
                return;
            }

            const { public_key: publicKey } = await fetchVapidPublicKey();
            if (!publicKey) {
                return;
            }

            const registration = await resolveBackofficeRegistration();
            if (!registration?.pushManager) {
                return;
            }

            let subscription = await registration.pushManager.getSubscription();
            if (!subscription) {
                subscription = await registration.pushManager.subscribe({
                    userVisibleOnly: true,
                    applicationServerKey: urlBase64ToUint8Array(publicKey),
                });
            }

            const payload = subscriptionPayload(subscription);
            if (!payload.endpoint || !payload.keys.p256dh || !payload.keys.auth) {
                return;
            }

            await savePushSubscription(payload);
            rememberPushEndpoint(payload.endpoint);
        } catch (err) {
            if (import.meta.env.DEV) {
                console.warn("[web-push] subscribe failed", err);
            }
        } finally {
            syncing = false;
        }
    }

    watch(
        [bootstrapped, isAuthenticated, needsPinSetup, needsPanelSelect, role],
        () => {
            if (authGatesPassed()) {
                ensureSubscription();
            }
        },
        { immediate: true },
    );

    return {
        ensureSubscription,
        revoke: revokePushSubscriptionOnLogout,
    };
}

export { revokePushSubscriptionOnLogout } from "../push/revokePushSubscription.js";
