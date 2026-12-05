import { onMounted, onUnmounted } from "vue";
import { onOpsNotification } from "../realtime/opsRealtimeBus.js";

/**
 * Facade: debounce soft-refresh листинга по ops-шине.
 * Toast не трогает — только sync.
 *
 * @param {{
 *   match: (payload: Record<string, unknown>) => boolean,
 *   onSync: () => void,
 *   debounceMs?: number,
 * }} options
 * @returns {{ stop: () => void }}
 */
export function useOpsListSync({ match, onSync, debounceMs = 400 }) {
    /** @type {null | (() => void)} */
    let stopSub = null;
    /** @type {ReturnType<typeof setTimeout>|null} */
    let timer = null;

    function flush() {
        timer = null;
        onSync();
    }

    /**
     * @param {Record<string, unknown>} payload
     */
    function onPayload(payload) {
        if (typeof match !== "function" || !match(payload)) {
            return;
        }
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
    }

    onMounted(() => {
        stopSub = onOpsNotification(onPayload);
    });
    onUnmounted(stop);

    return { stop };
}
