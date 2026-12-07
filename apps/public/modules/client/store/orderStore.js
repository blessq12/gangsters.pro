import { defineStore } from "pinia";
import { fetchOrdersRequest } from "../../../api/client";
import { formatOrderNumber, formatOrderStatusRu } from "../application/orderDisplay.js";
import { isActiveOrderStatus, pickActiveOrder } from "../application/orderJourney.js";
import {
    applyStatusHintsToOrders,
    isIncomingStatusPreferred,
} from "../application/orderStatusRank.js";
import { useUserStore } from "./userStore.js";

/**
 * @param {Record<string, unknown>|null|undefined} order
 */
function toActiveOrderUi(order) {
    if (!order) {
        return null;
    }
    const status = String(order.status || "");
    const deliveryMethod =
        order.delivery && typeof order.delivery === "object"
            ? String(order.delivery.method || "") || null
            : null;

    return {
        id: Number(order.id) || null,
        number: formatOrderNumber(order),
        status,
        statusLabel: formatOrderStatusRu(status),
        deliveryMethod,
        createdAt: order.created_at ?? null,
    };
}

export const useOrderStore = defineStore("order", {
    state: () => ({
        orders: [],
        loading: {
            list: false,
        },
        error: {
            list: null,
        },
        /** Timestamp последнего pulse (лёгкая подсветка strip). */
        statusPulseAt: 0,
        /**
         * Optimistic status из Echo/Push до подтверждения API.
         * @type {Record<string, { status: string, at: number, number?: string|null }>}
         */
        statusHintByOrderId: {},
    }),
    getters: {
        /**
         * Сводка по всем заказам клиента из загруженного списка API (любой статус).
         */
        clientOrderStats(state) {
            const list = Array.isArray(state.orders) ? state.orders : [];
            let totalOrderSpendRubles = 0;
            let lastOrderAt = null;

            for (const o of list) {
                const t = Number(o.total);
                if (!Number.isNaN(t)) {
                    totalOrderSpendRubles += t;
                }
                const ca = o.created_at;
                if (ca) {
                    const cur = new Date(ca).getTime();
                    if (!lastOrderAt || cur > new Date(lastOrderAt).getTime()) {
                        lastOrderAt = ca;
                    }
                }
            }

            const count = list.length;

            return {
                count,
                totalOrderSpendRubles,
                lastOrderAt,
                averageOrderRubles: count
                    ? Math.round((totalOrderSpendRubles / count) * 100) / 100
                    : 0,
            };
        },

        /**
         * Active order только при живой client-сессии.
         * @returns {ReturnType<typeof toActiveOrderUi>}
         */
        activeOrderUi() {
            const userStore = useUserStore();
            if (!userStore.token || !userStore.profile?.id) {
                return null;
            }
            return toActiveOrderUi(pickActiveOrder(this.orders));
        },

        orderStatusStripVisible() {
            return Boolean(this.activeOrderUi);
        },
    },
    actions: {
        /**
         * Merge с statusHintByOrderId — stale API не откатывает optimistic status.
         * @param {unknown} orders
         */
        setOrders(orders) {
            const serverList = Array.isArray(orders) ? orders : [];
            const merged = applyStatusHintsToOrders(serverList, this.statusHintByOrderId);
            this.orders = merged.orders;
            this.statusHintByOrderId = merged.hints;
        },

        resetClientOrders() {
            this.orders = [];
            this.error.list = null;
            this.statusPulseAt = 0;
            this.statusHintByOrderId = {};
        },

        bumpStatusPulse() {
            this.statusPulseAt = Date.now();
        },

        /**
         * Патч статуса из realtime/push. Игнор, если incoming старше текущего/hint.
         * @param {{ orderId?: number|string|null, order_id?: number|string|null, status?: string|null, number?: string|null }} payload
         * @returns {boolean}
         */
        applyOrderStatusHint(payload) {
            const orderId = Number(payload?.orderId ?? payload?.order_id);
            const status = String(payload?.status || "").trim();
            const number = String(payload?.number || "").trim();
            if (!status || !Number.isFinite(orderId) || orderId < 1) {
                return false;
            }

            const key = String(orderId);
            const existingHint = this.statusHintByOrderId[key];
            const idx = this.orders.findIndex((o) => Number(o?.id) === orderId);
            const currentStatus =
                existingHint?.status || (idx >= 0 ? String(this.orders[idx]?.status || "") : "");

            if (currentStatus && !isIncomingStatusPreferred(currentStatus, status)) {
                return false;
            }

            this.statusHintByOrderId = {
                ...this.statusHintByOrderId,
                [key]: {
                    status,
                    at: Date.now(),
                    number: number || existingHint?.number || null,
                },
            };

            if (idx >= 0) {
                const prev = this.orders[idx];
                this.orders.splice(idx, 1, {
                    ...prev,
                    status,
                    number: number || prev.number,
                });
                return true;
            }

            if (isActiveOrderStatus(status)) {
                this.orders = [
                    {
                        id: orderId,
                        number: number || null,
                        status,
                        created_at: new Date().toISOString(),
                        delivery: { method: null },
                    },
                    ...this.orders,
                ];
            }

            return true;
        },

        async fetchOrders() {
            this.loading.list = true;
            this.error.list = null;

            try {
                const data = await fetchOrdersRequest();

                const orders = Array.isArray(data?.data ?? data) ? (data.data ?? data) : [];
                this.setOrders(orders);

                return this.orders;
            } catch (e) {
                console.error("Failed to fetch orders", e);
                this.error.list =
                    e?.response?.data?.message || "Не удалось загрузить заказы. Попробуйте позже.";
                throw e;
            } finally {
                this.loading.list = false;
            }
        },

        /**
         * Success «Следить»: refetch + pulse strip (без expand).
         */
        async focusActiveOrderStrip() {
            const userStore = useUserStore();
            if (!userStore.token) {
                return null;
            }
            try {
                await this.fetchOrders();
            } catch {
                /* strip покажет то, что уже в store */
            }
            if (this.activeOrderUi) {
                this.bumpStatusPulse();
            }
            return this.activeOrderUi;
        },
    },
});
