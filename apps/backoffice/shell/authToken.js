/** Bearer + activeRole for backoffice API; synced from authStore */
const STORAGE_KEY = "gangsters_backoffice_auth";

let backofficeToken = null;
/** @type {string|null} */
let backofficeActiveRole = null;

function readStorage() {
    if (typeof window === "undefined") {
        return null;
    }
    try {
        const raw = window.localStorage.getItem(STORAGE_KEY);
        if (!raw) {
            return null;
        }
        const parsed = JSON.parse(raw);
        return parsed && typeof parsed === "object" ? parsed : null;
    } catch {
        return null;
    }
}

function writeStorage(token, activeRole) {
    if (typeof window === "undefined") {
        return;
    }
    if (!token) {
        window.localStorage.removeItem(STORAGE_KEY);
        return;
    }
    const payload = { token };
    if (typeof activeRole === "string" && activeRole !== "") {
        payload.activeRole = activeRole;
    }
    window.localStorage.setItem(STORAGE_KEY, JSON.stringify(payload));
}

export function getBackofficeAuthToken() {
    if (backofficeToken) {
        return backofficeToken;
    }

    const parsed = readStorage();
    const token = parsed?.token;
    if (typeof token === "string" && token !== "") {
        backofficeToken = token;
        if (typeof parsed.activeRole === "string" && parsed.activeRole !== "") {
            backofficeActiveRole = parsed.activeRole;
        }
        return backofficeToken;
    }

    return null;
}

export function getBackofficeActiveRole() {
    if (backofficeActiveRole) {
        return backofficeActiveRole;
    }
    const parsed = readStorage();
    if (typeof parsed?.activeRole === "string" && parsed.activeRole !== "") {
        backofficeActiveRole = parsed.activeRole;
        return backofficeActiveRole;
    }
    return null;
}

export function persistBackofficeAuthToken(token) {
    backofficeToken = token || null;
    if (!token) {
        backofficeActiveRole = null;
        writeStorage(null, null);
        return;
    }
    writeStorage(backofficeToken, backofficeActiveRole);
}

export function persistBackofficeActiveRole(role) {
    backofficeActiveRole = typeof role === "string" && role !== "" ? role : null;
    if (!backofficeToken && !getBackofficeAuthToken()) {
        return;
    }
    writeStorage(backofficeToken, backofficeActiveRole);
}
