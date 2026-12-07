import assert from "node:assert/strict";
import { describe, it } from "node:test";
import { resolveAuthGateRoute } from "./resolveAuthGateRoute.js";
import { resolveGuardTarget } from "./resolveGuardTarget.js";
import { resolveRootRedirect } from "./resolveRootRedirect.js";

const roles = [
    { role: "owner", home: "owner-dashboard" },
    { role: "administrator", home: "administrator-live-orders" },
    { role: "kitchen", home: "production-queue" },
    { role: "courier", home: "courier-deliveries" },
];

const shellAllowed = [
    "backoffice-login",
    "backoffice-setup-pin",
    "backoffice-select-panel",
    "backoffice-root",
];

describe("resolveGuardTarget", () => {
    for (const { role, home } of roles) {
        it(`${role}: foreign route redirects to role home`, () => {
            const result = resolveGuardTarget({
                authRequired: true,
                isAuthenticated: true,
                isGuestRoute: false,
                role,
                homeRouteName: home,
                routeName: "foreign-screen",
                allowedRouteNames: [home, "backoffice-not-found"],
            });
            assert.deepEqual(result, { type: "redirect", name: home });
        });

        it(`${role}: own route allowed`, () => {
            const result = resolveGuardTarget({
                authRequired: true,
                isAuthenticated: true,
                isGuestRoute: false,
                role,
                homeRouteName: home,
                routeName: home,
                allowedRouteNames: [home],
            });
            assert.deepEqual(result, { type: "allow" });
        });
    }

    it("guest → login when unauthenticated", () => {
        const result = resolveGuardTarget({
            authRequired: true,
            isAuthenticated: false,
            isGuestRoute: false,
            role: null,
            homeRouteName: null,
            routeName: "owner-dashboard",
            allowedRouteNames: [],
        });
        assert.equal(result.type, "redirect");
        assert.equal(result.name, "backoffice-login");
    });

    it("authenticated on guest route → role home", () => {
        const result = resolveGuardTarget({
            authRequired: true,
            isAuthenticated: true,
            isGuestRoute: true,
            role: "courier",
            homeRouteName: "courier-deliveries",
            routeName: "backoffice-login",
            allowedRouteNames: ["courier-deliveries"],
        });
        assert.deepEqual(result, { type: "redirect", name: "courier-deliveries" });
    });

    it("authRequired false → allow (не root-loader)", () => {
        const result = resolveGuardTarget({
            authRequired: false,
            isAuthenticated: false,
            isGuestRoute: false,
            role: null,
            homeRouteName: null,
            routeName: "backoffice-root",
            allowedRouteNames: ["backoffice-root"],
        });
        assert.deepEqual(result, { type: "allow" });
    });

    it("needsPinSetup → setup-pin даже при authRequired=false", () => {
        const result = resolveGuardTarget({
            authRequired: false,
            isAuthenticated: true,
            isGuestRoute: false,
            needsPinSetup: true,
            needsPanelSelect: false,
            role: null,
            homeRouteName: null,
            routeName: "backoffice-root",
            allowedRouteNames: shellAllowed,
        });
        assert.deepEqual(result, { type: "redirect", name: "backoffice-setup-pin" });
    });

    it("needsPinSetup на setup-pin → allow", () => {
        const result = resolveGuardTarget({
            authRequired: true,
            isAuthenticated: true,
            isGuestRoute: false,
            needsPinSetup: true,
            needsPanelSelect: false,
            role: null,
            homeRouteName: null,
            routeName: "backoffice-setup-pin",
            allowedRouteNames: shellAllowed,
        });
        assert.deepEqual(result, { type: "allow" });
    });

    it("needsPanelSelect → select-panel даже с guest login (authRequired=true)", () => {
        const result = resolveGuardTarget({
            authRequired: true,
            isAuthenticated: true,
            isGuestRoute: true,
            needsPinSetup: false,
            needsPanelSelect: true,
            role: null,
            homeRouteName: null,
            routeName: "backoffice-login",
            allowedRouteNames: shellAllowed,
        });
        assert.deepEqual(result, { type: "redirect", name: "backoffice-select-panel" });
    });

    it("needsPanelSelect → select-panel при authRequired=false", () => {
        const result = resolveGuardTarget({
            authRequired: false,
            isAuthenticated: true,
            isGuestRoute: true,
            needsPinSetup: false,
            needsPanelSelect: true,
            role: null,
            homeRouteName: null,
            routeName: "backoffice-login",
            allowedRouteNames: shellAllowed,
        });
        assert.deepEqual(result, { type: "redirect", name: "backoffice-select-panel" });
    });

    it("needsPanelSelect на select-panel → allow", () => {
        const result = resolveGuardTarget({
            authRequired: true,
            isAuthenticated: true,
            isGuestRoute: false,
            needsPinSetup: false,
            needsPanelSelect: true,
            role: null,
            homeRouteName: null,
            routeName: "backoffice-select-panel",
            allowedRouteNames: shellAllowed,
        });
        assert.deepEqual(result, { type: "allow" });
    });

    it("authenticated guest без home → root (не залипать на login)", () => {
        const result = resolveGuardTarget({
            authRequired: true,
            isAuthenticated: true,
            isGuestRoute: true,
            needsPinSetup: false,
            needsPanelSelect: false,
            role: "kitchen",
            homeRouteName: null,
            routeName: "backoffice-login",
            allowedRouteNames: shellAllowed,
        });
        assert.deepEqual(result, { type: "redirect", name: "backoffice-root" });
    });

    it("однороль + has_pin: guest login → home", () => {
        const result = resolveGuardTarget({
            authRequired: true,
            isAuthenticated: true,
            isGuestRoute: true,
            needsPinSetup: false,
            needsPanelSelect: false,
            role: "courier",
            homeRouteName: "courier-deliveries",
            routeName: "backoffice-login",
            allowedRouteNames: ["courier-deliveries", ...shellAllowed],
        });
        assert.deepEqual(result, { type: "redirect", name: "courier-deliveries" });
    });
});

describe("resolveAuthGateRoute / resolveRootRedirect", () => {
    const cases = [
        {
            name: "anonymous → login",
            input: {
                isAuthenticated: false,
                needsPinSetup: false,
                needsPanelSelect: false,
                role: null,
            },
            expected: { type: "route", name: "backoffice-login" },
        },
        {
            name: "1 роль × has_pin false → setup-pin",
            input: {
                isAuthenticated: true,
                needsPinSetup: true,
                needsPanelSelect: false,
                role: "kitchen",
            },
            expected: { type: "route", name: "backoffice-setup-pin" },
        },
        {
            name: "много ролей × has_pin false → setup-pin (panel позже)",
            input: {
                isAuthenticated: true,
                needsPinSetup: true,
                needsPanelSelect: false,
                role: null,
            },
            expected: { type: "route", name: "backoffice-setup-pin" },
        },
        {
            name: "много ролей × has_pin true × без activeRole → select-panel",
            input: {
                isAuthenticated: true,
                needsPinSetup: false,
                needsPanelSelect: true,
                role: null,
            },
            expected: { type: "route", name: "backoffice-select-panel" },
        },
        {
            name: "1 роль × has_pin true → activate-role",
            input: {
                isAuthenticated: true,
                needsPinSetup: false,
                needsPanelSelect: false,
                role: "owner",
            },
            expected: { type: "activate-role", role: "owner" },
        },
        {
            name: "много ролей × has_pin true × activeRole → activate-role",
            input: {
                isAuthenticated: true,
                needsPinSetup: false,
                needsPanelSelect: false,
                role: "administrator",
            },
            expected: { type: "activate-role", role: "administrator" },
        },
        {
            name: "authenticated без роли и без panel → root (не login PIN)",
            input: {
                isAuthenticated: true,
                needsPinSetup: false,
                needsPanelSelect: false,
                role: null,
            },
            expected: { type: "route", name: "backoffice-root" },
        },
    ];

    for (const { name, input, expected } of cases) {
        it(`gate: ${name}`, () => {
            assert.deepEqual(resolveAuthGateRoute(input), expected);
            assert.deepEqual(resolveRootRedirect(input), expected);
        });
    }

    it("authenticated + select-panel контекст + !role ≠ login", () => {
        const gate = resolveAuthGateRoute({
            isAuthenticated: true,
            needsPinSetup: false,
            needsPanelSelect: true,
            role: null,
        });
        assert.deepEqual(gate, { type: "route", name: "backoffice-select-panel" });
        assert.notEqual(gate.name, "backoffice-login");

        const degraded = resolveAuthGateRoute({
            isAuthenticated: true,
            needsPinSetup: false,
            needsPanelSelect: false,
            role: null,
        });
        assert.notEqual(degraded.name, "backoffice-login");
        assert.equal(degraded.name, "backoffice-root");
    });
});
