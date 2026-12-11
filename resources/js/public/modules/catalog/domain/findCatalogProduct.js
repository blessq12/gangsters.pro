/**
 * Поиск товара/набора в загруженном каталоге по id (меню, accompanying, complement).
 * @param {{
 *   flatProducts?: object[],
 *   accompanyingCategories?: object[],
 *   complementProducts?: object[],
 * }} catalog
 * @param {unknown} productId
 * @returns {object|null}
 */
export function findCatalogProductById(catalog, productId) {
    const id = Number(productId);
    if (!Number.isFinite(id) || id <= 0) {
        return null;
    }

    const match = (product) => product != null && Number(product.id) === id;

    const fromMenu = (catalog?.flatProducts || []).find(match);
    if (fromMenu) {
        return fromMenu;
    }

    for (const entry of catalog?.accompanyingCategories || []) {
        const hit = (entry?.products || []).find(match);
        if (hit) {
            return hit;
        }
    }

    for (const product of catalog?.complementProducts || []) {
        if (match(product)) {
            return product;
        }
        if (product?.paidTwin && match(product.paidTwin)) {
            return product.paidTwin;
        }
    }

    return null;
}
