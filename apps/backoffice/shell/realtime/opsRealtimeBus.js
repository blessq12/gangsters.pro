/**
 * Лёгкая шина soft-refresh для экранов после ops.notification.
 */

/** @typedef {(payload: Record<string, unknown>) => void} OpsListener */

/** @type {Set<OpsListener>} */
const listeners = new Set();

/**
 * @param {OpsListener} listener
 * @returns {() => void}
 */
export function onOpsNotification(listener) {
    listeners.add(listener);
    return () => {
        listeners.delete(listener);
    };
}

/**
 * @param {Record<string, unknown>} payload
 */
export function emitOpsNotification(payload) {
    for (const listener of listeners) {
        try {
            listener(payload);
        } catch {
            /* экран не должен ронять шину */
        }
    }
}
