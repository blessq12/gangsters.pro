import { useToast as useVueToast } from "vue-toastification";
import ToastMessage from "../components/ToastMessage.vue";
import { useAuthStore } from "../store/authStore.js";

/** Успех: автоскрытие. */
const SUCCESS_TIMEOUT_MS = 4000;

/** @typedef {'orders'|'packing'|'kitchen'|'delivery'|'system'} ToastContext */

/** @type {ReadonlySet<ToastContext>} */
const CONTEXTS = new Set(["orders", "packing", "kitchen", "delivery", "system"]);

/**
 * @param {unknown} value
 * @returns {ToastContext}
 */
function normalizeContext(value) {
    if (typeof value === "string" && CONTEXTS.has(/** @type {ToastContext} */ (value))) {
        return /** @type {ToastContext} */ (value);
    }
    return "system";
}

/**
 * @param {unknown} message
 */
function isAuthRequiredToast(message) {
    const text = String(message ?? "").trim().toLowerCase();
    return text.includes("требуется вход");
}

/**
 * Adapter: прежний API success/error → vue-toastification.
 * Call sites не трогаем.
 */
export function useToast() {
    const toast = useVueToast();

    /**
     * @param {'success'|'error'} variant
     * @param {string} message
     * @param {{ context?: ToastContext, durationMs?: number }} [options]
     */
    function push(variant, message, options = {}) {
        if (variant === "error" && isAuthRequiredToast(message)) {
            return undefined;
        }
        try {
            const auth = useAuthStore();
            if (auth.loggingOut && variant === "error") {
                return undefined;
            }
        } catch {
            /* store ещё не готов */
        }

        const context = normalizeContext(options?.context);
        const defaultMs = variant === "error" ? 0 : SUCCESS_TIMEOUT_MS;
        const rawMs =
            typeof options?.durationMs === "number" && Number.isFinite(options.durationMs)
                ? Math.max(0, options.durationMs)
                : defaultMs;
        /** @type {number|false} */
        const timeout = rawMs <= 0 ? false : rawMs;

        return toast(
            {
                component: ToastMessage,
                props: {
                    message: String(message),
                    context,
                    variant,
                },
            },
            {
                type: variant,
                timeout,
                icon: false,
                closeOnClick: true,
                pauseOnHover: true,
            },
        );
    }

    return {
        /**
         * @param {'success'|'error'} variant
         * @param {string} message
         * @param {{ context?: ToastContext, durationMs?: number }} [options]
         */
        push,
        /**
         * @param {string} message
         * @param {{ context?: ToastContext, durationMs?: number }} [options]
         */
        success(message, options) {
            return push("success", message, options);
        },
        /**
         * @param {string} message
         * @param {{ context?: ToastContext, durationMs?: number }} [options]
         */
        error(message, options) {
            return push("error", message, options);
        },
        /**
         * @param {string|number} id
         */
        dismiss(id) {
            toast.dismiss(id);
        },
        /** Снести всю очередь (logout / 401). */
        clear() {
            toast.clear();
        },
    };
}
