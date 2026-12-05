/**
 * Deep-links маршрутов для курьера (Яндекс / 2ГИС).
 * @typedef {{ lat?: number|null, lng?: number|null, addressText?: string }} RoutePoint
 */

/**
 * @param {unknown} value
 * @returns {number|null}
 */
function numOrNull(value) {
    const n = Number(value);
    return Number.isFinite(n) ? n : null;
}

/**
 * @param {RoutePoint} point
 * @returns {boolean}
 */
export function pointHasCoords(point) {
    return numOrNull(point?.lat) != null && numOrNull(point?.lng) != null;
}

/**
 * @param {RoutePoint[]} points
 * @returns {RoutePoint[]}
 */
function withCoords(points) {
    return (Array.isArray(points) ? points : []).filter(pointHasCoords);
}

/**
 * Яндекс.Карты: rtext=lat,lon~… (старт пустой для одной точки-назначения).
 * Без coords — text / rtext по адресам.
 * @param {RoutePoint[]} points
 * @returns {string|null}
 */
export function yandexRouteUrl(points) {
    const list = Array.isArray(points) ? points : [];
    const coords = withCoords(list);
    if (coords.length === 1) {
        const p = coords[0];
        return `https://yandex.ru/maps/?rtext=~${p.lat},${p.lng}&rtt=auto`;
    }
    if (coords.length > 1) {
        const rtext = coords.map((p) => `${p.lat},${p.lng}`).join("~");
        return `https://yandex.ru/maps/?rtext=${rtext}&rtt=auto`;
    }

    const texts = list
        .map((p) => String(p?.addressText || "").trim())
        .filter(Boolean);
    if (texts.length === 1) {
        return `https://yandex.ru/maps/?text=${encodeURIComponent(texts[0])}`;
    }
    if (texts.length > 1) {
        const rtext = texts.map((t) => encodeURIComponent(t)).join("~");
        return `https://yandex.ru/maps/?rtext=${rtext}&rtt=auto`;
    }
    return null;
}

/**
 * 2ГИС: directions/points lon,lat|… Без coords — search по последнему адресу.
 * @param {RoutePoint[]} points
 * @returns {string|null}
 */
export function twoGisRouteUrl(points) {
    const list = Array.isArray(points) ? points : [];
    const coords = withCoords(list);
    if (coords.length >= 1) {
        const parts = coords.map((p) => `${p.lng},${p.lat}`).join("|");
        return `https://2gis.ru/directions/points/${parts}`;
    }

    const texts = list
        .map((p) => String(p?.addressText || "").trim())
        .filter(Boolean);
    if (texts.length >= 1) {
        return `https://2gis.ru/search/${encodeURIComponent(texts[texts.length - 1])}`;
    }
    return null;
}

/**
 * @param {'yandex'|'2gis'} provider
 * @param {RoutePoint[]} points
 * @returns {string|null}
 */
export function routeDeepLink(provider, points) {
    if (provider === "yandex") {
        return yandexRouteUrl(points);
    }
    if (provider === "2gis") {
        return twoGisRouteUrl(points);
    }
    return null;
}
