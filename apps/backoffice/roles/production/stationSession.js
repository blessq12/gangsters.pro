const STORAGE_KEY = "bo.kitchen.station.session";

/** @type {readonly ["ordinary","hot","cutter"]} */
export const STATION_CATEGORIES = Object.freeze(["ordinary", "hot", "cutter"]);

/**
 * @typedef {{
 *   branch_id: number,
 *   station_id: number,
 *   category: "ordinary"|"hot"|"cutter",
 *   account_number: string
 * }} StationSession
 */

/**
 * @param {unknown} value
 * @returns {value is "ordinary"|"hot"|"cutter"}
 */
export function isStationCategory(value) {
    return typeof value === "string" && STATION_CATEGORIES.includes(/** @type {"ordinary"|"hot"|"cutter"} */ (value));
}

/**
 * Клиентская валидация посадки (без mid-shift: только на claim).
 * @param {{
 *   branchId: number|null,
 *   accountNumber: unknown,
 *   stationId: unknown,
 *   category: unknown
 * }} input
 * @returns {{ ok: true, account_number: string, station_id: number, category: "ordinary"|"hot"|"cutter" } | { ok: false, message: string }}
 */
export function validateStationClaim(input) {
    if (!input.branchId || input.branchId < 1) {
        return { ok: false, message: "У сотрудника не указан филиал смены." };
    }
    const accountNumber = String(input.accountNumber ?? "").trim();
    if (accountNumber === "") {
        return { ok: false, message: "Укажи номер аккаунта посадки." };
    }
    const stationId = Number(input.stationId);
    if (!Number.isFinite(stationId) || stationId < 1 || !Number.isInteger(stationId)) {
        return { ok: false, message: "Station ID должен быть целым числом ≥ 1." };
    }
    if (!isStationCategory(input.category)) {
        return { ok: false, message: "Категория: ordinary, hot или cutter." };
    }
    return {
        ok: true,
        account_number: accountNumber,
        station_id: stationId,
        category: input.category,
    };
}

/** @returns {StationSession|null} */
export function loadStationSession() {
    try {
        const raw = sessionStorage.getItem(STORAGE_KEY);
        if (!raw) {
            return null;
        }
        const parsed = JSON.parse(raw);
        const branchId = Number(parsed?.branch_id);
        const stationId = Number(parsed?.station_id);
        const category = parsed?.category;
        const accountNumber = String(parsed?.account_number ?? "").trim();
        if (
            !Number.isFinite(branchId) ||
            branchId < 1 ||
            !Number.isFinite(stationId) ||
            stationId < 1 ||
            !isStationCategory(category) ||
            accountNumber === ""
        ) {
            return null;
        }
        return {
            branch_id: branchId,
            station_id: stationId,
            category,
            account_number: accountNumber,
        };
    } catch {
        return null;
    }
}

/** @param {StationSession} session */
export function saveStationSession(session) {
    sessionStorage.setItem(STORAGE_KEY, JSON.stringify(session));
}

export function clearStationSession() {
    sessionStorage.removeItem(STORAGE_KEY);
}

/**
 * @param {unknown} err
 * @returns {boolean}
 */
export function isKitchenToBeDisabled(err) {
    return (
        !!err &&
        typeof err === "object" &&
        /** @type {{ status?: number, code?: string|null }} */ (err).status === 404 &&
        /** @type {{ code?: string|null }} */ (err).code === "kitchen_tobe_disabled"
    );
}
