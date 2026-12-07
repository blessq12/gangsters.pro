import { watch } from "vue";
import { useToast } from "vue-toastification";
import { storeToRefs } from "pinia";
import {
    disconnectEcho,
    getEcho,
    isRealtimeConfigured,
} from "../../../realtime/echo.js";
import { publishClientOrderStatus } from "./publishClientOrderStatus.js";
import { useOrderStore } from "../store/orderStore.js";
import { useUserStore } from "../store/userStore.js";

const EVENT_NAME = ".client.order_status_changed";

/**
 * Подписка на private client.{id} при логине: toast + ActiveOrder strip + refresh.
 * Не рвём Echo, пока ждём profile.id; re-join только при смене канала.
 */
export function useClientOrderRealtime() {
    const userStore = useUserStore();
    const orderStore = useOrderStore();
    const { profile, token } = storeToRefs(userStore);
    const toast = useToast();

    /** @type {string|null} */
    let joined = null;

    function leave() {
        if (joined) {
            console.log("[client-realtime] leave", joined);
        }
        const echo = getEcho();
        if (echo && joined) {
            try {
                echo.leave(joined);
            } catch {
                /* noop */
            }
        }
        joined = null;
    }

    function subscribe() {
        if (!token.value) {
            leave();
            disconnectEcho();
            return;
        }

        const clientId = Number(profile.value?.id);
        if (!Number.isFinite(clientId) || clientId < 1) {
            // Ждём профиль — не disconnectEcho (сокет живёт).
            console.warn("[client-realtime] skip: no clientId, fetch profile");
            void userStore.fetchClientProfile().catch(() => {});
            return;
        }

        if (!isRealtimeConfigured()) {
            console.warn("[client-realtime] skip: reverb not configured");
            return;
        }

        const name = `client.${clientId}`;
        if (joined === name) {
            return;
        }

        leave();

        const echo = getEcho();
        if (!echo) {
            console.warn("[client-realtime] skip: echo null");
            return;
        }

        console.log("[client-realtime] subscribe", name, EVENT_NAME);
        const channel = echo.private(name);
        try {
            channel.stopListening(EVENT_NAME);
        } catch {
            /* noop */
        }
        channel.listen(EVENT_NAME, (payload) => {
            console.log("[client-realtime] event", EVENT_NAME, payload);
            try {
                publishClientOrderStatus(toast, {
                    orderId: payload?.order_id,
                    status: payload?.status,
                    number: payload?.number,
                });
            } catch (err) {
                console.error("[client-realtime] publish failed", err);
            }
        });
        joined = name;
    }

    watch(
        [token, () => profile.value?.id],
        ([tok, id]) => {
            subscribe();
            if (tok && Number(id) > 0) {
                void orderStore.fetchOrders().catch(() => {});
            } else if (!tok) {
                orderStore.resetClientOrders();
            }
        },
        { immediate: true },
    );

    return {
        subscribe,
        teardown: () => {
            leave();
            disconnectEcho();
        },
    };
}
