import { createRouter, createWebHistory } from "vue-router";
import { shellRoutes } from "./shellRoutes.js";
import { useAuthStore } from "../shell/store/authStore";
import { useSessionStore } from "../shell/store/sessionStore";
import { resolveAuthGateRoute } from "../shell/guard/resolveAuthGateRoute";
import { resolveGuardTarget } from "../shell/guard/resolveGuardTarget";
import { isForeignRolePath, isRegisteredRole } from "../shell/roles/registry";

const router = createRouter({
    history: createWebHistory("/backoffice"),
    routes: shellRoutes,
    scrollBehavior() {
        return { top: 0 };
    },
});

/** Сохраняем deep-link; guest/gate пути в redirect не пишем. */
function gateRedirectQuery(to) {
    if (typeof to.query.redirect === "string") {
        return { redirect: to.query.redirect };
    }
    if (
        to.meta.guest ||
        to.meta.setupPin ||
        to.meta.selectPanel ||
        to.name === "backoffice-root"
    ) {
        return undefined;
    }
    if (typeof to.fullPath === "string" && to.fullPath !== "/") {
        return { redirect: to.fullPath };
    }
    return undefined;
}

router.beforeEach(async (to) => {
    const auth = useAuthStore();
    const session = useSessionStore();
    await auth.bootstrap();

    const routeName = typeof to.name === "string" ? to.name : null;
    const isGuest = Boolean(to.meta.guest);
    const isSetupPin = routeName === "backoffice-setup-pin";
    const isSelectPanel = routeName === "backoffice-select-panel";

    if (!auth.isAuthenticated && (isSetupPin || isSelectPanel)) {
        return { name: "backoffice-login" };
    }

    // Auth-гейты независимо от authRequired (иначе panel/PIN ↔ login петля).
    if (auth.isAuthenticated && auth.needsPinSetup) {
        if (isSetupPin) {
            return true;
        }
        return { name: "backoffice-setup-pin", query: gateRedirectQuery(to) };
    }

    if (auth.isAuthenticated && auth.needsPanelSelect) {
        if (isSelectPanel) {
            return true;
        }
        return { name: "backoffice-select-panel", query: gateRedirectQuery(to) };
    }

    // После гейтов: уходим с setup-pin / select-panel / guest → home роли.
    // Authenticated без role: select-panel / setup-pin / root — НИКОГДА login PIN-пад.
    if (auth.isAuthenticated && (isSetupPin || isSelectPanel || isGuest)) {
        if (auth.role && isRegisteredRole(auth.role) && auth.assertCanEnterPanel()) {
            const module = await session.activateRole(auth.role, router);
            return { name: module.home };
        }
        const gate = resolveAuthGateRoute({
            isAuthenticated: true,
            needsPinSetup: auth.needsPinSetup,
            needsPanelSelect: auth.needsPanelSelect,
            role: auth.role,
        });
        if (gate.type === "route") {
            if (gate.name === routeName) {
                return true;
            }
            // Уже на select-panel/setup-pin при деграде гейтов — держим экран.
            if (isSelectPanel || isSetupPin) {
                return true;
            }
            return { name: gate.name, query: gateRedirectQuery(to) };
        }
        return { name: "backoffice-root" };
    }

    if (
        auth.isAuthenticated &&
        auth.role &&
        isRegisteredRole(auth.role) &&
        auth.assertCanEnterPanel()
    ) {
        const routesJustMounted = session.routesMountedFor !== auth.role;
        if (routesJustMounted) {
            await session.activateRole(auth.role, router);
        }
        if (session.homeRouteName && isForeignRolePath(auth.role, to.path)) {
            return { name: session.homeRouteName };
        }
        if (routesJustMounted) {
            return to.fullPath;
        }
    }

    const decision = resolveGuardTarget({
        authRequired: auth.authRequired,
        isAuthenticated: auth.isAuthenticated,
        isGuestRoute: isGuest,
        needsPinSetup: auth.needsPinSetup,
        needsPanelSelect: auth.needsPanelSelect,
        role: auth.role,
        homeRouteName: session.homeRouteName,
        routeName,
        allowedRouteNames: new Set([
            ...session.allowedRouteNames,
            "backoffice-login",
            "backoffice-forgot-password",
            "backoffice-setup-pin",
            "backoffice-select-panel",
            "backoffice-account",
            "backoffice-root",
            "backoffice-not-found",
        ]),
    });

    if (decision.type === "redirect") {
        if (decision.name === "backoffice-login") {
            return {
                name: "backoffice-login",
                query: { redirect: to.fullPath },
            };
        }
        return { name: decision.name, query: decision.query };
    }

    return true;
});

export default router;
