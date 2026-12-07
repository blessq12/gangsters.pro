import { resolveAuthGateRoute } from "./resolveAuthGateRoute.js";

/**
 * Куда увести shell root (/backoffice/).
 * Делегирует в resolveAuthGateRoute (та же машина, что login/PIN).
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
    return resolveAuthGateRoute(input);
}
