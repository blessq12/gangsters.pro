import CartDockPanel from "./panels/CartDockPanel.vue";
import FavoritesDockPanel from "./panels/FavoritesDockPanel.vue";
import ProfileDockPanel from "./panels/ProfileDockPanel.vue";

/**
 * Панели дока — eager (не defineAsyncComponent).
 * Async+loadingComponent давал вечный «Загрузка панели…» на cold open
 * (chunk/remount), без явного error. Catalog не гейтит dock.
 */
const DOCK_PANELS = Object.freeze({
    cart: CartDockPanel,
    profile: ProfileDockPanel,
    favorites: FavoritesDockPanel,
});

/**
 * Совместимость с idle-prefetch: модули уже в бандле, resolve сразу.
 * @type {Record<string, () => Promise<{ default: import('vue').Component }>>}
 */
export const DOCK_PANEL_LOADERS = {
    profile: () => Promise.resolve({ default: ProfileDockPanel }),
    cart: () => Promise.resolve({ default: CartDockPanel }),
    favorites: () => Promise.resolve({ default: FavoritesDockPanel }),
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

/** Единый список вкладок дока для мобильной и десктопной разметки. */
function createDockItems() {
    return DOCK_META.map((meta) => {
        const content = DOCK_PANELS[meta.id];
        if (!content) {
            throw new Error(`createDockItems: no panel for id "${meta.id}"`);
        }
        return { ...meta, content };
    });
}

export const dockItems = createDockItems();
