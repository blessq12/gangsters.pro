/**
 * Куда увести shell root (/backoffice/).
 * authRequired=false не значит «зависнуть на UiLoader» — только ослабляет guard API/маршрутов.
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
export function resolveRootRedirect(input) {
    const { isAuthenticated, needsPinSetup, needsPanelSelect, role } = input;

    if (isAuthenticated && needsPinSetup) {
        return { type: "route", name: "backoffice-setup-pin" };
    }

    if (!isAuthenticated) {
        return { type: "route", name: "backoffice-login" };
    }

    if (needsPanelSelect) {
        return { type: "route", name: "backoffice-select-panel" };
    }

    if (!role) {
        return { type: "route", name: "backoffice-login" };
    }

    return { type: "activate-role", role: String(role) };
}
