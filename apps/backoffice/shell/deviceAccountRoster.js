/** Только pin-ready аккаунты (вариант A). v2 сбрасывает legacy PIN-less плитки. */
const STORAGE_KEY = "bo.device.account_roster.v2";

/**
 * @typedef {{
 *   employee_id: number,
 *   name: string,
 *   roles: string[],
 *   branch_id: number|null,
 *   last_full_login_at: string,
 *   pin_ready: true,
 * }} DeviceAccountRosterEntry
 */

/** @returns {DeviceAccountRosterEntry[]} */
function readRaw() {
    if (typeof window === "undefined") {
        return [];
    }
    try {
        const raw = window.localStorage.getItem(STORAGE_KEY);
        if (!raw) {
            return [];
        }
        const parsed = JSON.parse(raw);
        if (!Array.isArray(parsed)) {
            return [];
        }
        return parsed
            .map(normalizeEntry)
            .filter((entry) => entry !== null)
            .sort((a, b) => String(b.last_full_login_at).localeCompare(String(a.last_full_login_at)));
    } catch {
        return [];
    }
}

/** @param {unknown} value @returns {DeviceAccountRosterEntry|null} */
function normalizeEntry(value) {
    if (!value || typeof value !== "object") {
        return null;
    }
    const id = Number(value.employee_id);
    if (!Number.isFinite(id) || id < 1) {
        return null;
    }
    const name = typeof value.name === "string" ? value.name.trim() : "";
    if (name === "") {
        return null;
    }
    const roles = Array.isArray(value.roles)
        ? value.roles.map(String).filter((role) => role !== "")
        : [];
    const branchRaw = value.branch_id;
    const branchId =
        branchRaw === null || branchRaw === undefined || branchRaw === ""
            ? null
            : Number(branchRaw);
    return {
        employee_id: id,
        name,
        roles,
        branch_id: Number.isFinite(branchId) && branchId > 0 ? branchId : null,
        last_full_login_at:
            typeof value.last_full_login_at === "string" && value.last_full_login_at !== ""
                ? value.last_full_login_at
                : new Date().toISOString(),
        pin_ready: true,
    };
}

/** @param {DeviceAccountRosterEntry[]} entries */
function writeRaw(entries) {
    if (typeof window === "undefined") {
        return;
    }
    window.localStorage.setItem(STORAGE_KEY, JSON.stringify(entries));
}

/** @returns {DeviceAccountRosterEntry[]} */
export function list() {
    return readRaw();
}

/**
 * Пишет только PIN-ready аккаунты (has_pin === true).
 * @param {object} employee
 * @returns {DeviceAccountRosterEntry|null}
 */
export function upsertFromEmployee(employee) {
    if (employee?.has_pin !== true) {
        return null;
    }
    const id = Number(employee?.id);
    if (!Number.isFinite(id) || id < 1) {
        return null;
    }
    const roles = Array.isArray(employee.roles)
        ? employee.roles.map(String)
        : typeof employee.role === "string"
          ? [employee.role]
          : [];
    /** @type {DeviceAccountRosterEntry} */
    const entry = {
        employee_id: id,
        name: String(employee.name ?? "").trim() || `Сотрудник #${id}`,
        roles,
        branch_id:
            employee.branch_id != null && Number(employee.branch_id) > 0
                ? Number(employee.branch_id)
                : null,
        last_full_login_at: new Date().toISOString(),
        pin_ready: true,
    };
    const next = readRaw().filter((item) => item.employee_id !== id);
    next.unshift(entry);
    writeRaw(next);
    return entry;
}

/**
 * Обновляет last_full_login_at, только если плитка уже есть (PIN-login).
 * @param {number} employeeId
 * @returns {boolean}
 */
export function touchIfPresent(employeeId) {
    const id = Number(employeeId);
    if (!Number.isFinite(id) || id < 1) {
        return false;
    }
    const items = readRaw();
    const index = items.findIndex((item) => item.employee_id === id);
    if (index < 0) {
        return false;
    }
    const entry = {
        ...items[index],
        last_full_login_at: new Date().toISOString(),
        pin_ready: true,
    };
    items.splice(index, 1);
    items.unshift(entry);
    writeRaw(items);
    return true;
}

/** @param {number} employeeId */
export function remove(employeeId) {
    const id = Number(employeeId);
    if (!Number.isFinite(id) || id < 1) {
        return;
    }
    writeRaw(readRaw().filter((item) => item.employee_id !== id));
}
