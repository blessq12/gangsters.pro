import { normalizeImageFocus, toCatalogStorageUrl } from "./productView";
import { roundRubles2 } from "../../../platform/moneyFormat";

/**
 * Вес из API (граммы). null / 0 → null.
 * @param {unknown} weight
 * @returns {number|null}
 */
function parseCatalogWeightGrams(weight) {
    if (weight == null || weight === "") return null;
    const grams = Number(weight);
    if (!Number.isFinite(grams) || grams <= 0) return null;
    return Math.round(grams);
}

/**
 * @param {unknown} price
 * @returns {number}
 */
function parseCatalogPriceRubles(price) {
    if (price == null) return 0;
    if (typeof price === "number" && Number.isFinite(price)) {
        return roundRubles2(price);
    }
    if (typeof price === "object" && price.amount != null) {
        const n = Number(price.amount);
        return Number.isFinite(n) ? roundRubles2(n) : 0;
    }
    return 0;
}

/**
 * Опциональная цена из API. null / 0 → null.
 * @param {unknown} price
 * @returns {number|null}
 */
function parseOptionalCatalogPriceRubles(price) {
    if (price == null) return null;
    const amount = parseCatalogPriceRubles(price);
    return amount > 0 ? amount : null;
}

/**
 * Цена нужного типа из массива prices Catalog (regular / old / promo).
 * @param {unknown} prices
 * @param {string} type
 * @returns {number|null}
 */
function priceAmountByType(prices, type) {
    if (!Array.isArray(prices)) return null;
    const row = prices.find((item) => item && item.type === type);
    if (!row) return null;
    if (row.amount_rubles != null) return Number(row.amount_rubles);
    if (row.amount != null) return Number(row.amount);
    if (row.amount_kopecks != null) return Number(row.amount_kopecks) / 100;
    return null;
}

/**
 * Старая цена для витрины: только если строго больше актуальной.
 * @param {number} price
 * @param {number|null|undefined} oldPrice
 * @returns {number|null}
 */
function resolveDisplayOldPrice(price, oldPrice) {
    if (oldPrice == null) return null;
    const current = Number(price) || 0;
    const previous = Number(oldPrice);
    if (!Number.isFinite(previous) || previous <= 0 || previous <= current) {
        return null;
    }
    return roundRubles2(previous);
}

/**
 * @param {unknown} apiImages
 * @returns {{
 *   imageUrl: string|null,
 *   imageSrcset: Array<{ url: string, width: number }>,
 *   imageFocus: { x: number, y: number }
 * }}
 */
function normalizeCatalogImages(apiImages) {
    const empty = {
        imageUrl: null,
        imageSrcset: [],
        imageFocus: { x: 50, y: 50 },
    };

    if (!Array.isArray(apiImages) || apiImages.length === 0) {
        return empty;
    }

    const firstImage = apiImages[0];
    if (!firstImage || typeof firstImage !== "object") {
        return empty;
    }

    const imageFocus = normalizeImageFocus(firstImage.focus);

    if (Array.isArray(firstImage.variants)) {
        const variants = firstImage.variants;
        const bySize = (size) =>
            variants.find((v) => v && typeof v === "object" && v.size === size && v.path);
        const thumb = bySize("thumb");
        const medium = bySize("medium");
        const large = bySize("large");
        const ordered = [thumb, medium, large].filter(Boolean);

        if (ordered.length) {
            const imageSrcset = ordered
                .map((v) => ({
                    url: toCatalogStorageUrl(v.path),
                    width:
                        Number(v.width) ||
                        (v.size === "thumb" ? 300 : v.size === "medium" ? 800 : 1200),
                }))
                .filter((entry) => entry.url);

            const imageUrl = toCatalogStorageUrl(ordered[ordered.length - 1].path);

            return {
                imageUrl: imageUrl || null,
                imageSrcset,
                imageFocus,
            };
        }
    }

    const fallbackPath = typeof firstImage.path === "string" ? firstImage.path.trim() : "";
    if (fallbackPath !== "") {
        const imageUrl = toCatalogStorageUrl(fallbackPath);

        return {
            imageUrl,
            imageSrcset: imageUrl ? [{ url: imageUrl, width: 800 }] : [],
            imageFocus,
        };
    }

    return empty;
}

/**
 * @param {unknown} rawSizes
 * @returns {list<{code: string, label: string, unit: string, amount: number|null, price: number}>}
 */
function normalizeCatalogSizes(rawSizes) {
    if (!Array.isArray(rawSizes)) {
        return [];
    }

    return rawSizes
        .map((row) => {
            if (!row || typeof row !== "object") {
                return null;
            }
            const code = String(row.code || "").trim();
            if (!code) {
                return null;
            }
            const price = parseCatalogPriceRubles(row.price);
            if (!(price > 0)) {
                return null;
            }
            const amountRaw = row.amount;
            const amount =
                amountRaw != null && amountRaw !== "" && Number.isFinite(Number(amountRaw))
                    ? Number(amountRaw)
                    : null;

            return {
                code,
                label: String(row.label || code).trim() || code,
                unit: String(row.unit || "").trim(),
                amount,
                price: roundRubles2(price),
            };
        })
        .filter(Boolean);
}

/**
 * @param {unknown} apiProduct
 * @returns {object|null}
 */
function normalizeCatalogProduct(apiProduct) {
    if (!apiProduct || typeof apiProduct !== "object") return null;

    const id = apiProduct.id ?? null;
    if (!id) return null;

    const sizes = normalizeCatalogSizes(apiProduct.sizes);
    const hasSizeGrid = sizes.length > 0;
    const fromPrice = hasSizeGrid
        ? Math.min(...sizes.map((size) => size.price))
        : parseCatalogPriceRubles(apiProduct.price);
    const price = hasSizeGrid ? fromPrice : parseCatalogPriceRubles(apiProduct.price);
    const oldPrice = resolveDisplayOldPrice(
        price,
        parseOptionalCatalogPriceRubles(
            apiProduct.old_price ??
                apiProduct.oldPrice ??
                priceAmountByType(apiProduct.prices, "old"),
        ),
    );
    const { imageUrl, imageSrcset, imageFocus } = normalizeCatalogImages(apiProduct.images);
    const weight = parseCatalogWeightGrams(apiProduct.weight);

    const nutrition =
        apiProduct.nutrition && typeof apiProduct.nutrition === "object"
            ? {
                  calories: Number(apiProduct.nutrition.calories) || 0,
                  proteins: Number(apiProduct.nutrition.proteins) || 0,
                  fats: Number(apiProduct.nutrition.fats) || 0,
                  carbs: Number(apiProduct.nutrition.carbs) || 0,
                  basis: apiProduct.nutrition.basis || "per_100g",
              }
            : null;

    const paidTwinRaw = apiProduct.paid_twin ?? apiProduct.paidTwin ?? null;
    const paidTwin =
        paidTwinRaw && typeof paidTwinRaw === "object"
            ? normalizeCatalogProduct(paidTwinRaw)
            : null;
    const paidTwinProductIdRaw =
        apiProduct.paid_twin_product_id ?? apiProduct.paidTwinProductId ?? null;
    const paidTwinProductId = Number(paidTwinProductIdRaw);
    const resolvedPaidTwinProductId =
        Number.isFinite(paidTwinProductId) && paidTwinProductId > 0
            ? paidTwinProductId
            : paidTwin?.id != null
              ? Number(paidTwin.id)
              : null;

    const filterTagIds = Array.isArray(apiProduct.filter_tag_ids)
        ? apiProduct.filter_tag_ids.map(Number).filter((tagId) => Number.isFinite(tagId) && tagId > 0)
        : [];
    const relatedProductIds = Array.isArray(apiProduct.related_product_ids)
        ? apiProduct.related_product_ids
              .map(Number)
              .filter((relatedId) => Number.isFinite(relatedId) && relatedId > 0)
        : [];

    return {
        id,
        kind: "product",
        slug: String(apiProduct.slug || "").trim(),
        name: apiProduct.name || "",
        price,
        fromPrice,
        hasSizeGrid,
        sizes,
        oldPrice,
        weight,
        images: imageUrl ? [imageUrl] : [],
        imageSrcset,
        imageFocus,
        nutrition,
        filter_tag_ids: filterTagIds,
        related_product_ids: relatedProductIds,
        paidTwinProductId:
            Number.isFinite(resolvedPaidTwinProductId) && resolvedPaidTwinProductId > 0
                ? resolvedPaidTwinProductId
                : null,
        paidTwin,
        raw: apiProduct,
    };
}

/**
 * @param {unknown} apiSet
 * @returns {object|null}
 */
function normalizeCatalogSet(apiSet) {
    if (!apiSet || typeof apiSet !== "object") return null;

    const id = apiSet.id ?? null;
    if (!id) return null;

    const price = parseCatalogPriceRubles(apiSet.price);
    const oldPrice = resolveDisplayOldPrice(
        price,
        parseOptionalCatalogPriceRubles(
            apiSet.old_price ?? apiSet.oldPrice ?? priceAmountByType(apiSet.prices, "old"),
        ),
    );
    const { imageUrl, imageSrcset, imageFocus } = normalizeCatalogImages(apiSet.images);

    const sourceLines = Array.isArray(apiSet.lines)
        ? apiSet.lines
        : Array.isArray(apiSet.composition)
          ? apiSet.composition
          : [];
    const lines = sourceLines
        .map((line) => {
            if (!line || typeof line !== "object") return null;
            const productId = line.product_id ?? line.productId ?? null;
            if (productId == null) return null;
            const productName = String(
                line.product_name || line.productName || line.name || "",
            ).trim();
            const sizeCode = String(line.size_code ?? line.sizeCode ?? "").trim();
            const sizeLabel = String(line.size_label ?? line.sizeLabel ?? "").trim();

            return {
                product_id: productId,
                quantity: Number(line.quantity) || 0,
                product_name: productName || null,
                size_code: sizeCode !== "" ? sizeCode : null,
                size_label: sizeLabel !== "" ? sizeLabel : sizeCode !== "" ? sizeCode : null,
            };
        })
        .filter(Boolean);

    const description =
        typeof apiSet.description === "string" && apiSet.description.trim()
            ? apiSet.description.trim()
            : null;

    return {
        id,
        kind: "set",
        name: apiSet.name || "",
        price,
        fromPrice: price,
        hasSizeGrid: false,
        sizes: [],
        oldPrice,
        weight: parseCatalogWeightGrams(apiSet.weight),
        description,
        images: imageUrl ? [imageUrl] : [],
        imageSrcset,
        imageFocus,
        nutrition: null,
        lines,
        raw: apiSet,
    };
}

/**
 * @param {unknown} apiItem
 * @returns {object|null}
 */
export function normalizeCatalogItem(apiItem) {
    if (!apiItem || typeof apiItem !== "object") return null;

    const kind = String(apiItem.kind || "product").toLowerCase();
    if (kind === "set") {
        return normalizeCatalogSet(apiItem);
    }

    return normalizeCatalogProduct(apiItem);
}

export function normalizeCatalogCategory(apiCategory) {
    const category = apiCategory || {};
    return {
        id: category.id ?? null,
        name: category.name || "",
        sort_order: category.sort_order ?? null,
        is_on_vitrine: Boolean(category.is_on_vitrine),
        is_accompanying: Boolean(category.is_accompanying),
        raw: category,
    };
}
