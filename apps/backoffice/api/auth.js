import { request } from "../http/transport.js";

export function fetchMe() {
    return request("GET", "/auth/me");
}

/** @param {{ name: string, phone?: string|null }} data */
export function updateMyProfile(data) {
    return request("PATCH", "/auth/profile", {
        name: data.name,
        phone: data.phone ?? null,
    });
}

/**
 * @param {{
 *   currentPassword: string,
 *   newPassword: string,
 *   newPasswordConfirmation: string,
 * }} data
 */
export function changeMyPassword(data) {
    return request("POST", "/auth/password", {
        current_password: data.currentPassword,
        new_password: data.newPassword,
        new_password_confirmation: data.newPasswordConfirmation,
    });
}

/** @param {string} pin @param {string} pinConfirmation */
export function setAuthPin(pin, pinConfirmation) {
    return request("POST", "/auth/pin", {
        pin,
        pin_confirmation: pinConfirmation,
    });
}

export function logoutAuth() {
    return request("POST", "/auth/logout");
}
