import { inject, provide, shallowRef } from "vue";

/** Рендер CTA в #footer DockPanelLayout (вне scroll body), без Teleport. */
const CHECKOUT_SHEET_NAV_KEY = Symbol("checkoutSheetNav");

/**
 * Host в CartDockPanel: держит render-функцию слота #nav.
 */
export function provideCheckoutSheetNav() {
    const renderFn = shallowRef(null);
    const revision = shallowRef(0);

    function setNavSlot(fn) {
        renderFn.value = typeof fn === "function" ? fn : null;
        revision.value += 1;
    }

    function clearNavSlot() {
        if (renderFn.value == null) return;
        renderFn.value = null;
        revision.value += 1;
    }

    const api = { renderFn, revision, setNavSlot, clearNavSlot };
    provide(CHECKOUT_SHEET_NAV_KEY, api);
    return api;
}

/**
 * @returns {{ renderFn: import('vue').ShallowRef, revision: import('vue').ShallowRef, setNavSlot: Function, clearNavSlot: Function }|null}
 */
export function useCheckoutSheetNav() {
    return inject(CHECKOUT_SHEET_NAV_KEY, null);
}
