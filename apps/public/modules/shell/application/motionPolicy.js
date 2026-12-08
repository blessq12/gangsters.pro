/**
 * Политика motion: prefers-reduced-motion + weak device + PWA standalone.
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
 * Add to Home Screen / display-mode standalone (iOS navigator.standalone).
 * @returns {boolean}
 */
export function isStandaloneDisplayMode() {
    if (typeof window === "undefined") {
        return false;
    }
    if (typeof window.matchMedia === "function") {
        try {
            if (window.matchMedia("(display-mode: standalone)").matches) {
                return true;
            }
            if (window.matchMedia("(display-mode: fullscreen)").matches) {
                return true;
            }
        } catch {
            /* ignore */
        }
    }
    const nav = typeof navigator !== "undefined" ? navigator : null;
    return Boolean(nav && "standalone" in nav && nav.standalone);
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
 * JS page Transition hooks: skip GSAP (done сразу) — PWA standalone / reduced / weak.
 * @returns {boolean}
 */
export function shouldSkipPageMotion() {
    return prefersReducedMotion() || isWeakMotionDevice() || isStandaloneDisplayMode();
}
