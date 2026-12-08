/**
 * FE↔BE контракт избранного: нормализация list/payload без Pinia.
 */

/**
 * @param {unknown} product
 * @returns {{ id: number|null, name: string, price: number, weight: unknown }|null}
 */
export function normalizeProductSnapshot(product) {
    if (!product || typeof product !== "object") {
        return null;
    }

    const idRaw = product.id ?? product.product_id ?? product.productId ?? null;
    const priceRaw =
        product.price ??
        (product.price_kopecks != null ? Number(product.price_kopecks) / 100 : undefined);

    return {
        id: idRaw != null ? Number(idRaw) || null : null,
        name: product.name || product.product_name || "",
        price: Number(priceRaw) || 0,
        weight: product.weight ?? null,
    };
}

/**
 * @param {unknown} list
 * @returns {Array<{ productId: number, productSnapshot: object }>}
 */
export function normalizeFavoritesList(list) {
    if (!Array.isArray(list)) return [];

    return list
        .map((item) => {
            if (typeof item === "number" || typeof item === "string") {
                const id = Number(item);
                if (!id) return null;
                return {
                    productId: id,
                    productSnapshot: normalizeProductSnapshot({ id }),
                };
            }

            if (!item || typeof item !== "object") return null;

            const productId =
                item.productId ?? item.product_id ?? item.productSnapshot?.id ?? null;
            if (!productId) return null;

            const id = Number(productId);
            if (!id) return null;

            return {
                productId: id,
                productSnapshot: normalizeProductSnapshot({
                    id,
                    name: item.name ?? item.product_name,
                    price: item.price,
                    price_kopecks: item.price_kopecks,
                    weight: item.weight,
                    ...(item.productSnapshot && typeof item.productSnapshot === "object"
                        ? item.productSnapshot
                        : {}),
                }),
            };
        })
        .filter(Boolean);
}

/**
 * GET array | { favorites } | toggle/remove presenter.
 * @param {unknown} data
 * @returns {unknown[]|null} null — списка в ответе нет (оставить optimistic)
 */
export function extractFavoritesList(data) {
    if (Array.isArray(data)) {
        return data;
    }
    if (data && typeof data === "object" && Array.isArray(data.favorites)) {
        return data.favorites;
    }
    return null;
}

/**
 * Рубли → целые копейки для BE integer validation.
 * @param {unknown} priceRubles
 * @returns {number}
 */
export function rublesToKopecks(priceRubles) {
    const n = Number(priceRubles);
    if (!Number.isFinite(n) || n < 0) {
        return 0;
    }
    return Math.round(n * 100);
}

/**
 * @param {unknown} product
 * @returns {{ name?: string, price_kopecks?: number }}
 */
export function buildToggleFavoritePayload(product) {
    if (!product || typeof product !== "object") {
        return {};
    }

    return {
        name: product.name ?? "",
        price_kopecks: rublesToKopecks(product.price),
    };
}

/**
 * Тело merge: ключ `favorites` как в ClientController validation.
 * @param {unknown} items
 * @returns {{ favorites: Array<{ product_id: number, product_name: string|null, price_rub: number, weight: unknown }> }}
 */
export function buildMergeGuestFavoritesPayload(items = []) {
    if (!Array.isArray(items)) {
        return { favorites: [] };
    }

    return {
        favorites: items
            .map((item) => {
                const productId =
                    Number(item?.productId ?? item?.product_id ?? item?.productSnapshot?.id) || 0;
                if (productId <= 0) {
                    return null;
                }

                const snapshot = item?.productSnapshot ?? {};
                return {
                    product_id: productId,
                    product_name: snapshot.name ? String(snapshot.name) : null,
                    price_rub: Number(snapshot.price) || 0,
                    weight: snapshot.weight ?? null,
                };
            })
            .filter(Boolean),
    };
}
