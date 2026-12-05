import { defineStore } from "pinia";
import { request } from "../../http/transport";
import { setAuthPin } from "../../api/auth.js";
import { remove as removeRoster, touchIfPresent, upsertFromEmployee } from "../deviceAccountRoster.js";
import { readBackofficeAuthRequired } from "../authConfig";
import {
    getBackofficeActiveRole,
    getBackofficeAuthToken,
    persistBackofficeActiveRole,
    persistBackofficeAuthToken,
} from "../authToken";
import { revokePushSubscriptionOnLogout } from "../push/revokePushSubscription.js";

function normalizeRoles(employee) {
    if (!employee || typeof employee !== "object") {
        return [];
    }
    if (Array.isArray(employee.roles) && employee.roles.length > 0) {
        return employee.roles.map(String);
    }
    if (typeof employee.role === "string" && employee.role !== "") {
        return [employee.role];
    }
    return [];
}

function withRoles(employee) {
    if (!employee) {
        return null;
    }
    return {
        ...employee,
        roles: normalizeRoles(employee),
        has_pin: employee.has_pin === true,
    };
}

export const useAuthStore = defineStore("backoffice-auth", {
    state: () => ({
        employee: null,
        activeRole: null,
        authRequired: readBackofficeAuthRequired(),
        bootstrapped: false,
        loading: false,
        pinReadyNotice: false,
        /** Глушит error-тосты и ops на время logout. */
        loggingOut: false,
    }),
    getters: {
        isAuthenticated: (state) => state.employee !== null,
        role: (state) => state.activeRole,
        roles: (state) => normalizeRoles(state.employee),
        hasToken: () => Boolean(getBackofficeAuthToken()),
        needsPinSetup: (state) =>
            state.employee !== null && state.employee.has_pin !== true,
        needsPanelSelect: (state) => {
            const roles = normalizeRoles(state.employee);
            return (
                state.employee !== null &&
                state.employee.has_pin === true &&
                roles.length > 1 &&
                !state.activeRole
            );
        },
    },
    actions: {
        assertCanEnterPanel() {
            if (!this.employee || this.employee.has_pin !== true) {
                return false;
            }
            return true;
        },
        setToken(token) {
            persistBackofficeAuthToken(token || null);
            if (!token) {
                this.activeRole = null;
                persistBackofficeActiveRole(null);
            }
        },
        setActiveRole(role) {
            if (!this.employee || this.employee.has_pin !== true) {
                this.activeRole = null;
                persistBackofficeActiveRole(null);
                return;
            }
            const roles = normalizeRoles(this.employee);
            if (typeof role !== "string" || !roles.includes(role)) {
                this.activeRole = null;
                persistBackofficeActiveRole(null);
                return;
            }
            this.activeRole = role;
            persistBackofficeActiveRole(role);
        },
        clearActiveRole() {
            this.activeRole = null;
            persistBackofficeActiveRole(null);
        },
        clearPinReadyNotice() {
            this.pinReadyNotice = false;
        },
        applyEmployee(employee) {
            this.employee = withRoles(employee);
            if (!this.employee || this.employee.has_pin !== true) {
                this.activeRole = null;
                persistBackofficeActiveRole(null);
                return;
            }
            const roles = normalizeRoles(this.employee);
            const stored = getBackofficeActiveRole();
            if (roles.length === 1) {
                this.setActiveRole(roles[0]);
                return;
            }
            if (stored && roles.includes(stored)) {
                this.setActiveRole(stored);
                return;
            }
            this.activeRole = null;
            persistBackofficeActiveRole(null);
        },
        async bootstrap() {
            if (this.bootstrapped) {
                return;
            }
            this.loading = true;
            try {
                if (!getBackofficeAuthToken()) {
                    this.employee = null;
                    this.activeRole = null;
                    return;
                }
                const payload = await request("GET", "/auth/me");
                this.applyEmployee(payload.employee ?? null);
                if (typeof payload.auth_required === "boolean") {
                    this.authRequired = payload.auth_required;
                }
                if (!this.employee) {
                    this.setToken(null);
                }
            } catch {
                this.employee = null;
                this.activeRole = null;
                this.setToken(null);
            } finally {
                this.bootstrapped = true;
                this.loading = false;
            }
        },
        async login(email, password) {
            const payload = await request("POST", "/auth/login", {
                email,
                password,
            });
            this.clearActiveRole();
            this.setToken(payload.token ?? null);
            this.applyEmployee(payload.employee ?? null);
            this.bootstrapped = true;
            if (this.employee) {
                if (this.employee.has_pin === true) {
                    upsertFromEmployee(this.employee);
                    this.pinReadyNotice = true;
                } else {
                    removeRoster(this.employee.id);
                    this.pinReadyNotice = false;
                }
            }
            return this.employee;
        },
        async loginPin(employeeId, pin) {
            const payload = await request("POST", "/auth/login-pin", {
                employee_id: employeeId,
                pin,
            });
            this.clearActiveRole();
            this.setToken(payload.token ?? null);
            this.applyEmployee(payload.employee ?? null);
            this.bootstrapped = true;
            this.pinReadyNotice = false;
            if (this.employee?.id) {
                touchIfPresent(this.employee.id);
            }
            return this.employee;
        },
        mergeEmployee(employee) {
            if (!employee) {
                return;
            }
            const previousActive = this.activeRole;
            this.employee = withRoles({
                ...(this.employee ?? {}),
                ...employee,
            });
            if (!this.employee || this.employee.has_pin !== true) {
                this.activeRole = null;
                persistBackofficeActiveRole(null);
                return;
            }
            const roles = normalizeRoles(this.employee);
            if (previousActive && roles.includes(previousActive)) {
                this.setActiveRole(previousActive);
                return;
            }
            if (roles.length === 1) {
                this.setActiveRole(roles[0]);
                return;
            }
            this.activeRole = null;
            persistBackofficeActiveRole(null);
        },
        async refreshMe() {
            const payload = await request("GET", "/auth/me");
            if (payload?.employee) {
                this.mergeEmployee(payload.employee);
            }
            if (typeof payload?.auth_required === "boolean") {
                this.authRequired = payload.auth_required;
            }
            return payload;
        },
        async setPin(pin, pinConfirmation) {
            const payload = await setAuthPin(pin, pinConfirmation);
            if (this.employee) {
                this.mergeEmployee({
                    ...(payload.employee ?? {}),
                    has_pin: true,
                });
                upsertFromEmployee(this.employee);
            }
            this.pinReadyNotice = false;
            return payload;
        },
        async logout() {
            this.loggingOut = true;
            // dynamic: без цикла authStore ↔ useToast
            try {
                const { useToast } = await import("../composables/useToast.js");
                useToast().clear();
            } catch {
                /* toast plugin ещё не готов */
            }
            const hadToken = Boolean(getBackofficeAuthToken());
            try {
                if (hadToken) {
                    // Push best-effort: не ждём serviceWorker.ready вечно.
                    try {
                        await revokePushSubscriptionOnLogout();
                    } catch {
                        /* noop */
                    }
                    try {
                        await request("POST", "/auth/logout");
                    } catch {
                        /* clear auth всё равно */
                    }
                }
            } finally {
                this.clearActiveRole();
                this.setToken(null);
                this.employee = null;
                this.activeRole = null;
                this.pinReadyNotice = false;
                try {
                    const { useToast } = await import("../composables/useToast.js");
                    useToast().clear();
                } catch {
                    /* noop */
                }
                this.loggingOut = false;
            }
        },
        async requestPasswordReset(email) {
            return request("POST", "/auth/forgot-password", { email });
        },
    },
});
