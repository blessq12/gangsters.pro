import { watch } from "vue";
import { useToast } from "vue-toastification";
import { storeToRefs } from "pinia";
import {
    disconnectEcho,
    getEcho,
    isRealtimeConfigured,
} from "../../../realtime/echo.js";
import { formatOrderStatusRu } from "./orderDisplay.js";
import { useOrderStore } from "../store/orderStore.js";
import { useUserStore } from "../store/userStore.js";

const EVENT_NAME = ".client.order_status_changed";

/**
 * Подписка на private client.{id} при логине: toast + refresh истории.
 * Без WebPush (follow-up).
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
        leave();

        if (!token.value) {
            console.warn("[client-realtime] skip: no token");
            disconnectEcho();
            return;
        }

        const clientId = Number(profile.value?.id);
        if (!Number.isFinite(clientId) || clientId < 1) {
            console.warn("[client-realtime] skip: no clientId, fetch profile");
            void userStore.fetchClientProfile().catch(() => {});
            return;
        }

        if (!isRealtimeConfigured()) {
            console.warn("[client-realtime] skip: reverb not configured");
            return;
        }

        const echo = getEcho();
        if (!echo) {
            console.warn("[client-realtime] skip: echo null");
            return;
        }

        const name = `client.${clientId}`;
        console.log("[client-realtime] subscribe", name, EVENT_NAME);
        const channel = echo.private(name);
        // антидубль: повторный subscribe без stopListening копит handlers
        try {
            channel.stopListening(EVENT_NAME);
        } catch {
            /* noop */
        }
        channel.listen(EVENT_NAME, (payload) => {
            console.log("[client-realtime] event", EVENT_NAME, payload);
            const status = String(payload?.status || "");
            const number = String(payload?.number || "").trim();
            const label = status ? formatOrderStatusRu(status) : "Статус обновлён";
            const title = number ? `Заказ ${number}` : "Заказ";
            toast.info(`${title}: ${label}`);
            void orderStore.fetchOrders().catch(() => {});
        });
        joined = name;
    }

    watch([token, () => profile.value?.id], () => {
        subscribe();
    }, { immediate: true });

    return {
        subscribe,
        teardown: () => {
            leave();
            disconnectEcho();
        },
    };
}
