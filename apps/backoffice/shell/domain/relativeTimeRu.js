/**
 * Относительное время для CRM-листингов (RU).
 */

/**
 * @param {number} n
 * @param {string} one
 * @param {string} few
 * @param {string} many
 */
export function pluralRu(n, one, few, many) {
    const abs = Math.abs(n) % 100;
    const n1 = abs % 10;
    if (abs > 10 && abs < 20) {
        return many;
    }
    if (n1 === 1) {
        return one;
    }
    if (n1 >= 2 && n1 <= 4) {
        return few;
    }
    return many;
}

/**
 * @param {string|null|undefined} iso
 * @param {number} [nowMs]
 * @returns {number|null}
 */
export function daysSince(iso, nowMs = Date.now()) {
    if (!iso) {
        return null;
    }
    const start = new Date(iso).getTime();
    if (!Number.isFinite(start)) {
        return null;
    }
    return Math.max(0, Math.floor((nowMs - start) / 86_400_000));
}

/**
 * «N дней с последнего заказа» / «сегодня» / «нет заказов».
 * @param {string|null|undefined} iso
 * @param {number} [nowMs]
 */
export function formatDaysSinceLastOrderRu(iso, nowMs = Date.now()) {
    if (!iso) {
        return "нет заказов";
    }
    const days = daysSince(iso, nowMs);
    if (days === null) {
        return "—";
    }
    if (days <= 0) {
        return "сегодня";
    }
    return `${days} ${pluralRu(days, "день", "дня", "дней")}`;
}

/**
 * Сколько прошло с регистрации (как membership в ЛК).
 * @param {string|null|undefined} iso
 * @param {number} [nowMs]
 */
export function formatSinceRegistrationRu(iso, nowMs = Date.now()) {
    if (!iso) {
        return "—";
    }
    const start = new Date(iso);
    if (Number.isNaN(start.getTime())) {
        return "—";
    }
    const now = new Date(nowMs);

    let months =
        (now.getFullYear() - start.getFullYear()) * 12 + (now.getMonth() - start.getMonth());
    if (now.getDate() < start.getDate()) {
        months -= 1;
    }
    if (months < 0) {
        months = 0;
    }

    if (months === 0) {
        const days = daysSince(iso, nowMs) ?? 0;
        if (days <= 0) {
            return "сегодня";
        }
        return `${days} ${pluralRu(days, "день", "дня", "дней")}`;
    }

    if (months < 12) {
        return `${months} ${pluralRu(months, "месяц", "месяца", "месяцев")}`;
    }

    const years = Math.floor(months / 12);
    const remMonths = months % 12;
    const yearsPart = `${years} ${pluralRu(years, "год", "года", "лет")}`;
    if (remMonths === 0) {
        return yearsPart;
    }
    return `${yearsPart} ${remMonths} ${pluralRu(remMonths, "месяц", "месяца", "месяцев")}`;
}
