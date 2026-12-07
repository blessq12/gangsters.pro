import { isRegisteredRole } from "../roles/registry.js";
import { resolveAuthGateRoute } from "../guard/resolveAuthGateRoute.js";

/**
 * Одна навигация после login / PIN / setPin.
 * Guard параллельно держит те же гейты (не конкурирующая вторая машина).
 *
 * @param {{
 *   auth: { isAuthenticated: boolean, needsPinSetup: boolean, needsPanelSelect: boolean, role: string|null, assertCanEnterPanel: () => boolean, setActiveRole: (role: string) => void },
 *   session: { activateRole: (role: string, router: import('vue-router').Router) => Promise<{ home: string }> },
 *   router: import('vue-router').Router,
 *   route: import('vue-router').RouteLocationNormalizedLoaded,
 * }} deps
 */
export async function navigateAfterAuth({ auth, session, router, route }) {
    const redirect =
        typeof route.query.redirect === "string" ? route.query.redirect : null;
    const query = redirect ? { redirect } : undefined;

    const decision = resolveAuthGateRoute({
        isAuthenticated: auth.isAuthenticated,
        needsPinSetup: auth.needsPinSetup,
        needsPanelSelect: auth.needsPanelSelect,
        role: auth.role,
    });

    if (decision.type === "route") {
        await router.replace({ name: decision.name, query });
        return;
    }

    const role = decision.role;
    if (!isRegisteredRole(role) || !auth.assertCanEnterPanel()) {
        await router.replace({ name: "backoffice-setup-pin", query });
        return;
    }

    auth.setActiveRole(role);
    const module = await session.activateRole(role, router);
    if (redirect && redirect.startsWith("/") && router.resolve(redirect).name) {
        await router.replace(redirect);
        return;
    }
    await router.replace({ name: module.home });
}
