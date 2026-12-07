/**
 * Pure shell guard decision (no Vue). Used by router and unit tests.
 *
 * Auth-гейты (PIN / select-panel / уход с guest login) — независимо от authRequired.
 * authRequired=false ослабляет только защиту обычных ролевых экранов.
 *
 * @param {object} input
 * @param {boolean} input.authRequired
 * @param {boolean} input.isAuthenticated
 * @param {boolean} input.isGuestRoute
 * @param {boolean} [input.needsPinSetup]
 * @param {boolean} [input.needsPanelSelect]
 * @param {string|null} input.role
 * @param {string|null} input.homeRouteName
 * @param {string|null} input.routeName
 * @param {Set<string>|string[]} input.allowedRouteNames shell + active role routes
 * @returns {{ type: 'allow' } | { type: 'redirect', name: string, query?: Record<string, string> }}
 */
export function resolveGuardTarget(input) {
    const {
        authRequired,
        isAuthenticated,
        isGuestRoute,
        needsPinSetup = false,
        needsPanelSelect = false,
        homeRouteName,
        routeName,
        allowedRouteNames,
    } = input;

    if (isAuthenticated && needsPinSetup) {
        if (routeName === "backoffice-setup-pin") {
            return { type: "allow" };
        }
        return { type: "redirect", name: "backoffice-setup-pin" };
    }

    if (isAuthenticated && needsPanelSelect) {
        if (routeName === "backoffice-select-panel") {
            return { type: "allow" };
        }
        return { type: "redirect", name: "backoffice-select-panel" };
    }

    if (isAuthenticated && isGuestRoute) {
        if (homeRouteName) {
            return { type: "redirect", name: homeRouteName };
        }
        return { type: "redirect", name: "backoffice-root" };
    }

    if (!authRequired) {
        return { type: "allow" };
    }

    if (isGuestRoute) {
        return { type: "allow" };
    }

    if (!isAuthenticated) {
        return {
            type: "redirect",
            name: "backoffice-login",
            query: routeName ? { redirect: String(routeName) } : undefined,
        };
    }

    if (!homeRouteName) {
        return { type: "redirect", name: "backoffice-root" };
    }

    const allowed =
        allowedRouteNames instanceof Set ? allowedRouteNames : new Set(allowedRouteNames);

    if (routeName && !allowed.has(routeName)) {
        return { type: "redirect", name: homeRouteName };
    }

    return { type: "allow" };
}
