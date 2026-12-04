import { createRouter, createWebHistory } from "vue-router";
import { shellRoutes } from "./shellRoutes.js";
import { useAuthStore } from "../shell/store/authStore";
import { useSessionStore } from "../shell/store/sessionStore";
import { resolveGuardTarget } from "../shell/guard/resolveGuardTarget";
import { isForeignRolePath, isRegisteredRole } from "../shell/roles/registry";

const router = createRouter({
    history: createWebHistory("/backoffice"),
    routes: shellRoutes,
    scrollBehavior() {
        return { top: 0 };
    },
});

router.beforeEach(async (to) => {
    const auth = useAuthStore();
    const session = useSessionStore();
    await auth.bootstrap();

    // I1: без PIN — только setup-pin (независимо от authRequired).
    if (auth.isAuthenticated && auth.needsPinSetup) {
        if (to.name === "backoffice-setup-pin") {
            return true;
        }
        return { name: "backoffice-setup-pin" };
    }

    if (to.name === "backoffice-setup-pin") {
        if (!auth.isAuthenticated) {
            return { name: "backoffice-login" };
        }
        // Не activateRole при stale/отсутствии PIN.
        if (auth.needsPinSetup || auth.employee?.has_pin !== true) {
            return true;
        }
        if (!auth.assertCanEnterPanel()) {
            return { name: "backoffice-login" };
        }
        if (auth.needsPanelSelect) {
            return { name: "backoffice-select-panel" };
        }
        if (auth.role) {
            const module = await session.activateRole(auth.role, router);
            return { name: module.home };
        }
        return { name: "backoffice-login" };
    }

    if (auth.isAuthenticated && auth.employee?.has_pin !== true) {
        return { name: "backoffice-setup-pin" };
    }

    if (auth.authRequired && auth.isAuthenticated && auth.needsPanelSelect) {
        if (to.name === "backoffice-select-panel" || to.meta.guest) {
            return true;
        }
        return { name: "backoffice-select-panel" };
    }

    if (to.name === "backoffice-select-panel") {
        if (!auth.isAuthenticated) {
            return { name: "backoffice-login" };
        }
        if (auth.needsPinSetup || !auth.assertCanEnterPanel()) {
            return { name: "backoffice-setup-pin" };
        }
        if (!auth.needsPanelSelect && auth.role) {
            const module = await session.activateRole(auth.role, router);
            return { name: module.home };
        }
        return true;
    }

    if (
        auth.authRequired &&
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
        isGuestRoute: Boolean(to.meta.guest),
        role: auth.role,
        homeRouteName: session.homeRouteName,
        routeName: typeof to.name === "string" ? to.name : null,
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
        return { name: decision.name };
    }

    return true;
});

export default router;
