import { vMaska } from "maska";
import { createPinia } from "pinia";
import { createApp } from "vue";
import Toast, { POSITION } from "vue-toastification";
import "vue-toastification/dist/index.css";
import "./css/style.css";
import "./css/toast.theme.css";
import { registerPwa } from "./pwa/register";
import { setUnauthorizedHandler } from "./http/transport";
import router from "./router";
import App from "./App.vue";
import { useAuthStore } from "./shell/store/authStore";
import { useSessionStore } from "./shell/store/sessionStore";
import { useToast } from "./shell/composables/useToast.js";

const app = createApp(App);
const pinia = createPinia();

app.use(pinia);
app.use(router);
app.use(Toast, {
    position: POSITION.TOP_CENTER,
    timeout: 4000,
    maxToasts: 3,
    newestOnTop: true,
    closeOnClick: true,
    pauseOnHover: true,
    draggable: true,
});
app.directive("maska", vMaska);

setUnauthorizedHandler(() => {
    // Полный logout-UX: реальная потеря сессии (token сброшен transport'ом).
    // Побочный Web Push до конца auth-гейтов не шлём — см. useWebPush.
    const auth = useAuthStore(pinia);
    const session = useSessionStore(pinia);
    try {
        useToast().clear();
    } catch {
        /* toast plugin ещё не готов */
    }
    auth.clearActiveRole();
    auth.setToken(null);
    auth.employee = null;
    session.clear();
    if (router.currentRoute.value.name !== "backoffice-login") {
        router.push({ name: "backoffice-login" });
    }
});

app.mount("#app");
registerPwa();

// Успешный boot — можно снова reload при следующем битом чанке после deploy.
try {
    sessionStorage.removeItem("bo.vite.chunk.reload");
} catch {
    /* private / blocked storage */
}

/** SW notificationclick → router (когда Client.navigate недоступен). */
if ("serviceWorker" in navigator) {
    navigator.serviceWorker.addEventListener("message", (event) => {
        const data = event?.data;
        if (!data || data.type !== "ops.navigate") {
            return;
        }
        let url = String(data.url || "").trim();
        if (!url) {
            return;
        }
        if (url.startsWith("/backoffice")) {
            url = url.slice("/backoffice".length) || "/";
        }
        router.push(url).catch(() => {});
    });
}
