import { inject, provide } from "vue";

/** Якорь Teleport для CheckoutStepNav вне scroll body. */
export const CHECKOUT_DOCK_NAV_TARGET_ID = "checkout-dock-nav-root";

const CHECKOUT_DOCK_NAV_KEY = Symbol("checkoutDockNav");

/**
 * Host в CartDockPanel: footer target вне data-dock-panel-scroll.
 */
export function provideCheckoutDockNav() {
    const api = {
        targetId: CHECKOUT_DOCK_NAV_TARGET_ID,
        selector: `#${CHECKOUT_DOCK_NAV_TARGET_ID}`,
    };
    provide(CHECKOUT_DOCK_NAV_KEY, api);
    return api;
}

/**
 * @returns {{ targetId: string, selector: string }|null}
 */
export function useCheckoutDockNav() {
    return inject(CHECKOUT_DOCK_NAV_KEY, null);
}
