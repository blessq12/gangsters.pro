/**
 * Политика российского мобильного номера.
 * Канон: +7 (XXX) XXX-XX-XX (согласовано с App\Domain\Client\ValueObject\PhoneNumber).
 */

/**
 * H — первая цифра национальных 10: не 7 и не 8 (иначе +7 (7xx…) / +7 (8xx…)).
 * Остальные слоты — стандартный #.
 */
export const RU_PHONE_MASKA_TOKENS = Object.freeze({
    H: { pattern: /[0-69]/ },
});

/** Маска Maska для опций Mask / `v-maska="options"` (токен H — не литерал). */
export const RU_PHONE_MASKA_PATTERN = "+7 (H##) ###-##-##";

/** Стабильные опции Maska: mask + tokens. Не класть сюда masked/unmasked. */
export const RU_PHONE_MASKA_OPTIONS = Object.freeze({
    mask: RU_PHONE_MASKA_PATTERN,
    tokens: RU_PHONE_MASKA_TOKENS,
});

/** @type {Readonly<{ required: string; incomplete: string }>} */
const RU_PHONE_MESSAGES = Object.freeze({
    required: "Введите номер телефона",
    incomplete: "Введите номер полностью — 10 цифр",
});

/**
 * Извлекает 10 цифр абонента из произвольной строки.
 * @param {string|null|undefined} raw
 * @returns {string}
 */
export function normalizeRuPhoneDigits(raw) {
    let digits = String(raw ?? "").replace(/\D/g, "");
    // 11 цифр с кодом страны 7/8 → 10 национальных.
    if (digits.length === 11 && (digits[0] === "7" || digits[0] === "8")) {
        digits = digits.slice(1);
    }
    // Первая цифра национальных 10 не может быть 7/8 (маска / paste).
    while (digits.length > 0 && (digits[0] === "7" || digits[0] === "8")) {
        digits = digits.slice(1);
    }
    return digits.slice(0, 10);
}

/**
 * Канонический вид: +7 (XXX) XXX-XX-XX.
 * @param {string|null|undefined} raw
 * @returns {string} Пустая строка, если номер неполный.
 */
export function formatRuPhoneCanonical(raw) {
    const digits = normalizeRuPhoneDigits(raw);
    if (digits.length !== 10) {
        return "";
    }
    return `+7 (${digits.slice(0, 3)}) ${digits.slice(3, 6)}-${digits.slice(6, 8)}-${digits.slice(8, 10)}`;
}

/**
 * @param {string} digits — уже нормализованные цифры
 * @returns {boolean}
 */
function isRuPhoneComplete(digits) {
    return normalizeRuPhoneDigits(digits).length === 10;
}

/**
 * @param {string|null|undefined} raw
 * @returns {{ ok: true, digits: string, formatted: string } | { ok: false, message: string }}
 */
export function validateRuPhoneForSubmit(raw) {
    const digits = normalizeRuPhoneDigits(raw);
    if (!digits) {
        return { ok: false, message: RU_PHONE_MESSAGES.required };
    }
    if (!isRuPhoneComplete(digits)) {
        return { ok: false, message: RU_PHONE_MESSAGES.incomplete };
    }
    return { ok: true, digits, formatted: formatRuPhoneCanonical(digits) };
}

/**
 * Человекочитаемый российский номер из произвольной строки.
 * @param {string|null|undefined} raw
 * @returns {string}
 */
export function formatRuPhone(raw) {
    const formatted = formatRuPhoneCanonical(raw);
    if (formatted) {
        return formatted;
    }
    return raw ? String(raw) : "";
}

/**
 * Для ссылки tel:
 */
export function phoneToTelHref(raw) {
    if (!raw) return null;
    const digits = normalizeRuPhoneDigits(raw);
    if (digits.length !== 10) {
        const loose = String(raw).replace(/\D/g, "");
        if (!loose.length) return null;
        return loose.startsWith("7") && loose.length === 11 ? `tel:+${loose}` : `tel:+${loose}`;
    }
    return `tel:+7${digits}`;
}
