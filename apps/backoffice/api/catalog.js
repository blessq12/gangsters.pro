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
 * Свойства товара (бывшие system tags + витрина).
 * @param {number|string} id
 * @param {{
 *   is_roll: boolean,
 *   is_hot: boolean,
 *   is_complement: boolean,
 *   is_gift: boolean,
 *   is_accompanying: boolean,
 *   is_on_vitrine: boolean,
 * }} payload
 */
export function updateProductFlags(id, payload) {
    return request("PATCH", `/catalog/products/${id}/flags`, {
        is_roll: Boolean(payload.is_roll),
        is_hot: Boolean(payload.is_hot),
        is_complement: Boolean(payload.is_complement),
        is_gift: Boolean(payload.is_gift),
        is_accompanying: Boolean(payload.is_accompanying),
        is_on_vitrine: Boolean(payload.is_on_vitrine),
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

/** Filter-теги витрины (группировки, не ProductFlags). */
export function listFilterTags() {
    return request("GET", "/catalog/filter-tags");
}

/** @param {Record<string, unknown>} data */
export function storeFilterTag(data) {
    return request("POST", "/catalog/filter-tags", data);
}

/** @param {number|string} id @param {Record<string, unknown>} data */
export function updateFilterTag(id, data) {
    return request("PUT", `/catalog/filter-tags/${id}`, data);
}

/** @param {number|string} id */
export function deleteFilterTag(id) {
    return request("DELETE", `/catalog/filter-tags/${id}`);
}

/** @param {number[]} ids */
export function reorderFilterTags(ids) {
    return request("PUT", "/catalog/filter-tags/order", { ids });
}

/**
 * @param {number|string} productId
 * @param {{ filter_tag_ids: number[] }} payload
 */
export function replaceProductFilterTags(productId, payload) {
    return request("PUT", `/catalog/products/${productId}/filter-tags`, {
        filter_tag_ids: Array.isArray(payload.filter_tag_ids)
            ? payload.filter_tag_ids.map(Number).filter((id) => id > 0)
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

/** Справочник: наборы */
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
 * @param {{ price_kopecks: number, size_code?: string|null }} data
 */
export function saveItemPrice(productId, data) {
    return request("PUT", `/catalog/products/${productId}/prices`, {
        price_kopecks: Number(data.price_kopecks),
        size_code: data.size_code ?? null,
    });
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
 * @param {{ price_kopecks: number }} data
 */
export function saveSetPrice(setId, data) {
    return request("PUT", `/catalog/sets/${setId}/price`, {
        price_kopecks: Number(data.price_kopecks),
    });
}

