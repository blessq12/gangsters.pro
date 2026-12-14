import { request, requestMultipart } from "../http/transport.js";

export function getCatalog() {
    return request("GET", "/catalog");
}

/**
 * @param {{ offset?: number, limit?: number, q?: string }} [query]
 */
export function listProducts(query = {}) {
    const params = new URLSearchParams();
    if (query.offset !== undefined) {
        params.set("offset", String(query.offset));
    }
    if (query.limit !== undefined) {
        params.set("limit", String(query.limit));
    }
    if (query.q) {
        params.set("q", query.q);
    }
    const qs = params.toString();
    return request("GET", `/catalog/products${qs ? `?${qs}` : ""}`);
}

/** @param {number|string} id */
export function getProduct(id) {
    return request("GET", `/catalog/products/${id}`);
}

/**
 * @param {Record<string, unknown>} payload
 * @param {{
 *   newImages?: Array<{ file: File, focus_x: number, focus_y: number, sort_order?: number }>,
 *   existingImages?: Array<{ id: number, focus_x: number, focus_y: number, sort_order: number }>,
 *   deletedImageIds?: number[],
 * }} [images]
 */
function buildCatalogItemFormData(payload, images = {}) {
    const formData = new FormData();
    formData.append("payload", JSON.stringify(payload));
    formData.append(
        "images_meta",
        JSON.stringify(
            (images.newImages ?? []).map((row) => ({
                focus_x: row.focus_x,
                focus_y: row.focus_y,
                sort_order: row.sort_order ?? null,
            })),
        ),
    );
    formData.append("existing_images", JSON.stringify(images.existingImages ?? []));
    formData.append("deleted_image_ids", JSON.stringify(images.deletedImageIds ?? []));
    for (const row of images.newImages ?? []) {
        formData.append("images[]", row.file);
    }
    return formData;
}

/**
 * @param {Record<string, unknown>} payload
 * @param {{
 *   newImages?: Array<{ file: File, focus_x: number, focus_y: number }>,
 *   existingImages?: Array<{ id: number, focus_x: number, focus_y: number, sort_order: number }>,
 *   deletedImageIds?: number[],
 * }} [images]
 */
export function storeProduct(payload, images = {}) {
    return requestMultipart("POST", "/catalog/products", buildCatalogItemFormData(payload, images));
}

/**
 * @param {number|string} id
 * @param {Record<string, unknown>} payload
 * @param {{
 *   newImages?: Array<{ file: File, focus_x: number, focus_y: number }>,
 *   existingImages?: Array<{ id: number, focus_x: number, focus_y: number, sort_order: number }>,
 *   deletedImageIds?: number[],
 * }} [images]
 */
export function updateProduct(id, payload, images = {}) {
    // PHP парсит multipart только на POST; Laravel принимает _method=PUT.
    const formData = buildCatalogItemFormData(payload, images);
    formData.append("_method", "PUT");
    return requestMultipart("POST", `/catalog/products/${id}`, formData);
}

/** @param {number|string} id */
export function deleteProduct(id) {
    return request("DELETE", `/catalog/products/${id}`);
}

/**
 * Точечное обновление активности товара (status active|archived).
 * @param {number|string} id
 * @param {{ is_active: boolean }} payload
 */
export function updateProductActive(id, payload) {
    return request("PATCH", `/catalog/products/${id}/active`, {
        is_active: Boolean(payload.is_active),
    });
}

/**
 * Быстрый on/off тега на товаре.
 * @param {number|string} id
 * @param {{ tag_id: number, enabled: boolean }} payload
 */
export function toggleProductTag(id, payload) {
    return request("PATCH", `/catalog/products/${id}/tags`, {
        tag_id: Number(payload.tag_id),
        enabled: Boolean(payload.enabled),
    });
}

/**
 * Связанные товары A→B (не accompanying_pool).
 * @param {number|string} id
 * @param {{ related_product_ids: number[] }} payload
 */
export function replaceProductRelations(id, payload) {
    return request("PUT", `/catalog/products/${id}/related`, {
        related_product_ids: Array.isArray(payload.related_product_ids)
            ? payload.related_product_ids.map(Number)
            : [],
    });
}

/** Справочник: категории сети */
export function listCatalogCategories() {
    return request("GET", "/catalog/categories");
}

/** @param {Record<string, unknown>} data */
export function storeCatalogCategory(data) {
    return request("POST", "/catalog/categories", data);
}

/** @param {number|string} id @param {Record<string, unknown>} data */
export function updateCatalogCategory(id, data) {
    return request("PUT", `/catalog/categories/${id}`, data);
}

/** @param {number|string} id */
export function deleteCatalogCategory(id) {
    return request("DELETE", `/catalog/categories/${id}`);
}

/** Справочник: словарь тегов */
export function listCatalogTags() {
    return request("GET", "/catalog/tags");
}

/** @param {Record<string, unknown>} data */
export function storeCatalogTag(data) {
    return request("POST", "/catalog/tags", data);
}

/** @param {number|string} id @param {Record<string, unknown>} data */
export function updateCatalogTag(id, data) {
    return request("PUT", `/catalog/tags/${id}`, data);
}

/** @param {number|string} id */
export function deleteCatalogTag(id) {
    return request("DELETE", `/catalog/tags/${id}`);
}

/** Справочник: наборы (без цены филиала) */
export function listCatalogSets() {
    return request("GET", "/catalog/sets");
}

/** @param {number|string} id */
export function getCatalogSet(id) {
    return request("GET", `/catalog/sets/${id}`);
}

/** @param {Record<string, unknown>} data */
export function storeCatalogSet(data) {
    return request("POST", "/catalog/sets", data);
}

/** @param {number|string} id @param {Record<string, unknown>} data */
export function updateCatalogSet(id, data) {
    return request("PUT", `/catalog/sets/${id}`, data);
}

/** @param {number|string} id */
export function deleteCatalogSet(id) {
    return request("DELETE", `/catalog/sets/${id}`);
}

/**
 * @param {number|string} setId
 * @param {File} file
 * @param {{ focus_x?: number, focus_y?: number }} [meta]
 */
export function uploadCatalogSetImage(setId, file, meta = {}) {
    const formData = new FormData();
    formData.append("file", file);
    if (meta.focus_x != null) {
        formData.append("focus_x", String(meta.focus_x));
    }
    if (meta.focus_y != null) {
        formData.append("focus_y", String(meta.focus_y));
    }
    return requestMultipart("POST", `/catalog/sets/${setId}/images`, formData);
}

/**
 * @param {number|string} setId
 * @param {number|string} imageId
 * @param {{ focus_x?: number|null, focus_y?: number|null, sort_order?: number }} data
 */
export function updateCatalogSetImage(setId, imageId, data) {
    return request("PATCH", `/catalog/sets/${setId}/images/${imageId}`, data);
}

/** @param {number|string} setId @param {number|string} imageId */
export function deleteCatalogSetImage(setId, imageId) {
    return request("DELETE", `/catalog/sets/${setId}/images/${imageId}`);
}

/** Цены товаров (CAT_item_prices) */
export function getItemPrices() {
    return request("GET", "/catalog/item-prices");
}

/**
 * @param {number|string} productId
 * @param {{ is_available: boolean, price_kopecks: number, size_code?: string|null }} data
 */
export function saveItemPrice(productId, data) {
    return request("PUT", `/catalog/products/${productId}/prices`, data);
}

/** @param {number|string} productId @param {{ size_code?: string|null }} [query] */
export function deleteItemPrice(productId, query = {}) {
    const params = new URLSearchParams();
    if (query.size_code != null && String(query.size_code) !== "") {
        params.set("size_code", String(query.size_code));
    }
    const qs = params.toString();
    return request("DELETE", `/catalog/products/${productId}/prices${qs ? `?${qs}` : ""}`);
}

/** @param {number[]} ids */
export function reorderCatalogCategories(ids) {
    return request("PUT", "/catalog/categories/order", { ids });
}

/**
 * @param {number|string} categoryId
 * @param {Array<{ entry_kind: 'product'|'set', entry_id: number, sort_order?: number }>} items
 */
export function replaceCatalogCategoryItems(categoryId, items) {
    return request("PUT", `/catalog/categories/${categoryId}/items`, { items });
}

/**
 * @param {number|string} setId
 * @param {{ is_available: boolean, price_kopecks: number }} data
 */
export function saveSetPrice(setId, data) {
    return request("PUT", `/catalog/sets/${setId}/price`, data);
}

/**
 * @param {{ entry_kind: 'product'|'set', entry_id: number }} query
 */
export function getEntryTags(query) {
    const params = new URLSearchParams({
        entry_kind: query.entry_kind,
        entry_id: String(query.entry_id),
    });
    return request("GET", `/catalog/entry-tags?${params}`);
}

/**
 * @param {{ entry_kind: 'product'|'set', entry_id: number, tag_ids: number[] }} data
 */
export function syncEntryTags(data) {
    return request("PUT", "/catalog/entry-tags", data);
}
