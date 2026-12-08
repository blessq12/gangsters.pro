/* Public SPA service worker + Web Push (client order status). */

self.addEventListener("install", (event) => {
    self.skipWaiting();
    event.waitUntil(Promise.resolve());
});

self.addEventListener("activate", (event) => {
    event.waitUntil(
        (async () => {
            await self.clients.claim();
        })(),
    );
});

/**
 * Навигация и документы — всегда network (не кэшируем HTML со старыми @vite hash).
 * Остальное — pass-through (браузерный HTTP cache / CDN).
 */
self.addEventListener("fetch", (event) => {
    const request = event.request;
    if (request.method !== "GET") {
        return;
    }
    const accept = request.headers.get("accept") || "";
    const isDocument =
        request.mode === "navigate" || accept.includes("text/html");
    if (!isDocument) {
        return;
    }
    event.respondWith(fetch(request, { cache: "no-store" }));
});

/**
 * @param {unknown} raw
 * @returns {Record<string, unknown>}
 */
function parsePushPayload(raw) {
    if (!raw) {
        return {};
    }
    if (typeof raw === "string") {
        try {
            const parsed = JSON.parse(raw);
            return parsed && typeof parsed === "object" ? parsed : { title: raw };
        } catch {
            return { title: raw };
        }
    }
    if (typeof raw === "object") {
        return /** @type {Record<string, unknown>} */ (raw);
    }
    return {};
}

/**
 * Deep link в ЛК (док профиля) + опционально order_id.
 * @param {Record<string, unknown>} data
 * @returns {string}
 */
function deepLinkFromData(data) {
    const orderId = Number(data.order_id);
    const params = new URLSearchParams();
    params.set("dock", "profile");
    if (Number.isFinite(orderId) && orderId > 0) {
        params.set("order_id", String(orderId));
    }
    return `/?${params.toString()}`;
}

self.addEventListener("push", (event) => {
    const data = parsePushPayload(event.data ? event.data.text() : null);
    const title = String(data.title || "Заказ").trim() || "Заказ";
    const body = String(data.message || data.body || "").trim();

    event.waitUntil(
        (async () => {
            const clientsList = await self.clients.matchAll({
                type: "window",
                includeUncontrolled: true,
            });
            const visible = clientsList.some((c) => c.visibilityState === "visible");

            if (visible) {
                for (const client of clientsList) {
                    client.postMessage({
                        type: "client.push",
                        payload: data,
                    });
                }
                return;
            }

            await self.registration.showNotification(title, {
                body,
                data,
                tag: String(data.order_id || data.type || "client-order"),
                renotify: true,
            });
        })(),
    );
});

self.addEventListener("notificationclick", (event) => {
    event.notification.close();
    const data =
        event.notification.data && typeof event.notification.data === "object"
            ? event.notification.data
            : {};
    const targetUrl = deepLinkFromData(data);

    event.waitUntil(
        (async () => {
            const clientsList = await self.clients.matchAll({
                type: "window",
                includeUncontrolled: true,
            });
            for (const client of clientsList) {
                if ("focus" in client) {
                    await client.focus();
                    if ("navigate" in client && typeof client.navigate === "function") {
                        try {
                            await client.navigate(targetUrl);
                            return;
                        } catch {
                            /* fallback below */
                        }
                    }
                    client.postMessage({ type: "client.navigate", url: targetUrl, payload: data });
                    return;
                }
            }
            await self.clients.openWindow(targetUrl);
        })(),
    );
});
