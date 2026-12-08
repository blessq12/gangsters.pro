import { defineAsyncComponent } from "vue";
import DockPanelAsyncError from "./panels/DockPanelAsyncError.vue";
import DockPanelAsyncLoading from "./panels/DockPanelAsyncLoading.vue";

/** @type {Record<string, () => Promise<{ default: import('vue').Component }>>} */
export const DOCK_PANEL_LOADERS = {
    profile: () => import("./panels/ProfileDockPanel.vue"),
    cart: () => import("./panels/CartDockPanel.vue"),
    favorites: () => import("./panels/FavoritesDockPanel.vue"),
};

/**
 * Единый список вкладок дока (метаданные без привязки к платформе).
 * @type {ReadonlyArray<{ id: string, label: string, iconClass: string }>}
 */
const DOCK_META = Object.freeze([
    { id: "cart", label: "Корзина", iconClass: "mdi-cart-outline" },
    { id: "profile", label: "Профиль", iconClass: "mdi-account-circle-outline" },
    { id: "favorites", label: "Избранное", iconClass: "mdi-heart-outline" },
]);

/**
 * @param {() => Promise<{ default: import('vue').Component }>} loader
 */
function createDockPanelAsync(loader) {
    return defineAsyncComponent({
        loader,
        loadingComponent: DockPanelAsyncLoading,
        errorComponent: DockPanelAsyncError,
        /** Сразу shell, не пустой placeholder. */
        delay: 0,
        timeout: 20000,
        onError(error, retry, fail, attempts) {
            console.error("dock panel chunk failed", error);
            if (attempts <= 2) {
                retry();
                return;
            }
            fail();
        },
    });
}

/** Единый список вкладок дока для мобильной и десктопной разметки. */
function createDockItems() {
    return DOCK_META.map((meta) => {
        const load = DOCK_PANEL_LOADERS[meta.id];
        if (!load) {
            throw new Error(`createDockItems: no loader for id "${meta.id}"`);
        }
        return { ...meta, content: createDockPanelAsync(load) };
    });
}

export const dockItems = createDockItems();
