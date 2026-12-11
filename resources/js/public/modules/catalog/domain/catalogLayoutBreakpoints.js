/** Sync с Tailwind `md` — старт desktop-shell / tablet portrait. */
export const CATALOG_DESKTOP_MIN_PX = 768;
/** Sync с Tailwind `lg` — tablet landscape. */
export const CATALOG_LANDSCAPE_MIN_PX = 1024;
/** Sync с Tailwind `xl` — desktop с выбором 3/4. */
export const CATALOG_DESKTOP_WIDE_MIN_PX = 1280;

/**
 * Band сетки каталога по ширине viewport (px).
 * phone (&lt;768) обрабатывается mobile-layout (1 col / horizontal), сюда почти не попадает.
 *
 * @param {number} widthPx
 * @returns {"phone"|"tabletPortrait"|"tabletLandscape"|"desktop"}
 */
export function resolveCatalogGridBandFromWidth(widthPx) {
    const width = Number(widthPx);
    if (!Number.isFinite(width) || width < CATALOG_DESKTOP_MIN_PX) {
        return "phone";
    }
    if (width < CATALOG_LANDSCAPE_MIN_PX) {
        return "tabletPortrait";
    }
    if (width < CATALOG_DESKTOP_WIDE_MIN_PX) {
        return "tabletLandscape";
    }
    return "desktop";
}

/**
 * @returns {"phone"|"tabletPortrait"|"tabletLandscape"|"desktop"}
 */
export function resolveCatalogGridBand() {
    if (typeof window === "undefined") {
        return "desktop";
    }

    return resolveCatalogGridBandFromWidth(window.innerWidth || 0);
}

/**
 * @param {"phone"|"tabletPortrait"|"tabletLandscape"|"desktop"} band
 * @returns {number}
 */
export function defaultCardsPerRowForBand(band) {
    switch (band) {
        case "tabletPortrait":
            return 2;
        case "tabletLandscape":
            return 3;
        case "desktop":
            return 3;
        case "phone":
        default:
            return 1;
    }
}

/**
 * Доступный выбор колонок. Планшеты — фиксированный дефолт без выбора.
 *
 * @param {"phone"|"tabletPortrait"|"tabletLandscape"|"desktop"} band
 * @returns {number[]}
 */
export function cardsPerRowOptionsForBand(band) {
    switch (band) {
        case "tabletPortrait":
            return [2];
        case "tabletLandscape":
            return [3];
        case "desktop":
            return [3, 4];
        case "phone":
        default:
            return [1];
    }
}

/**
 * @param {unknown} value
 * @param {"phone"|"tabletPortrait"|"tabletLandscape"|"desktop"} band
 * @returns {number}
 */
export function normalizeDesktopCardsPerRow(value, band = "desktop") {
    const options = cardsPerRowOptionsForBand(band);
    const n = Number(value);
    if (options.includes(n)) {
        return n;
    }
    return defaultCardsPerRowForBand(band);
}

/**
 * CSS-класс сетки desktop-каталога.
 * @param {number} cardsPerRow
 * @returns {string}
 */
export function resolveCatalogDesktopGridClass(cardsPerRow) {
    if (cardsPerRow === 2) {
        return "catalog-grid--desktop-2";
    }
    if (cardsPerRow === 3) {
        return "catalog-grid--desktop-3";
    }
    if (cardsPerRow === 4) {
        return "catalog-grid--desktop-4";
    }
    return "catalog-grid--desktop-3";
}
