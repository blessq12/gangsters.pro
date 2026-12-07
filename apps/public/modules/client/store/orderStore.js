import { defineStore } from "pinia";
import { fetchOrdersRequest } from "../../../api/client";
import { formatOrderNumber } from "../application/orderDisplay.js";
import {
    formatOrderJourneyStepRu,
    isActiveOrderStatus,
    pickActiveOrder,
} from "../application/orderJourney.js";
import { useUserStore } from "./userStore.js";

const TERMINAL_FLASH_MS = 4200;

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
        deliveryMethod,
        stepLabel: formatOrderJourneyStepRu(status, deliveryMethod),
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
        /** Развёрнутая полоска статуса над island. */
        stripExpanded: false,
        /** Timestamp последнего pulse (strip). */
        statusPulseAt: 0,
        /**
         * Короткий баннер terminal («Доставлен») после ухода active.
         * @type {{ number: string, label: string, until: number }|null}
         */
        terminalFlash: null,
        /** @type {ReturnType<typeof setTimeout>|null} */
        _terminalFlashTimer: null,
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

        /** Полоска видна: active или короткий terminal flash. */
        orderStatusStripVisible() {
            return Boolean(this.activeOrderUi || this.terminalFlash);
        },
    },
    actions: {
        setOrders(orders) {
            this.orders = Array.isArray(orders) ? orders : [];
            if (!pickActiveOrder(this.orders)) {
                this.stripExpanded = false;
            }
        },

        resetClientOrders() {
            if (this._terminalFlashTimer != null) {
                clearTimeout(this._terminalFlashTimer);
                this._terminalFlashTimer = null;
            }
            this.orders = [];
            this.error.list = null;
            this.stripExpanded = false;
            this.statusPulseAt = 0;
            this.terminalFlash = null;
        },

        setStripExpanded(value) {
            this.stripExpanded = Boolean(value);
        },

        bumpStatusPulse() {
            this.statusPulseAt = Date.now();
        },

        /**
         * Патч статуса из realtime/push до refetch.
         * @param {{ orderId?: number|string|null, order_id?: number|string|null, status?: string|null, number?: string|null }} payload
         */
        applyOrderStatusHint(payload) {
            const orderId = Number(payload?.orderId ?? payload?.order_id);
            const status = String(payload?.status || "").trim();
            const number = String(payload?.number || "").trim();
            if (!status || !Number.isFinite(orderId) || orderId < 1) {
                return;
            }

            const idx = this.orders.findIndex((o) => Number(o?.id) === orderId);
            if (idx >= 0) {
                const prev = this.orders[idx];
                this.orders.splice(idx, 1, {
                    ...prev,
                    status,
                    number: number || prev.number,
                });
            } else if (isActiveOrderStatus(status)) {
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

            if (!isActiveOrderStatus(status)) {
                this.showTerminalFlash({
                    number: number || formatOrderNumber({ id: orderId, number }),
                    status,
                });
                this.stripExpanded = false;
            }
        },

        /**
         * @param {{ number: string, status: string }} opts
         */
        showTerminalFlash({ number, status }) {
            if (this._terminalFlashTimer != null) {
                clearTimeout(this._terminalFlashTimer);
                this._terminalFlashTimer = null;
            }

            const label =
                status === "delivered"
                    ? "Доставлен"
                    : status === "cancelled"
                      ? "Отменён"
                      : status === "written_off"
                        ? "Закрыт"
                        : "Завершён";

            this.terminalFlash = {
                number: number || "Заказ",
                label,
                until: Date.now() + TERMINAL_FLASH_MS,
            };

            this._terminalFlashTimer = setTimeout(() => {
                this._terminalFlashTimer = null;
                this.terminalFlash = null;
            }, TERMINAL_FLASH_MS);
        },

        async fetchOrders() {
            this.loading.list = true;
            this.error.list = null;

            try {
                const data = await fetchOrdersRequest();

                const orders = Array.isArray(data?.data ?? data) ? (data.data ?? data) : [];
                this.setOrders(orders);

                return orders;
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
         * Success «Следить»: refetch + показать strip.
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
                this.stripExpanded = true;
                this.bumpStatusPulse();
            }
            return this.activeOrderUi;
        },
    },
});
