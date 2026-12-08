import { DOCK_PANEL_LOADERS } from "../../../components/layout/dock/dockKit";
import { bootstrapCheckoutSession } from "../../checkout/application/session";
import {
    bootstrapClientFavorites,
    useClientFavoritesProcess,
} from "../../client/application/useClientFavoritesProcess";
import { useClientOrderRealtime } from "../../client/application/useClientOrderRealtime";
import { useClientWebPush } from "../../client/application/useClientWebPush";
import { useFavoritesStore } from "../../client/store/favoritesStore";
import { useUserStore } from "../../client/store/userStore";
import { useCatalogStore } from "../../catalog/store";
import { useDockCartAffordance } from "./dockUi";
import {
    useCompanyClosedNoticeProcess,
    useGiftAutoPromptProcess,
    useSessionLifecycleProcess,
} from "./lifecycle";
import { useUiStore } from "../store/uiStore";

/**
 * Медленное соединение или режим экономии трафика.
 */
function isSlowConnection() {
    if (typeof navigator === "undefined") {
        return false;
    }

    const connection =
        navigator.connection || navigator.mozConnection || navigator.webkitConnection;
    if (!connection) {
        return false;
    }

    if (connection.saveData) {
        return true;
    }

    const type = String(connection.effectiveType || "");
    return type === "slow-2g" || type === "2g" || type === "3g";
}

/**
 * @param {() => void} task
 * @param {{ timeoutMs?: number, force?: boolean }} [options]
 */
function scheduleIdleTask(task, { timeoutMs = 3000, force = false } = {}) {
    if (typeof window === "undefined" || typeof task !== "function") {
        return;
    }

    if (!force && isSlowConnection()) {
        return;
    }

    if (typeof window.requestIdleCallback === "function") {
        window.requestIdleCallback(() => task(), { timeout: timeoutMs });
        return;
    }

    window.setTimeout(task, Math.min(timeoutMs, 2000));
}

/**
 * Panels eager в dockKit — prefetch no-op (совместимость вызовов layout).
 * Не гейтить dock каталогом.
 */
function prefetchDockPanels(panelIds = Object.keys(DOCK_PANEL_LOADERS)) {
    if (typeof window === "undefined") {
        return;
    }

    for (const id of panelIds) {
        const load = DOCK_PANEL_LOADERS[id];
        if (load) {
            void load();
        }
    }
}

export function scheduleIdlePrefetchDockPanels() {
    scheduleIdleTask(() => {
        prefetchDockPanels(["cart", "profile", "favorites"]);
    });
}

/**
 * Prefetch cart checkout body + wizard + первый step (outer CartDockPanel лёгкий).
 */
export function scheduleIdlePrefetchCheckoutWizard() {
    scheduleIdleTask(() => {
        void import("../../../components/layout/dock/panels/CartCheckoutBody.vue");
        void import("../../checkout/application/CheckoutWizardHost.vue");
        void import("../../../components/checkout/CheckoutCartStep.vue");
    });
}

let bootstrapInitialized = false;
let deferredClientStarted = false;
let cleanupProcesses = [];
/** @type {null | { teardown?: () => void }} */
let deferredRealtime = null;

/**
 * Critical path: storage + лёгкие процессы.
 * Echo / WebPush / favorites sync / checkout session — idle после dock.
 */
export function useAppBootstrap() {
    if (!bootstrapInitialized) {
        const userStore = useUserStore();
        const favoritesStore = useFavoritesStore();
        const uiStore = useUiStore();
        const catalogStore = useCatalogStore();

        userStore.initFromStorage();
        favoritesStore.initFromStorage();
        uiStore.initFromStorage();
        catalogStore.initFromStorage();

        cleanupProcesses = [
            useSessionLifecycleProcess(),
            useGiftAutoPromptProcess(),
            useCompanyClosedNoticeProcess(),
            useClientFavoritesProcess(),
            useDockCartAffordance(),
        ];

        bootstrapInitialized = true;
    }

    return {
        dispose() {
            cleanupProcesses.forEach((process) => process.dispose?.());
            cleanupProcesses = [];
            deferredRealtime?.teardown?.();
            deferredRealtime = null;
            deferredClientStarted = false;
            bootstrapInitialized = false;
        },
    };
}

/**
 * Non-critical client side-effects после dock/interactive.
 * Authed favorites: local storage уже в critical; syncFromServer — здесь.
 */
export function scheduleDeferredClientSideEffects() {
    scheduleIdleTask(
        () => {
            if (deferredClientStarted) {
                return;
            }
            deferredClientStarted = true;

            deferredRealtime = useClientOrderRealtime();
            useClientWebPush();
            void bootstrapCheckoutSession();
            void bootstrapClientFavorites();
        },
        { timeoutMs: 2500, force: true },
    );
}
