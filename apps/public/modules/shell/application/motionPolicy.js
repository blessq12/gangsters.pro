/**
 * Политика motion: prefers-reduced-motion + weak device.
 * Page GSAP урезаем; intro failsafe не трогаем.
 */

/**
 * @returns {boolean}
 */
export function prefersReducedMotion() {
    if (typeof window === "undefined" || typeof window.matchMedia !== "function") {
        return false;
    }
    return window.matchMedia("(prefers-reduced-motion: reduce)").matches;
}

/**
 * Грубая эвристика слабого устройства (PWA mobile).
 * @returns {boolean}
 */
export function isWeakMotionDevice() {
    if (typeof navigator === "undefined") {
        return false;
    }
    const mem = Number(navigator.deviceMemory);
    if (Number.isFinite(mem) && mem > 0 && mem <= 2) {
        return true;
    }
    const cores = Number(navigator.hardwareConcurrency);
    if (Number.isFinite(cores) && cores > 0 && cores <= 4) {
        return true;
    }
    return false;
}

/**
 * @returns {boolean}
 */
export function shouldSkipPageMotion() {
    return prefersReducedMotion() || isWeakMotionDevice();
}
