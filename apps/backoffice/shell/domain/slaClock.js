/**
 * Отображение SLA-счётчиков (order/ticket remaining) в BO UI.
 */

/** Интервал живого отсчёта (мс). */
export const SLA_TICK_MS = 1000;

/** Порог warn/danger в секундах (10 мин). */
const URGENCY_SECONDS = 10 * 60;

/**
 * @param {number} value
 * @returns {string}
 */
function pad2(value) {
    return String(value).padStart(2, "0");
}

/**
 * Минуты:секунды с обратным ходом. Просрочка — префикс −.
 * @param {number|null|undefined} seconds
 */
export function formatSlaRemaining(seconds) {
    if (seconds === null || seconds === undefined) {
        return "";
    }
    const n = Number(seconds);
    if (!Number.isFinite(n)) {
        return "";
    }
    const overdue = n < 0;
    const abs = Math.abs(Math.trunc(n));
    const minutes = Math.floor(abs / 60);
    const secs = abs % 60;
    const body = `${minutes}:${pad2(secs)}`;
    return overdue ? `−${body}` : body;
}

/**
 * Тон countdown-chip: ok | warn | danger.
 * @param {number|null|undefined} remainingSeconds
 * @param {boolean} overdue
 * @returns {'ok'|'warn'|'danger'}
 */
export function slaCountdownTone(remainingSeconds, overdue) {
    if (overdue) {
        return "danger";
    }
    if (remainingSeconds != null && remainingSeconds <= URGENCY_SECONDS) {
        return remainingSeconds <= 0 ? "danger" : "warn";
    }
    return "ok";
}

/**
 * @deprecated Используй slaCountdownTone + SlaCountdownChip.
 * Tailwind-класс срочности: ≤10 мин или overdue — как прочий красный акцент в BO.
 * @param {number|null|undefined} remainingSeconds
 * @param {boolean} overdue
 */
export function slaUrgencyClass(remainingSeconds, overdue) {
    const tone = slaCountdownTone(remainingSeconds, overdue);
    switch (tone) {
        case "danger":
            return "text-red-300";
        case "warn":
            return "text-amber-200";
        case "ok":
            return "";
        default: {
            const _exhaustive = /** @type {never} */ (tone);
            return _exhaustive;
        }
    }
}
