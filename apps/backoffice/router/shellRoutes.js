export const shellRoutes = [
    {
        path: "/login",
        name: "backoffice-login",
        component: () => import("../shell/pages/LoginPage.vue"),
        meta: { guest: true },
    },
    {
        path: "/forgot-password",
        name: "backoffice-forgot-password",
        component: () => import("../shell/pages/ForgotPasswordPage.vue"),
        meta: { guest: true },
    },
    {
        path: "/setup-pin",
        name: "backoffice-setup-pin",
        component: () => import("../shell/pages/SetupPinPage.vue"),
        meta: { setupPin: true },
    },
    {
        path: "/select-panel",
        name: "backoffice-select-panel",
        component: () => import("../shell/pages/SelectPanelPage.vue"),
        meta: { selectPanel: true },
    },
    {
        path: "/account",
        name: "backoffice-account",
        component: () => import("../shell/pages/AccountProfilePage.vue"),
    },
    {
        path: "/",
        name: "backoffice-root",
        component: () => import("../shell/pages/RootRedirectPage.vue"),
    },
    {
        path: "/:pathMatch(.*)*",
        name: "backoffice-not-found",
        component: () => import("../shell/pages/NotFoundPage.vue"),
    },
];
