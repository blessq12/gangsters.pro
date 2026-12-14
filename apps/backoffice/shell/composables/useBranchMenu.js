import { ref } from "vue";
import {
    getCatalog,
    getItemPrices,
    listCatalogCategories,
    listCatalogSets,
} from "../../api/catalog.js";
import { useApi } from "./useApi.js";

/**
 * Единый контракт выбора из Branch Menu (JSDoc — источник правды для listeners).
 *
 * @typedef {Object} BranchMenuSizeOffer
 * @property {string} code
 * @property {string} label
 * @property {string} unit
 * @property {number|null} amount
 * @property {number} price_rubles
 * @property {number} price_kopecks
 * @property {boolean} available
 *
 * @typedef {Object} BranchMenuItem
 * @property {string} key
 * @property {number} id
 * @property {'product'|'set'} kind
 * @property {string} name
 * @property {number|null} price_rubles  from-price для grid / цена без grid
 * @property {number|null} price_kopecks
 * @property {BranchMenuSizeOffer[]} sizes  пусто = без выбора размера
 * @property {boolean} has_sizes
 * @property {Array<{product_id:number, name?:string, quantity:number, size_code?:string|null, size_label?:string|null}>} composition
 * @property {string[]} ingredients
 * @property {string} tech_card_text
 * @property {string} description
 * @property {number|null} weight
 * @property {string} image_url
 * @property {number|null} image_focus_x
 * @property {number|null} image_focus_y
 *
 * @typedef {Object} BranchMenuSelectPayload
 * @property {'product'|'set'} kind
 * @property {number} id
 * @property {number} product_id  alias id (product или set)
 * @property {string} name
 * @property {string|null} size_code  обязателен для product с has_sizes
 * @property {string|null} size_label
 * @property {number|null} price_rubles
 * @property {number|null} price_kopecks
 * @property {Array<{product_id:number, name?:string, quantity:number, size_code?:string|null, size_label?:string|null}>} [composition]
 */

/**
 * Меню филиала для POS-панели и поиска (категории → items + sizes).
 */
export function useBranchMenu() {
    const menuApi = useApi();
    /** @type {import('vue').Ref<Array<{ id: string, label: string, items: BranchMenuItem[] }>>} */
    const categories = ref([]);

    /**
     * @param {Record<string, unknown>|null|undefined} product
     * @returns {string[]}
     */
    function productIngredients(product) {
        return Array.isArray(product?.ingredients)
            ? product.ingredients.map((row) => String(row))
            : [];
    }

    /**
     * @param {Record<string, unknown>|null|undefined} product
     * @returns {string}
     */
    function productTechCardText(product) {
        return String(product?.tech_card_search || "").trim();
    }

    /**
     * @param {unknown} amount
     * @returns {number|null}
     */
    function toAmount(amount) {
        if (amount == null || amount === "") {
            return null;
        }
        const num = Number(amount);
        return Number.isFinite(num) ? num : null;
    }

    /**
     * @param {number} entryId
     * @param {Map<number, Record<string, unknown>>} productById
     * @param {Map<number, Array<Record<string, unknown>>>} offersByProductId
     * @returns {BranchMenuItem|null}
     */
    function buildProductItem(entryId, productById, offersByProductId) {
        const offers = offersByProductId.get(entryId) || [];
        const product = productById.get(entryId);
        const grid = Array.isArray(product?.size_grid)
            ? product.size_grid.filter((row) => row?.is_active !== false)
            : [];

        /** @type {BranchMenuSizeOffer[]} */
        const sizes = [];
        if (grid.length > 0) {
            for (const size of grid) {
                const code = String(size.code || "").trim();
                if (!code) {
                    continue;
                }
                const offer = offers.find(
                    (row) =>
                        row.size_code != null &&
                        String(row.size_code).trim() === code &&
                        row.is_available !== false,
                );
                if (!offer) {
                    continue;
                }
                const kopecks = Number(offer.price_kopecks || 0);
                sizes.push({
                    code,
                    label: String(size.label || code),
                    unit: String(size.unit || ""),
                    amount: toAmount(size.amount),
                    price_rubles: Number(
                        offer.price_rubles ?? Math.trunc(kopecks / 100),
                    ),
                    price_kopecks: kopecks,
                    available: true,
                });
            }
            if (sizes.length === 0) {
                return null;
            }
        } else {
            const legacy = offers.find(
                (row) =>
                    (row.size_code == null || String(row.size_code).trim() === "") &&
                    row.is_available !== false,
            );
            if (!legacy) {
                return null;
            }
        }

        const fromPrice =
            sizes.length > 0
                ? Math.min(...sizes.map((size) => size.price_rubles))
                : Number(
                      (offers.find(
                          (row) =>
                              row.size_code == null || String(row.size_code).trim() === "",
                      )?.price_rubles ??
                          Math.trunc(
                              Number(
                                  offers.find(
                                      (row) =>
                                          row.size_code == null ||
                                          String(row.size_code).trim() === "",
                                  )?.price_kopecks || 0,
                              ) / 100,
                          )),
                  );

        const focusX = product?.image_focus_x;
        const focusY = product?.image_focus_y;
        const weightRaw = product?.weight;
        const weightNum = weightRaw == null || weightRaw === "" ? null : Number(weightRaw);

        return {
            key: `product:${entryId}`,
            id: entryId,
            kind: "product",
            name: String(product?.name || `Товар #${entryId}`),
            price_rubles: Number.isFinite(fromPrice) ? fromPrice : null,
            price_kopecks:
                sizes.length > 0
                    ? Math.min(...sizes.map((size) => size.price_kopecks))
                    : Number(
                          offers.find(
                              (row) =>
                                  row.size_code == null ||
                                  String(row.size_code).trim() === "",
                          )?.price_kopecks || 0,
                      ),
            sizes,
            has_sizes: sizes.length > 0,
            composition: [],
            ingredients: productIngredients(product),
            tech_card_text: productTechCardText(product),
            description: String(product?.description || "").trim(),
            weight: Number.isFinite(weightNum) ? weightNum : null,
            image_url: String(product?.image_url || "").trim(),
            image_focus_x: focusX == null || focusX === "" ? null : Number(focusX),
            image_focus_y: focusY == null || focusY === "" ? null : Number(focusY),
        };
    }

    /**
     * @param {number} entryId
     * @param {Map<number, Record<string, unknown>>} setById
     * @param {Map<number, Record<string, unknown>>} productById
     * @returns {BranchMenuItem|null}
     */
    function buildSetItem(entryId, setById, productById) {
        const set = setById.get(entryId);
        if (!set || set.is_available === false) {
            return null;
        }
        const lines = Array.isArray(set.lines)
            ? set.lines
            : Array.isArray(set.composition)
              ? set.composition
              : [];
        const composition = lines.map((line) => {
            const productId = Number(line.catalog_item_id ?? line.product_id ?? 0);
            const sizeCode =
                line.size_code != null && String(line.size_code).trim() !== ""
                    ? String(line.size_code).trim()
                    : null;
            const product = productById.get(productId);
            let sizeLabel = null;
            if (sizeCode && product && Array.isArray(product.size_grid)) {
                const match = product.size_grid.find(
                    (size) => String(size.code || "") === sizeCode,
                );
                sizeLabel = match ? String(match.label || sizeCode) : sizeCode;
            }
            return {
                product_id: productId,
                name: String(product?.name || line.name || `Товар #${productId}`),
                quantity: Number(line.quantity || 1),
                size_code: sizeCode,
                size_label: sizeLabel,
            };
        });

        return {
            key: `set:${entryId}`,
            id: entryId,
            kind: "set",
            name: String(set.name || `Набор #${entryId}`),
            price_rubles: Number(
                set.price_rubles ?? Math.trunc(Number(set.price_kopecks || 0) / 100),
            ),
            price_kopecks: Number(set.price_kopecks || 0),
            sizes: [],
            has_sizes: false,
            composition,
            ingredients: [],
            tech_card_text: "",
            description: String(set.description || "").trim(),
            weight: null,
            image_url: "",
            image_focus_x: null,
            image_focus_y: null,
        };
    }

    /**
     * @param {BranchMenuItem} item
     * @param {BranchMenuSizeOffer|null} [size]
     * @returns {BranchMenuSelectPayload}
     */
    function toSelectPayload(item, size = null) {
        if (item.kind === "set") {
            return {
                kind: "set",
                id: item.id,
                product_id: item.id,
                name: item.name,
                size_code: null,
                size_label: null,
                price_rubles: item.price_rubles,
                price_kopecks: item.price_kopecks,
                composition: Array.isArray(item.composition) ? item.composition : [],
            };
        }
        if (item.has_sizes) {
            if (!size || !size.code) {
                throw new Error("Для товара с размерами нужен size_code.");
            }
            return {
                kind: "product",
                id: item.id,
                product_id: item.id,
                name: `${item.name} · ${size.label}`,
                size_code: size.code,
                size_label: size.label,
                price_rubles: size.price_rubles,
                price_kopecks: size.price_kopecks,
            };
        }
        return {
            kind: "product",
            id: item.id,
            product_id: item.id,
            name: item.name,
            size_code: null,
            size_label: null,
            price_rubles: item.price_rubles,
            price_kopecks: item.price_kopecks,
        };
    }

    /**
     * @param {number|null|undefined} branchId
     * @returns {Promise<void>}
     */
    async function loadMenu(branchId) {
        const id = Number(branchId);
        if (!Number.isFinite(id) || id < 1) {
            categories.value = [];
            return;
        }

        const [catalog, menu, cats, sets] = await menuApi.run(() =>
            Promise.all([
                getCatalog(),
                getItemPrices(),
                listCatalogCategories(),
                listCatalogSets(),
            ]),
        );
        void id;

        const products = Array.isArray(catalog?.products) ? catalog.products : [];
        const productById = new Map(products.map((item) => [Number(item.id), item]));

        /** @type {Map<number, Array<Record<string, unknown>>>} */
        const offersByProductId = new Map();
        for (const item of Array.isArray(menu?.items) ? menu.items : []) {
            const productId = Number(item.catalog_item_id);
            if (!offersByProductId.has(productId)) {
                offersByProductId.set(productId, []);
            }
            offersByProductId.get(productId).push(item);
        }

        const setById = new Map(
            (Array.isArray(sets?.items) ? sets.items : Array.isArray(sets) ? sets : []).map(
                (item) => [Number(item.id), item],
            ),
        );

        const categoryRows = Array.isArray(cats?.items) ? cats.items : [];
        /** @type {Array<{ id: string, label: string, items: BranchMenuItem[] }>} */
        const built = [];

        for (const category of categoryRows) {
            if (category?.is_on_vitrine === false || category?.is_active === false) {
                continue;
            }
            /** @type {BranchMenuItem[]} */
            const items = [];
            for (const entry of category.items || []) {
                const entryId = Number(entry.entry_id);
                const kind = entry.entry_kind === "set" ? "set" : "product";
                if (kind === "set") {
                    const setItem = buildSetItem(entryId, setById, productById);
                    if (setItem) {
                        items.push(setItem);
                    }
                    continue;
                }
                const productItem = buildProductItem(entryId, productById, offersByProductId);
                if (productItem) {
                    items.push(productItem);
                }
            }
            if (items.length === 0) {
                continue;
            }
            built.push({
                id: String(category.id),
                label: String(category.name || "Категория"),
                items,
            });
        }

        if (built.length === 0) {
            /** @type {BranchMenuItem[]} */
            const flat = [];
            for (const [productId] of offersByProductId.entries()) {
                const productItem = buildProductItem(productId, productById, offersByProductId);
                if (productItem) {
                    flat.push(productItem);
                }
            }
            if (flat.length > 0) {
                built.push({ id: "all", label: "Меню", items: flat });
            }
        }

        categories.value = built;
    }

    function clearMenu() {
        categories.value = [];
    }

    return {
        menuApi,
        categories,
        loadMenu,
        clearMenu,
        toSelectPayload,
    };
}
