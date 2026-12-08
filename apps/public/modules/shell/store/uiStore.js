import { defineStore } from "pinia";
import { isStandaloneDisplayMode } from "../application/motionPolicy";
import { useShellStore } from "./shellStore";

const UI_STORAGE_KEY = "gangsters_ui";
const DEFAULT_DOCK_BADGES = {
    profile: 0,
    cart: 0,
    favorites: 0,
    notifications: 0,
};

const DESKTOP_MEDIA_QUERY = "(min-width: 768px)"; // Tailwind `md`
/** Debounce mq change — iOS PWA/Safari flicker не должен remount'ить MainLayout mid-Transition. */
const DEVICE_MODE_DEBOUNCE_MS = 200;
let deviceListenerAttached = false;
/** @type {ReturnType<typeof setTimeout> | null} */
let deviceModeDebounceTimer = null;
let deviceModeLockedForStandalone = false;

export const useUiStore = defineStore("ui", {
    state: () => ({
        showBottomNav: false,
        /** Home scroll: полупрозрачность chrome (док + бар категорий). Не persist. */
        chromeScrollDimmed: false,
        /** Home: док скрыт из‑за футера / конца страницы. Не persist. */
        dockBlockedByFooter: false,
        isMobileMenuOpen: false,
        deviceMode: "mobile",
        dockActiveId: null,
        dockBadges: { ...DEFAULT_DOCK_BADGES },
        /** Сигнал для CartDockPanel: запустить handleStartCheckout (не persist). */
        pendingCheckoutStart: false,
        checkoutWizardStep: "cart",
        showGiftSelectionModal: false,
        giftModalSource: null,
        giftAutoPromptDismissed: false,
        showClosedForOrdersModal: false,
        catalogSearchOpen: false,
        /** Компактный выбор размера порции (не ProductDetail). */
        showSizePickerModal: false,
        sizePickerProduct: null,
        sizePickerPreselectCode: null,
        /** Смена размера существующей линии: { productId, sizeCode, qty }. */
        sizePickerReplace: null,
    }),
    getters: {
        resolvedDockBadges:
            (state) =>
            (cartCount = 0, favoritesCount = 0) => ({
                ...state.dockBadges,
                profile: 0,
                cart: Number(cartCount) || 0,
                favorites: Number(favoritesCount) || 0,
            }),
    },
    actions: {
        initFromStorage() {
            if (typeof window === "undefined") return;

            try {
                const raw = window.localStorage.getItem(UI_STORAGE_KEY);
                if (!raw) return;

                const parsed = JSON.parse(raw);
                if (!parsed || typeof parsed !== "object") return;

                if (typeof parsed.showBottomNav === "boolean") {
                    this.showBottomNav = parsed.showBottomNav;
                }

                if (typeof parsed.isMobileMenuOpen === "boolean") {
                    this.isMobileMenuOpen = parsed.isMobileMenuOpen;
                }

                if ("dockActiveId" in parsed) {
                    this.dockActiveId = parsed.dockActiveId ?? null;
                    if (this.dockActiveId === "delivery") {
                        this.dockActiveId = null;
                    }
                }

                if (parsed.dockBadges && typeof parsed.dockBadges === "object") {
                    this.dockBadges = {
                        ...this.dockBadges,
                        ...parsed.dockBadges,
                    };
                }
                this.dockBadges.profile = 0;
            } catch (e) {
                console.error("Failed to init ui store from localStorage", e);
            }
        },
        persist() {
            if (typeof window === "undefined") return;

            window.localStorage.setItem(
                UI_STORAGE_KEY,
                JSON.stringify({
                    showBottomNav: this.showBottomNav,
                    isMobileMenuOpen: this.isMobileMenuOpen,
                    dockActiveId: this.dockActiveId,
                    dockBadges: this.dockBadges,
                }),
            );
        },
        setChromeScrollDimmed(value) {
            this.chromeScrollDimmed = Boolean(value);
        },
        setDockBlockedByFooter(value) {
            this.dockBlockedByFooter = Boolean(value);
        },
        setShowBottomNav(value) {
            this.showBottomNav = Boolean(value);
            this.persist();
        },
        toggleBottomNav() {
            this.showBottomNav = !this.showBottomNav;
            this.persist();
        },
        setDockActive(id) {
            const shellStore = useShellStore();
            if (!shellStore.dockReady) {
                shellStore.enqueueDockOpen(id);
                return;
            }

            this.applyDockActive(id);
        },
        applyDockActive(id) {
            this.dockActiveId = this.dockActiveId === id ? null : id;
            if (this.dockActiveId) {
                this.showBottomNav = true;
                this.chromeScrollDimmed = false;
                this.dockBlockedByFooter = false;
            }
            this.persist();
        },
        /** Закрыть только панель дока; нижний бар (табы) не трогаем. */
        closeDockPanel() {
            if (this.dockActiveId === null) return;
            this.dockActiveId = null;
            this.persist();
        },
        requestCheckoutStart() {
            this.pendingCheckoutStart = true;
        },
        consumeCheckoutStart() {
            this.pendingCheckoutStart = false;
        },
        setCheckoutWizardStep(step) {
            this.checkoutWizardStep = step;
        },
        openGiftSelectionModal({ source = "manual" } = {}) {
            if (this.checkoutWizardStep !== "confirm") {
                return;
            }
            this.giftModalSource = source;
            this.showGiftSelectionModal = true;
        },
        closeGiftSelectionModal({ dismissAuto = false } = {}) {
            this.showGiftSelectionModal = false;
            if (dismissAuto) {
                this.giftAutoPromptDismissed = true;
            }
            this.giftModalSource = null;
        },
        openClosedForOrdersModal() {
            this.showClosedForOrdersModal = true;
        },
        closeClosedForOrdersModal() {
            this.showClosedForOrdersModal = false;
        },
        openCatalogSearch() {
            this.catalogSearchOpen = true;
        },
        closeCatalogSearch() {
            this.catalogSearchOpen = false;
        },
        /**
         * @param {{
         *   product: object,
         *   preselectCode?: string|null,
         *   replace?: { productId: number, sizeCode: string|null, qty: number }|null,
         * }} options
         */
        openSizePicker({ product, preselectCode = null, replace = null } = {}) {
            if (!product || !product.id) {
                return;
            }
            this.sizePickerProduct = product;
            this.sizePickerPreselectCode =
                preselectCode != null && String(preselectCode).trim() !== ""
                    ? String(preselectCode).trim()
                    : null;
            this.sizePickerReplace = replace && typeof replace === "object" ? replace : null;
            this.showSizePickerModal = true;
        },
        closeSizePicker() {
            this.showSizePickerModal = false;
            this.sizePickerProduct = null;
            this.sizePickerPreselectCode = null;
            this.sizePickerReplace = null;
        },
        resetGiftAutoPromptDismissed() {
            this.giftAutoPromptDismissed = false;
        },
        setMobileMenuOpen(value) {
            this.isMobileMenuOpen = Boolean(value);
            this.persist();
        },
        toggleMobileMenu() {
            this.isMobileMenuOpen = !this.isMobileMenuOpen;
            this.persist();
        },
        /**
         * Определяем вертикаль (mobile/desktop) на старте и при ресайзе.
         * Важно: boundary синхронизируем с Tailwind `md` (768px).
         * Standalone PWA: первый apply фиксируем — mq flicker не уничтожает layout + Transition.
         */
        initDeviceMode() {
            if (typeof window === "undefined") return;
            const mq = window.matchMedia(DESKTOP_MEDIA_QUERY);
            const standalone = isStandaloneDisplayMode();

            const applyNow = () => {
                if (deviceModeLockedForStandalone) {
                    return;
                }
                this.deviceMode = mq.matches ? "desktop" : "mobile";
                if (standalone) {
                    deviceModeLockedForStandalone = true;
                }
            };

            const applyDebounced = () => {
                if (deviceModeLockedForStandalone) {
                    return;
                }
                if (deviceModeDebounceTimer != null) {
                    clearTimeout(deviceModeDebounceTimer);
                }
                deviceModeDebounceTimer = setTimeout(() => {
                    deviceModeDebounceTimer = null;
                    applyNow();
                }, DEVICE_MODE_DEBOUNCE_MS);
            };

            applyNow();

            if (deviceListenerAttached) return;
            deviceListenerAttached = true;

            // Standalone: не слушаем mq — layout не переключаем после первого paint.
            if (standalone) {
                return;
            }

            // Safari/старые браузеры: используем addListener как fallback.
            if (typeof mq.addEventListener === "function") {
                mq.addEventListener("change", applyDebounced);
                return;
            }

            if (typeof mq.addListener === "function") {
                mq.addListener(applyDebounced);
            }
        },
        setDockBadges(partial) {
            if (!partial || typeof partial !== "object") return;
            this.dockBadges = {
                ...this.dockBadges,
                ...partial,
            };
            this.dockBadges.profile = 0;
            this.persist();
        },
        resetDockBadges() {
            this.dockBadges = { ...DEFAULT_DOCK_BADGES };
            this.persist();
        },
        clear() {
            this.showBottomNav = false;
            this.chromeScrollDimmed = false;
            this.dockBlockedByFooter = false;
            this.isMobileMenuOpen = false;
            this.dockActiveId = null;
            this.dockBadges = { ...DEFAULT_DOCK_BADGES };
            this.pendingCheckoutStart = false;
            this.showGiftSelectionModal = false;
            this.giftModalSource = null;
            this.giftAutoPromptDismissed = false;
            this.showClosedForOrdersModal = false;
            this.catalogSearchOpen = false;
            this.showSizePickerModal = false;
            this.sizePickerProduct = null;
            this.sizePickerPreselectCode = null;
            this.sizePickerReplace = null;
            if (typeof window !== "undefined") {
                window.localStorage.removeItem(UI_STORAGE_KEY);
            }
        },
    },
});
