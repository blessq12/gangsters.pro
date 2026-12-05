import { onMounted, onUnmounted } from "vue";
import { onOpsNotification } from "../realtime/opsRealtimeBus.js";

/**
 * @param {Record<string, unknown>|null|undefined} payload
 * @param {Set<number>} into
 */
function collectOrderIdsInto(payload, into) {
    if (!payload || typeof payload !== "object") {
        return;
    }
    const single = Number(payload.order_id);
    if (Number.isFinite(single) && single > 0) {
        into.add(single);
    }
    const rootIds = Array.isArray(payload.order_ids) ? payload.order_ids : [];
    for (const raw of rootIds) {
        const id = Number(raw);
        if (Number.isFinite(id) && id > 0) {
            into.add(id);
        }
    }
    const data = payload.data;
    if (data && typeof data === "object") {
        const nested = /** @type {Record<string, unknown>} */ (data).order_ids;
        if (Array.isArray(nested)) {
            for (const raw of nested) {
                const id = Number(raw);
                if (Number.isFinite(id) && id > 0) {
                    into.add(id);
                }
            }
        }
    }
}

/**
 * Facade: debounce soft-refresh листинга по ops-шине.
 * Toast не трогает — только sync.
 * За окно debounce копит order_ids (order_id + data.order_ids).
 *
 * @param {{
 *   match: (payload: Record<string, unknown>) => boolean,
 *   onSync: (payload?: Record<string, unknown>) => void,
 *   debounceMs?: number,
 * }} options
 * @returns {{ stop: () => void }}
 */
export function useOpsListSync({ match, onSync, debounceMs = 400 }) {
    /** @type {null | (() => void)} */
    let stopSub = null;
    /** @type {ReturnType<typeof setTimeout>|null} */
    let timer = null;
    /** @type {Record<string, unknown>|undefined} */
    let lastPayload = undefined;
    /** @type {Set<number>} */
    let pendingOrderIds = new Set();

    function flush() {
        timer = null;
        const base = lastPayload;
        lastPayload = undefined;
        const ids = [...pendingOrderIds];
        pendingOrderIds = new Set();

        if (!base && ids.length === 0) {
            onSync(undefined);
            return;
        }

        /** @type {Record<string, unknown>} */
        const payload = base && typeof base === "object" ? { ...base } : {};
        if (ids.length > 0) {
            payload.order_ids = ids;
        }
        onSync(payload);
    }

    /**
     * @param {Record<string, unknown>} payload
     */
    function onPayload(payload) {
        if (typeof match !== "function" || !match(payload)) {
            return;
        }
        lastPayload = payload;
        collectOrderIdsInto(payload, pendingOrderIds);
        if (timer != null) {
            clearTimeout(timer);
        }
        timer = setTimeout(flush, debounceMs);
    }

    function stop() {
        stopSub?.();
        stopSub = null;
        if (timer != null) {
            clearTimeout(timer);
            timer = null;
        }
        lastPayload = undefined;
        pendingOrderIds = new Set();
    }

    onMounted(() => {
        stopSub = onOpsNotification(onPayload);
    });
    onUnmounted(stop);

    return { stop };
}
