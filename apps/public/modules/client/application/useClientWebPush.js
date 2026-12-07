import { watch } from "vue";
import { storeToRefs } from "pinia";
import { useToast } from "vue-toastification";
import { fetchVapidPublicKey, savePushSubscription } from "../../../api/push.js";
import { useUiStore } from "../../shell/store/uiStore.js";
import { useOrderStore } from "../store/orderStore.js";
import { useUserStore } from "../store/userStore.js";
import { publishClientOrderStatus } from "./publishClientOrderStatus.js";
import {
    rememberClientPushEndpoint,
    revokeClientPushSubscriptionOnLogout,
} from "../push/revokeClientPushSubscription.js";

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
 * @param {string} url
 */
function openProfileDockFromUrl(url) {
    try {
        const parsed = new URL(url, window.location.origin);
        const dock = parsed.searchParams.get("dock");
        if (dock === "profile" || dock === "orders") {
            const uiStore = useUiStore();
            if (uiStore.dockActiveId !== "profile") {
                uiStore.setDockActive("profile");
            }
        }
        if (parsed.searchParams.get("orderStrip") === "1") {
            void useOrderStore().focusActiveOrderStrip();
        }
    } catch {
        /* noop */
    }
}

/**
 * Подписка Web Push после login; DELETE на logout.
 * SW message: client.push (visible toast) / client.navigate (док ЛК).
 */
export function useClientWebPush() {
    const userStore = useUserStore();
    const { token, profile } = storeToRefs(userStore);
    const toast = useToast();

    let syncing = false;
    let messagesBound = false;

    function bindServiceWorkerMessages() {
        if (messagesBound || typeof navigator === "undefined" || !("serviceWorker" in navigator)) {
            return;
        }
        messagesBound = true;

        navigator.serviceWorker.addEventListener("message", (event) => {
            const data = event?.data;
            if (!data || typeof data !== "object") {
                return;
            }

            if (data.type === "client.navigate") {
                const url = String(data.url || "");
                if (url) {
                    openProfileDockFromUrl(url);
                    if (window.location.pathname + window.location.search !== url) {
                        window.history.replaceState({}, "", url);
                    }
                }
                return;
            }

            if (data.type !== "client.push") {
                return;
            }

            const payload = data.payload && typeof data.payload === "object" ? data.payload : {};
            try {
                publishClientOrderStatus(toast, {
                    orderId: payload.order_id,
                    status: payload.status,
                    number: payload.number,
                });
            } catch (err) {
                console.error("[client-web-push] publish failed", err);
            }
        });
    }

    async function ensureSubscription() {
        if (syncing) {
            return;
        }
        if (!token.value) {
            return;
        }
        const clientId = Number(profile.value?.id);
        if (!Number.isFinite(clientId) || clientId < 1) {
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
            rememberClientPushEndpoint(payload.endpoint);
        } catch (err) {
            if (import.meta.env.DEV) {
                console.warn("[client-web-push] subscribe failed", err);
            }
        } finally {
            syncing = false;
        }
    }

    bindServiceWorkerMessages();

    watch(
        [token, () => profile.value?.id],
        ([tok, id]) => {
            if (tok && Number(id) > 0) {
                void ensureSubscription();
            }
        },
        { immediate: true },
    );

    /** Deep link ?dock=profile при открытии из notification. */
    if (typeof window !== "undefined") {
        openProfileDockFromUrl(window.location.href);
    }

    return {
        ensureSubscription,
        revoke: revokeClientPushSubscriptionOnLogout,
    };
}

export { revokeClientPushSubscriptionOnLogout } from "../push/revokeClientPushSubscription.js";
