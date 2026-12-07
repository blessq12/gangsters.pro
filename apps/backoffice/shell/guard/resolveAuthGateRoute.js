/**
 * Следующий шаг auth-машины (единый источник для страниц и согласования с guard).
 *
 * @param {object} input
 * @param {boolean} input.isAuthenticated
 * @param {boolean} input.needsPinSetup
 * @param {boolean} input.needsPanelSelect
 * @param {string|null|undefined} input.role
 * @returns {
 *   | { type: 'route', name: string }
 *   | { type: 'activate-role', role: string }
 * }
 */
export function resolveAuthGateRoute(input) {
    const { isAuthenticated, needsPinSetup, needsPanelSelect, role } = input;

    if (!isAuthenticated) {
        return { type: "route", name: "backoffice-login" };
    }

    if (needsPinSetup) {
        return { type: "route", name: "backoffice-setup-pin" };
    }

    if (needsPanelSelect) {
        return { type: "route", name: "backoffice-select-panel" };
    }

    if (role) {
        return { type: "activate-role", role: String(role) };
    }

    // Живая сессия без activeRole — не login/PIN-пад (roster quick).
    // Root снова прогонит гейты / bootstrap.
    return { type: "route", name: "backoffice-root" };
}
