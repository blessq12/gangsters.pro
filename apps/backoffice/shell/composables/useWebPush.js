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

/**
 * Подписка Web Push после login; DELETE на logout.
 * Только backoffice PWA.
 *
 * Выбор: не слать push до завершения auth-гейтов (PIN / select-panel).
 * Иначе 401 от побочного subscribe сносит сессию → login/PIN посреди выбора панели.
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

            const registration = await navigator.serviceWorker.ready;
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
