import { defineStore } from "pinia";
import { DOMAIN_EVENTS, emitDomainEvent } from "../../../platform/domainEvents";
import { useUserStore } from "./userStore";
import {
    fetchClientFavoritesRequest,
    mergeGuestFavoritesRequest,
    removeClientFavoriteRequest,
    toggleClientFavoriteRequest,
} from "../../../api/client";
import {
    buildMergeGuestFavoritesPayload,
    buildToggleFavoritePayload,
    extractFavoritesList,
    normalizeFavoritesList,
    normalizeProductSnapshot,
} from "../application/favoritesContract";
import { isAxiosUnauthorized } from "../../../platform/mapApiError";

const FAVORITES_STORAGE_KEY = "gangsters_favorites";

function isAuthenticatedClient() {
    const userStore = useUserStore();
    return Boolean(userStore.token && userStore.profile?.id);
}

export const useFavoritesStore = defineStore("favorites", {
    state: () => ({
        items: [],
        loading: false,
        error: null,
    }),
    getters: {
        favorites(state) {
            return state.items;
        },
        count(state) {
            return state.items.length;
        },
        isFavorite: (state) => (id) =>
            state.items.some((item) => Number(item.productId) === Number(id)),
    },
    actions: {
        initFromStorage() {
            if (typeof window === "undefined" || isAuthenticatedClient()) {
                return;
            }

            const parsed = (() => {
                try {
                    const raw = window.localStorage.getItem(FAVORITES_STORAGE_KEY);
                    if (!raw) return null;
                    return JSON.parse(raw);
                } catch {
                    return null;
                }
            })();

            if (parsed && Array.isArray(parsed.items)) {
                this.applyLocalSnapshot(parsed.items);
            }
        },

        persistToLocalStorage() {
            if (typeof window === "undefined" || isAuthenticatedClient()) {
                return;
            }

            window.localStorage.setItem(
                FAVORITES_STORAGE_KEY,
                JSON.stringify({ items: this.items }),
            );
        },

        clearLocalStorage() {
            if (typeof window === "undefined") {
                return;
            }

            window.localStorage.removeItem(FAVORITES_STORAGE_KEY);
        },

        applyLocalSnapshot(list) {
            this.items = normalizeFavoritesList(list);
            emitDomainEvent(DOMAIN_EVENTS.FAVORITES_CHANGED, {
                items: this.items,
            });
        },

        applyServerSnapshot(list) {
            this.items = normalizeFavoritesList(list);
            emitDomainEvent(DOMAIN_EVENTS.FAVORITES_CHANGED, {
                items: this.items,
            });
        },

        /** Применить favorites из ответа API, если они есть. */
        reconcileFromResponse(data) {
            const list = extractFavoritesList(data);
            if (list == null) {
                return false;
            }
            this.applyServerSnapshot(list);
            return true;
        },

        buildTogglePayload(product) {
            return buildToggleFavoritePayload(product);
        },

        toggleLocalFavorite(product) {
            const productId = typeof product === "object" ? product?.id : product;
            if (!productId) return;

            const id = Number(productId);
            const exists = this.items.some((item) => Number(item.productId) === id);

            if (exists) {
                this.items = this.items.filter((item) => Number(item.productId) !== id);
            } else {
                this.items.push({
                    productId: id,
                    productSnapshot: normalizeProductSnapshot(product),
                });
            }

            this.persistToLocalStorage();
            emitDomainEvent(DOMAIN_EVENTS.FAVORITES_CHANGED, {
                items: this.items,
            });
        },

        removeLocalFavorite(productId) {
            const id = Number(productId);
            this.items = this.items.filter((item) => Number(item.productId) !== id);
            this.persistToLocalStorage();
            emitDomainEvent(DOMAIN_EVENTS.FAVORITES_CHANGED, {
                items: this.items,
            });
        },

        async syncFromServer() {
            if (!isAuthenticatedClient()) {
                this.initFromStorage();
                return;
            }

            this.loading = true;
            this.error = null;
            try {
                const data = await fetchClientFavoritesRequest();
                this.reconcileFromResponse(data);
            } catch (error) {
                if (isAxiosUnauthorized(error)) {
                    // Не трогаем клиентскую сессию из избранного — auth живёт в userStore/profile.
                    this.error = null;
                    this.initFromStorage();
                    return;
                }

                console.error("syncFromServer favorites", error);
                this.error = error?.response?.data?.message || "Не удалось загрузить избранное.";
                throw error;
            } finally {
                this.loading = false;
            }
        },

        async mergeGuestIntoServer() {
            if (!isAuthenticatedClient()) {
                return;
            }

            const guestItems = (() => {
                if (typeof window === "undefined") return null;
                try {
                    const raw = window.localStorage.getItem(FAVORITES_STORAGE_KEY);
                    if (!raw) return null;
                    return JSON.parse(raw)?.items;
                } catch {
                    return null;
                }
            })();
            const localItems =
                Array.isArray(guestItems) && guestItems.length > 0 ? guestItems : this.items;

            this.loading = true;
            this.error = null;
            try {
                if (Array.isArray(localItems) && localItems.length > 0) {
                    const data = await mergeGuestFavoritesRequest(
                        buildMergeGuestFavoritesPayload(localItems),
                    );
                    this.reconcileFromResponse(data);
                } else {
                    await this.syncFromServer();
                }

                this.clearLocalStorage();
            } catch (error) {
                if (isAxiosUnauthorized(error)) {
                    this.error = null;
                    this.initFromStorage();
                    return;
                }

                console.error("mergeGuestIntoServer", error);
                this.error =
                    error?.response?.data?.message || "Не удалось синхронизировать избранное.";
                throw error;
            } finally {
                this.loading = false;
            }
        },

        async toggleFavorite(product) {
            const productId = typeof product === "object" ? product?.id : product;
            if (!productId) return;

            if (!isAuthenticatedClient()) {
                this.toggleLocalFavorite(product);
                return;
            }

            const snapshotBefore = this.items.map((item) => ({ ...item }));
            this.toggleLocalFavorite(product);

            this.loading = true;
            this.error = null;
            try {
                const data = await toggleClientFavoriteRequest(
                    productId,
                    this.buildTogglePayload(product),
                );
                this.reconcileFromResponse(data);
            } catch (e) {
                this.applyLocalSnapshot(snapshotBefore);
                console.error("toggleFavorite", e);
                this.error = e?.response?.data?.message || "Не удалось обновить избранное.";
                throw e;
            } finally {
                this.loading = false;
            }
        },

        async removeFavorite(productId) {
            if (!productId) return;

            if (!isAuthenticatedClient()) {
                this.removeLocalFavorite(productId);
                return;
            }

            const snapshotBefore = this.items.map((item) => ({ ...item }));
            this.removeLocalFavorite(productId);

            this.loading = true;
            this.error = null;
            try {
                const data = await removeClientFavoriteRequest(productId);
                this.reconcileFromResponse(data);
            } catch (e) {
                this.applyLocalSnapshot(snapshotBefore);
                console.error("removeFavorite", e);
                this.error = e?.response?.data?.message || "Не удалось обновить избранное.";
                throw e;
            } finally {
                this.loading = false;
            }
        },

        async clear() {
            const ids = this.items.map((i) => i.productId);
            for (const id of ids) {
                await this.removeFavorite(id);
            }
        },

        restoreGuestStateAfterLogout() {
            this.$patch({ loading: false, error: null });
            this.initFromStorage();
        },
    },
});
