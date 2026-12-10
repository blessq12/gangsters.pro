/* Backoffice SPA service worker + Web Push. */
/* cache-bust: 2026-12-10 — после deploy браузер подтянет новый SW. */

self.addEventListener("install", (event) => {
    self.skipWaiting();
    event.waitUntil(Promise.resolve());
});

self.addEventListener("activate", (event) => {
    event.waitUntil(self.clients.claim());
});

self.addEventListener("fetch", () => {
    // pass-through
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
 * @param {Record<string, unknown>} data
 * @returns {string}
 */
function deepLinkFromData(data) {
    const audience = String(data.audience || "");
    const orderId = Number(data.order_id);
    const sheetId = Number(data.route_sheet_id);
    const type = String(data.type || "");

    if (audience === "kitchen") {
        if (Number.isFinite(orderId) && orderId > 0) {
            return `/backoffice/production/ticket/${orderId}`;
        }
        return "/backoffice/production/queue";
    }

    if (audience === "courier") {
        if (Number.isFinite(sheetId) && sheetId > 0) {
            return `/backoffice/courier/deliveries/${sheetId}`;
        }
        return "/backoffice/courier/deliveries";
    }

    if (type === "order.note_added" && Number.isFinite(orderId) && orderId > 0) {
        return `/backoffice/administrator/orders/${orderId}`;
    }

    if (Number.isFinite(orderId) && orderId > 0) {
        return `/backoffice/administrator/orders/${orderId}`;
    }

    if (type.startsWith("delivery.")) {
        return "/backoffice/administrator/logistics";
    }

    return "/backoffice/administrator/live-orders";
}

self.addEventListener("push", (event) => {
    const data = parsePushPayload(event.data ? event.data.text() : null);
    const title = String(data.title || "Уведомление").trim() || "Уведомление";
    const body = String(data.message || data.body || "").trim();

    event.waitUntil(
        (async () => {
            const clientsList = await self.clients.matchAll({
                type: "window",
                includeUncontrolled: true,
            });
            const visible = clientsList.some((c) => c.visibilityState === "visible");

            // Visible: SPA уже рисует toast через Echo/ops.push — OS Notification = дубль.
            // Background: только system notification (push жив).
            if (visible) {
                for (const client of clientsList) {
                    client.postMessage({
                        type: "ops.push",
                        payload: data,
                    });
                }
                return;
            }

            await self.registration.showNotification(title, {
                body,
                data,
                tag: String(data.id || data.type || "ops"),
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
                    client.postMessage({ type: "ops.navigate", url: targetUrl });
                    return;
                }
            }
            await self.clients.openWindow(targetUrl);
        })(),
    );
});
