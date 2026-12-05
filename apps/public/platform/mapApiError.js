/**
 * Сообщения API для клиента: только кириллица или явный RU whitelist.
 * EN / snake_case / сырой exception text → русский fallback.
 */

/** @type {ReadonlySet<string>} */
const RU_MESSAGE_WHITELIST = new Set([
    // запас под короткие RU без кириллицы (редко); пустой — кириллица решает
]);

/**
 * @param {unknown} message
 * @returns {boolean}
 */
export function isClientSafeRuMessage(message) {
    if (typeof message !== "string") {
        return false;
    }
    const text = message.trim();
    if (text === "") {
        return false;
    }
    if (RU_MESSAGE_WHITELIST.has(text)) {
        return true;
    }
    // есть кириллица → считаем клиентским RU (валидные сообщения бэка)
    if (/[А-Яа-яЁё]/.test(text)) {
        return true;
    }
    return false;
}

/**
 * @param {unknown} error
 * @param {string} fallbackMessage
 * @returns {string}
 */
export function mapApiError(error, fallbackMessage) {
    const serverMessage = error?.response?.data?.message;
    if (isClientSafeRuMessage(serverMessage)) {
        return String(serverMessage).trim();
    }
    if (import.meta.env.DEV && serverMessage != null && String(serverMessage).trim() !== "") {
        console.warn("[mapApiError] отброшено не-RU сообщение API:", serverMessage);
    }
    return fallbackMessage;
}

export function isAxiosUnauthorized(error) {
    return error?.response?.status === 401;
}
