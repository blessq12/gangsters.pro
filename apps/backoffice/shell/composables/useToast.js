import { reactive } from "vue";

/** Успех: автоскрытие. */
const SUCCESS_TIMEOUT_MS = 4000;
/**
 * Ошибка: только ручное закрытие (крестик / клик по плашке).
 * Автотаймер не ставим — длинные тексты ошибок нельзя «прощёлкивать» за 4s.
 */
const ERROR_TIMEOUT_MS = 0;

const MAX_VISIBLE = 3;

/** @typedef {'orders'|'packing'|'kitchen'|'delivery'|'system'} ToastContext */

/** @type {ReadonlySet<ToastContext>} */
const CONTEXTS = new Set(["orders", "packing", "kitchen", "delivery", "system"]);

const state = reactive({
    /** @type {{id: number, variant: 'success'|'error', message: string, context: ToastContext}[]} */
    items: [],
});

let seq = 0;

/**
 * @typedef {{ remaining: number, startedAt: number, timerId: ReturnType<typeof setTimeout>|null, paused: boolean }} ToastTimer
 */

/** @type {Map<number, ToastTimer>} */
const timers = new Map();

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
 * @param {number} id
 */
function clearTimer(id) {
    const entry = timers.get(id);
    if (!entry) {
        return;
    }
    if (entry.timerId != null) {
        clearTimeout(entry.timerId);
    }
    timers.delete(id);
}

/**
 * @param {number} id
 * @param {number} ms
 */
function scheduleDismiss(id, ms) {
    clearTimer(id);
    if (ms <= 0) {
        return;
    }
    const startedAt = Date.now();
    const timerId = setTimeout(() => {
        dismiss(id);
    }, ms);
    timers.set(id, {
        remaining: ms,
        startedAt,
        timerId,
        paused: false,
    });
}

/**
 * @param {number} id
 */
function dismiss(id) {
    clearTimer(id);
    const idx = state.items.findIndex((item) => item.id === id);
    if (idx >= 0) {
        state.items.splice(idx, 1);
    }
}

/**
 * @param {'success'|'error'} variant
 * @param {string} message
 * @param {{ context?: ToastContext, durationMs?: number }} [options]
 */
function push(variant, message, options = {}) {
    while (state.items.length >= MAX_VISIBLE) {
        dismiss(state.items[0].id);
    }
    const id = ++seq;
    const context = normalizeContext(options?.context);
    state.items.push({
        id,
        variant,
        message: String(message),
        context,
    });
    const defaultMs = variant === "error" ? ERROR_TIMEOUT_MS : SUCCESS_TIMEOUT_MS;
    const timeoutMs =
        typeof options?.durationMs === "number" && Number.isFinite(options.durationMs)
            ? Math.max(0, options.durationMs)
            : defaultMs;
    scheduleDismiss(id, timeoutMs);
}

/**
 * Пауза автоскрытия (hover). Для error с timeout 0 — no-op.
 * @param {number} id
 */
function pause(id) {
    const entry = timers.get(id);
    if (!entry || entry.paused || entry.remaining <= 0) {
        return;
    }
    if (entry.timerId != null) {
        clearTimeout(entry.timerId);
        entry.timerId = null;
    }
    entry.remaining = Math.max(0, entry.remaining - (Date.now() - entry.startedAt));
    entry.paused = true;
}

/**
 * Возобновление автоскрытия после pause.
 * @param {number} id
 */
function resume(id) {
    const entry = timers.get(id);
    if (!entry || !entry.paused) {
        return;
    }
    entry.paused = false;
    if (entry.remaining <= 0) {
        dismiss(id);
        return;
    }
    entry.startedAt = Date.now();
    entry.timerId = setTimeout(() => {
        dismiss(id);
    }, entry.remaining);
}

export function useToast() {
    return {
        items: state.items,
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
            push("success", message, options);
        },
        /**
         * @param {string} message
         * @param {{ context?: ToastContext, durationMs?: number }} [options]
         */
        error(message, options) {
            push("error", message, options);
        },
        dismiss,
        pause,
        resume,
    };
}
