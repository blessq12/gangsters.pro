import "@mdi/font/css/materialdesignicons.min.css";
import { vMaska } from "maska";
import { createPinia } from "pinia";
import { createApp, defineAsyncComponent } from "vue";
import VueLazyload from "vue-lazyload";
import Toast, { POSITION } from "vue-toastification";
import "./css/style.css";
import "./css/vue-toastification.css";
import "./css/toast.theme.css";
import "./bootstrap";
import { registerPwa } from "./pwa/register";
import { applyPageHead } from "./modules/shell/application/usePageHead";
import router from "./router";
import App from "./App.vue";

const app = createApp(App);

app.use(VueLazyload, {
    lazyComponent: true,
    preLoad: 1.5,
    attempt: 1,
    error: "/images/load_logo.svg",
    loading: "/images/load_logo.svg",
    observer: true,
    observerOptions: {
        rootMargin: "0px",
        threshold: 0.1,
    },
});

app.use(createPinia());
app.use(router);
app.use(Toast, {
    position: POSITION.TOP_CENTER,
    timeout: 4000,
    maxToasts: 3,
    newestOnTop: true,
    closeOnClick: true,
    pauseOnHover: true,
    draggable: true,
    accessibility: {
        toastRole: "status",
        closeButtonLabel: "Закрыть",
    },
});
app.directive("maska", vMaska);

/**
 * Auto-register только компоненты без static dual-import.
 * Исключения: checkout steps, dock panels, App-sync (Consent/Search/Closed), FormField/BaseModal.
 */
const vueModules = {
    ...import.meta.glob([
        "./components/**/*.vue",
        "!./components/checkout/**",
        "!./components/layout/dock/**",
        "!./components/company/ClosedForOrdersModal.vue",
        "!./components/layout/SiteConsentNotice.vue",
        "!./components/catalog/CatalogSearchLayer.vue",
        "!./components/catalog/CatalogSearchResults.vue",
        "!./components/catalog/SizePickerModal.vue",
        "!./components/ui/FormField.vue",
        "!./components/ui/BaseModal.vue",
        "!./components/ui/ScrollToTopButton.vue",
    ]),
    ...import.meta.glob("./layouts/SecondaryPageLayout.vue"),
};

Object.entries(vueModules).forEach(([path, loader]) => {
    const name = path
        .split("/")
        .pop()
        .replace(/\.\w+$/, "");
    app.component(name, defineAsyncComponent(loader));
});

router.isReady().then(() => {
    applyPageHead(router.currentRoute.value);
});

app.mount("#app");
registerPwa();

document.querySelectorAll("input, textarea").forEach(function (input) {
    input.addEventListener("focus", function () {
        document.body.style.zoom = "1";
    });
    input.addEventListener("blur", function () {
        document.body.style.zoom = "";
    });
});
