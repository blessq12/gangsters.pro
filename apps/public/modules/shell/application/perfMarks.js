/**
 * DEV performance marks для Home TTI (intro → dock → catalog).
 * Production: no-op (без шума в консоли).
 */

/**
 * @param {string} name
 */
export function markPerf(name) {
    if (!import.meta.env.DEV || typeof performance === "undefined") {
        return;
    }
    const label = `gs:${name}`;
    try {
        performance.mark(label);
    } catch {
        /* noop */
    }
    console.info("[perf]", name, `${performance.now().toFixed(0)}ms`);
}

/**
 * @param {string} name
 * @param {string} startMark
 * @param {string} endMark
 */
export function measurePerf(name, startMark, endMark) {
    if (!import.meta.env.DEV || typeof performance === "undefined") {
        return;
    }
    try {
        performance.measure(`gs:${name}`, `gs:${startMark}`, `gs:${endMark}`);
        const entries = performance.getEntriesByName(`gs:${name}`, "measure");
        const last = entries[entries.length - 1];
        if (last) {
            console.info("[perf:measure]", name, `${last.duration.toFixed(0)}ms`);
        }
    } catch {
        /* marks могут отсутствовать */
    }
}
