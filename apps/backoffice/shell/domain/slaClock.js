/**
 * Отображение SLA-счётчиков (order/ticket remaining) в BO UI.
 */

/** Интервал живого отсчёта (мс). */
export const SLA_TICK_MS = 1000;

/**
 * Целые минуты вверх по модулю (минимум 1, если есть ненулевые секунды).
 * @param {number} totalSeconds
 */
function absoluteMinutes(totalSeconds) {
    const abs = Math.abs(Math.trunc(totalSeconds));
    if (abs === 0) {
        return 0;
    }
    return Math.max(1, Math.ceil(abs / 60));
}

/** @param {number|null|undefined} seconds */
export function formatSlaRemaining(seconds) {
    if (seconds === null || seconds === undefined) {
        return "";
    }
    const n = Number(seconds);
    if (!Number.isFinite(n)) {
        return "";
    }
    const overdue = n < 0;
    const minutes = absoluteMinutes(n);
    const body = `${minutes} мин`;
    return overdue ? `−${body}` : body;
}

/**
 * Tailwind-класс срочности: ≤10 мин или overdue — как прочий красный акцент в BO.
 * @param {number|null|undefined} remainingSeconds
 * @param {boolean} overdue
 */
export function slaUrgencyClass(remainingSeconds, overdue) {
    if (overdue) {
        return "text-red-300";
    }
    if (remainingSeconds != null && remainingSeconds <= 10 * 60) {
        return "text-red-300";
    }
    return "";
}
