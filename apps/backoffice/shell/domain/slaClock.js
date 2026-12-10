/**
 * Отображение SLA-счётчиков (order/ticket remaining) в BO UI.
 */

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
    const total = Math.abs(Math.trunc(n));
    const hours = Math.floor(total / 3600);
    const minutes = Math.floor((total % 3600) / 60);
    const secs = total % 60;
    const pad = (value) => String(value).padStart(2, "0");
    const body =
        hours > 0 ? `${hours}:${pad(minutes)}:${pad(secs)}` : `${minutes}:${pad(secs)}`;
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