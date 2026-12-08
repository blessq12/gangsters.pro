/**
 * Register the public SPA PWA.
 * Network-only SW + reload on controllerchange — не держим HTML со старыми hash chunk'ов.
 */
export function registerPwa() {
    if (!("serviceWorker" in navigator)) {
        return;
    }

    const link = document.createElement("link");
    link.rel = "manifest";
    link.href = "/pwa/public/manifest.webmanifest";
    document.head.appendChild(link);

    let refreshing = false;
    navigator.serviceWorker.addEventListener("controllerchange", () => {
        if (refreshing) {
            return;
        }
        refreshing = true;
        window.location.reload();
    });

    window.addEventListener("load", () => {
        navigator.serviceWorker
            .register("/pwa/public/sw.js", { scope: "/" })
            .then((registration) => {
                void registration.update();
                registration.addEventListener("updatefound", () => {
                    const installing = registration.installing;
                    if (!installing) {
                        return;
                    }
                    installing.addEventListener("statechange", () => {
                        if (
                            installing.state === "installed" &&
                            navigator.serviceWorker.controller
                        ) {
                            // Новый SW уже skipWaiting в install → controllerchange → reload.
                        }
                    });
                });
            })
            .catch((err) => {
                if (import.meta.env.DEV) {
                    console.warn("[pwa] public service worker register failed", err);
                } else {
                    console.warn("[pwa] public service worker register failed");
                }
            });
    });
}
