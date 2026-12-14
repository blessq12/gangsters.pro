/**
 * Секции «К {A}» для корзины по CAT_product_relations (design: catalog-cart-related-design).
 * v1: только product-якоря; наборы не разворачиваем.
 */

/**
 * @param {unknown} product
 * @returns {boolean}
 */
export function isVisibleRelatedCandidate(product) {
    if (!product || typeof product !== "object") {
        return false;
    }
    if (String(product.kind || "product").toLowerCase() === "set") {
        return false;
    }
    if (product.hasSizeGrid) {
        return Number(product.fromPrice ?? product.price) > 0;
    }
    return Number(product.price) > 0;
}

/**
 * @param {Array<{ productId?: number, kind?: string, isSystem?: boolean, productSnapshot?: { name?: string } }>} userCartItems
 * @param {Array<{ id?: number, kind?: string, related_product_ids?: number[], name?: string }>} catalogProducts
 * @returns {Array<{ anchorId: number, anchorName: string, products: object[] }>}
 */
export function buildCartRelatedSections(userCartItems, catalogProducts) {
    const byId = new Map();
    for (const product of Array.isArray(catalogProducts) ? catalogProducts : []) {
        const id = Number(product?.id);
        if (!Number.isFinite(id) || id < 1) {
            continue;
        }
        if (!byId.has(id)) {
            byId.set(id, product);
        }
    }

    /** @type {number[]} */
    const anchorOrder = [];
    const seenAnchors = new Set();
    for (const item of Array.isArray(userCartItems) ? userCartItems : []) {
        if (item?.isSystem) {
            continue;
        }
        if (String(item?.kind || "product").toLowerCase() === "set") {
            continue;
        }
        const anchorId = Number(item?.productId);
        if (!Number.isFinite(anchorId) || anchorId < 1 || seenAnchors.has(anchorId)) {
            continue;
        }
        seenAnchors.add(anchorId);
        anchorOrder.push(anchorId);
    }

    /** @type {Array<{ anchorId: number, anchorName: string, products: object[] }>} */
    const sections = [];
    for (const anchorId of anchorOrder) {
        const anchor = byId.get(anchorId);
        const relatedIds = Array.isArray(anchor?.related_product_ids)
            ? anchor.related_product_ids.map(Number)
            : [];
        const products = [];
        const seenRelated = new Set();
        for (const relatedId of relatedIds) {
            if (!Number.isFinite(relatedId) || relatedId < 1 || seenRelated.has(relatedId)) {
                continue;
            }
            seenRelated.add(relatedId);
            const related = byId.get(relatedId);
            if (!isVisibleRelatedCandidate(related)) {
                continue;
            }
            products.push(related);
        }
        if (products.length === 0) {
            continue;
        }
        const snapshotName = String(
            (Array.isArray(userCartItems) ? userCartItems : []).find(
                (row) => Number(row?.productId) === anchorId,
            )?.productSnapshot?.name ?? "",
        ).trim();
        const anchorName =
            snapshotName ||
            String(anchor?.name ?? "").trim() ||
            `Товар #${anchorId}`;
        sections.push({
            anchorId,
            anchorName,
            products,
        });
    }

    return sections;
}
