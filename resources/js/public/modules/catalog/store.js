import { defineStore } from "pinia";
import { httpClient } from "../../platform/httpClient";
import { mapCatalogTreeFromPayload } from "./domain/buildCatalogTree";
import {
    CATALOG_DESKTOP_MIN_PX,
    cardsPerRowOptionsForBand,
    defaultCardsPerRowForBand,
    normalizeDesktopCardsPerRow,
    resolveCatalogGridBand,
} from "./domain/catalogLayoutBreakpoints";
import { mapApiError } from "../../platform/mapApiError";

const CATALOG_STORAGE_KEY = "gangsters_catalog";
/** Sync with uiStore / Tailwind `md`. */
const DESKTOP_MEDIA_QUERY = `(min-width: ${CATALOG_DESKTOP_MIN_PX}px)`;

let cardsPerRowViewportListenerAttached = false;

/**
 * Дефолт mobile-вида каталога: на узком экране — горизонтальный список,
 * на desktop (поле почти не используется) — grid.
 * @returns {"grid"|"horizontal"}
 */
function resolveDefaultMobileCardViewMode() {
    if (typeof window === "undefined") {
        return "horizontal";
    }

    try {
        return window.matchMedia(DESKTOP_MEDIA_QUERY).matches
            ? "grid"
            : "horizontal";
    } catch {
        return "horizontal";
    }
}

function normalizeMobileCardViewMode(value) {
    return value === "grid" || value === "horizontal"
        ? value
        : resolveDefaultMobileCardViewMode();
}

export const useCatalogStore = defineStore("catalog", {
    state: () => ({
        categories: [],
        accompanyingCategories: [],
        complementProducts: [],
        loading: false,
        error: null,
        selectedCategoryId: null,
        selectedProduct: null,
        hasLoaded: false,
        selectedTag: null,
        /** phone | tabletPortrait | tabletLandscape | desktop — по innerWidth. */
        catalogGridBand: resolveCatalogGridBand(),
        desktopCardsPerRow: defaultCardsPerRowForBand(resolveCatalogGridBand()),
        mobileCardViewMode: resolveDefaultMobileCardViewMode(),
    }),
    getters: {
        flatProducts(state) {
            return state.categories.flatMap((entry) => entry.products || []);
        },
        filteredProducts(state) {
            if (state.selectedCategoryId == null || state.selectedCategoryId === "") {
                return this.flatProducts;
            }

            const selected = state.selectedCategoryId;
            const entry = state.categories.find((c) => {
                const id = c.category.id;
                const slug = c.category.slug;
                return (
                    id != null && Number(selected) === Number(id) ||
                    (slug && String(selected) === String(slug))
                );
            });
            if (!entry) {
                return [];
            }

            return entry.products || [];
        },
        /**
         * Лента меню: все категории; фильтр только по тегу.
         * Активная категория бара — scroll-spy, не фильтр ленты.
         */
        menuSections(state) {
            const selectedTag = this.selectedTag;
            const byTag = (product) => {
                if (!selectedTag) return true;
                const tags = Array.isArray(product.tags) ? product.tags : [];
                return tags.some((tag) => String(tag?.code) === String(selectedTag));
            };

            const orderMap = new Map(
                state.categories.map((entry, index) => [
                    entry?.category?.id ?? entry?.category?.slug ?? null,
                    index,
                ]),
            );

            return state.categories
                .map((entry) => {
                    const base = Array.isArray(entry?.products) ? entry.products : [];
                    const products = base.filter((p) => byTag(p));
                    return {
                        id: entry?.category?.id ?? entry?.category?.slug ?? null,
                        name: entry?.category?.name || "Без категории",
                        products,
                    };
                })
                .filter((section) => section.products.length > 0)
                .sort((a, b) => (orderMap.get(a.id) ?? 0) - (orderMap.get(b.id) ?? 0));
        },
        menuProducts() {
            return this.menuSections.flatMap((section) => section.products);
        },
        categoryTabs(state) {
            return state.categories.map((entry) => ({
                id: entry.category.id,
                name: entry.category.name,
                uri: entry.category.slug,
            }));
        },
        tagTabs() {
            const map = new Map();
            this.flatProducts.forEach((product) => {
                const tags = Array.isArray(product.tags) ? product.tags : [];
                tags.forEach((tag) => {
                    const code = String(tag?.code || "").trim();
                    if (!code || map.has(code)) return;

                    map.set(code, {
                        id: code,
                        name: String(tag?.label || code),
                    });
                });
            });

            return Array.from(map.values());
        },
        cardsPerRowOptions(state) {
            return cardsPerRowOptionsForBand(state.catalogGridBand);
        },
    },
    actions: {
        initFromStorage() {
            if (typeof window === "undefined") return;

            this.catalogGridBand = resolveCatalogGridBand();

            try {
                const raw = window.localStorage.getItem(CATALOG_STORAGE_KEY);
                if (!raw) {
                    this.mobileCardViewMode = resolveDefaultMobileCardViewMode();
                    this.desktopCardsPerRow = defaultCardsPerRowForBand(
                        this.catalogGridBand,
                    );
                    this.persist();
                    this.initCardsPerRowViewportSync();
                    return;
                }

                const parsed = JSON.parse(raw);
                if (!parsed || typeof parsed !== "object") {
                    this.mobileCardViewMode = resolveDefaultMobileCardViewMode();
                    this.desktopCardsPerRow = defaultCardsPerRowForBand(
                        this.catalogGridBand,
                    );
                    this.persist();
                    this.initCardsPerRowViewportSync();
                    return;
                }

                if ("selectedCategoryId" in parsed) {
                    this.selectedCategoryId = parsed.selectedCategoryId ?? null;
                }
                if ("selectedTag" in parsed) {
                    this.selectedTag = parsed.selectedTag ?? null;
                }
                if ("desktopCardsPerRow" in parsed) {
                    this.desktopCardsPerRow = normalizeDesktopCardsPerRow(
                        parsed.desktopCardsPerRow,
                        this.catalogGridBand,
                    );
                } else {
                    this.desktopCardsPerRow = defaultCardsPerRowForBand(
                        this.catalogGridBand,
                    );
                }
                if ("mobileCardViewMode" in parsed) {
                    this.mobileCardViewMode = normalizeMobileCardViewMode(parsed.mobileCardViewMode);
                } else {
                    this.mobileCardViewMode = resolveDefaultMobileCardViewMode();
                }

                this.persist();
            } catch (e) {
                console.error("Failed to init catalog store from localStorage", e);
            }

            this.initCardsPerRowViewportSync();
        },

        /**
         * Слушает ширину viewport (resize / orientation): выставляет дефолт колонок.
         * portrait 2 · landscape 3 · desktop 3|4 (выбор сохраняется, если валиден).
         */
        initCardsPerRowViewportSync() {
            if (typeof window === "undefined") return;
            if (cardsPerRowViewportListenerAttached) {
                this.syncCardsPerRowToViewport();
                return;
            }

            const apply = () => {
                this.syncCardsPerRowToViewport();
            };

            apply();
            cardsPerRowViewportListenerAttached = true;

            window.addEventListener("resize", apply, { passive: true });
            window.addEventListener("orientationchange", apply, {
                passive: true,
            });
        },

        syncCardsPerRowToViewport() {
            const band = resolveCatalogGridBand();
            const prevBand = this.catalogGridBand;
            const prev = this.desktopCardsPerRow;
            this.catalogGridBand = band;

            let next = prev;
            if (
                band === "tabletPortrait" ||
                band === "tabletLandscape" ||
                band === "phone"
            ) {
                // Планшет/телефон: всегда дефолт band (ротация portrait↔landscape).
                next = defaultCardsPerRowForBand(band);
            } else if (band === "desktop") {
                // Desktop: сохраняем 3|4, иначе дефолт 3.
                next = normalizeDesktopCardsPerRow(prev, band);
                if (prevBand !== "desktop") {
                    // Пришли с планшета — ставим дефолт desktop, не тащим «2».
                    next = defaultCardsPerRowForBand(band);
                }
            }

            if (next !== prev || prevBand !== band) {
                this.desktopCardsPerRow = next;
                this.persist();
            }
        },

        persist() {
            if (typeof window === "undefined") return;

            window.localStorage.setItem(
                CATALOG_STORAGE_KEY,
                JSON.stringify({
                    selectedCategoryId: this.selectedCategoryId,
                    selectedTag: this.selectedTag,
                    desktopCardsPerRow: this.desktopCardsPerRow,
                    mobileCardViewMode: this.mobileCardViewMode,
                }),
            );
        },
        setSelectedCategoryId(categoryId) {
            this.selectedCategoryId = categoryId ?? null;
            this.persist();
        },
        setSelectedTag(tagCode) {
            this.selectedTag = tagCode ?? null;
            this.persist();
        },
        setSelectedProduct(product) {
            this.selectedProduct = product ?? null;
        },
        setDesktopCardsPerRow(value) {
            this.desktopCardsPerRow = normalizeDesktopCardsPerRow(
                value,
                this.catalogGridBand,
            );
            this.persist();
        },
        setMobileCardViewMode(value) {
            this.mobileCardViewMode = normalizeMobileCardViewMode(value);
            this.persist();
        },

        /**
         * Сбрасывает category/tag из localStorage, если после загрузки дерева
         * они больше не существуют (иначе menuProducts пустой при живых данных).
         */
        sanitizePersistedFiltersAfterLoad() {
            const categories = this.categories;
            if (!Array.isArray(categories) || categories.length === 0) {
                return;
            }

            let changed = false;
            const sel = this.selectedCategoryId;
            if (sel != null && sel !== "") {
                const found = categories.some((entry) => {
                    const id = entry.category?.id;
                    const slug = entry.category?.slug;
                    return (
                        (id != null && Number(sel) === Number(id)) ||
                        (slug && String(sel) === String(slug))
                    );
                });
                if (!found) {
                    this.selectedCategoryId = null;
                    changed = true;
                }
            }

            const tag = this.selectedTag;
            if (tag) {
                const flat = categories.flatMap((e) => e.products || []);
                const tagOk = flat.some((product) => {
                    const tags = Array.isArray(product.tags) ? product.tags : [];
                    return tags.some((t) => String(t?.code) === String(tag));
                });
                if (!tagOk) {
                    this.selectedTag = null;
                    changed = true;
                }
            }

            if (changed) {
                this.persist();
            }
        },

        async fetchAll() {
            this.loading = true;
            this.error = null;

            try {
                const response = await httpClient.get("/api/catalog");
                const tree = mapCatalogTreeFromPayload(response?.data || {});
                this.categories = Array.isArray(tree?.categories)
                    ? tree.categories
                    : [];
                this.accompanyingCategories = Array.isArray(
                    tree?.accompanyingCategories,
                )
                    ? tree.accompanyingCategories
                    : [];
                this.complementProducts = Array.isArray(tree?.complementProducts)
                    ? tree.complementProducts
                    : [];
                this.sanitizePersistedFiltersAfterLoad();

                this.hasLoaded = true;
            } catch (e) {
                console.error("Failed to fetch catalog", e);
                this.error = mapApiError(
                    e,
                    "Не удалось загрузить каталог. Попробуйте обновить страницу.",
                );
            } finally {
                this.loading = false;
            }
        },
    },
});
