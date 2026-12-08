<script setup>
import { onMounted, onUnmounted, watch } from "vue";
import { useRoute } from "vue-router";
import { playPageEnter, playPageLeave } from "../animations/animationManager";
import { useShellIntroDockTimeline } from "../modules/shell/application/dockIntro";
import { useChromeScrollDim, useDockFooterCollision } from "../modules/shell/application/dockUi";
import { useAppDesign } from "../design/useAppDesign";
import { useShellStore } from "../modules/shell/store/shellStore";
import { useContentStore } from "../modules/content/store";
import { useCatalogStore } from "../modules/catalog/store";
import { useThemeStore } from "../modules/shell/store/themeStore";
import { useUiStore } from "../modules/shell/store/uiStore";
import { useUserStore } from "../modules/client/store/userStore";
import GiftSelectionModal from "../components/checkout/GiftSelectionModal.vue";
import SizePickerModal from "../components/catalog/SizePickerModal.vue";
import BaseModal from "../components/ui/BaseModal.vue";
import {
    scheduleDeferredClientSideEffects,
    scheduleIdlePrefetchCheckoutWizard,
    scheduleIdlePrefetchDockPanels,
} from "../modules/shell/application/useAppBootstrap";

const sh = useAppDesign().components.layoutShell;

const themeStore = useThemeStore();
const userStore = useUserStore();
const uiStore = useUiStore();
const catalogStore = useCatalogStore();
const contentStore = useContentStore();
const shellStore = useShellStore();
const route = useRoute();

themeStore.initTheme();

uiStore.setShowBottomNav(false);

const isHome = () => route.name === "home";

const {
    introOverlayRef,
    introGlowRef,
    introLogoRef,
    mainRef,
    showIntro,
    bottomBarReady,
    presentShellContent,
    dispose: disposeIntroTimeline,
} = useShellIntroDockTimeline({
    themeStore,
    onDockReveal() {
        if (isHome()) {
            uiStore.setShowBottomNav(true);
        }
        // Prefetch панелей / wizard + deferred Echo/WebPush — не от catalog.fetchAll.
        scheduleIdlePrefetchDockPanels();
        scheduleIdlePrefetchCheckoutWizard();
        scheduleDeferredClientSideEffects();
    },
});

useChromeScrollDim({
    uiStore,
    isHome,
});

useDockFooterCollision({
    uiStore,
    isHome,
});

watch(
    () => route.name,
    (name) => {
        if (name !== "home") {
            uiStore.setShowBottomNav(false);
            return;
        }
        if (shellStore.dockReady) {
            uiStore.setShowBottomNav(true);
        }
    },
);

watch(
    () => catalogStore.hasLoaded,
    (loaded) => {
        if (!loaded || !userStore.token) {
            return;
        }

        userStore.fetchClientProfile().catch((e) => {
            console.error("Failed to fetch client profile after catalog load", e);
        });
    },
    { immediate: true },
);

onMounted(() => {
    shellStore.markDataLoading();

    // intro → dock; лента каталога монтируется независимо (скелетон параллельно).
    // fetchAll/content — фон; dock не ждёт hasLoaded / decode img.
    if (!catalogStore.hasLoaded && !catalogStore.loading) {
        void catalogStore.fetchAll();
    }
    if (!contentStore.loaded) {
        void contentStore.fetchBootstrap();
    }

    shellStore.markDataReady();
    void presentShellContent();
});

onUnmounted(() => {
    disposeIntroTimeline();
});
</script>

<template>
    <div :class="[sh.shared.root, sh.shared.typographyRoot, sh.shared.themeDark]">
        <!-- 1) стартовый оверлей с логотипом -->
        <div v-if="showIntro" ref="introOverlayRef" :class="sh.shared.introOverlay">
            <div ref="introGlowRef" :class="sh.shared.introRadialGlow" aria-hidden="true" />
            <img
                ref="introLogoRef"
                src="/images/load_logo.svg"
                alt="Gangsters"
                :class="[sh.mobile.introLogo, 'relative z-10']"
            />
        </div>

        <AppNavbarMobile />
        <MobileMenu />
        <main :class="sh.shared.mainGrow">
            <div
                ref="mainRef"
                :class="sh.mobile.mainContainer"
                data-shell-main-pending
            >
                <router-view v-slot="{ Component, route: viewRoute }">
                    <Transition
                        mode="out-in"
                        @enter="(el, done) => playPageEnter(el, done)"
                        @leave="(el, done) => playPageLeave(el, done)"
                    >
                        <div :key="viewRoute.fullPath">
                            <component :is="Component" />
                        </div>
                    </Transition>
                </router-view>
            </div>
        </main>

        <AppFooter />

        <AppBottomBar v-if="bottomBarReady" />
        <GiftSelectionModal />
        <SizePickerModal />
        <BaseModal />
    </div>
</template>

<style scoped>
[data-shell-main-pending] {
    opacity: 0;
}

.intro-radial-glow {
    --intro-radial-x: 65%;
    --intro-radial-y: 47.5%;
    background: radial-gradient(
        ellipse var(--intro-radial-x) var(--intro-radial-y) at 50% 100%,
        color-mix(in srgb, var(--app-accent) 42%, transparent) 0%,
        color-mix(in srgb, var(--app-accent) 14%, transparent) 48%,
        transparent 72%
    );
}

.app-shell.theme-dark {
    --app-canvas: #191919;
    --app-surface: #ececec;
    --app-surface-fg: #191919;
    --app-accent: #c62424;
    --app-accent-hover: #9e1d1d;
    --app-canvas-fg: #ececec;
    --app-muted: #a3a3a3;
    --app-glass-fill: rgba(0, 0, 0, 0.55);
    --app-accent-soft-bg: rgba(198, 36, 36, 0.12);
    --app-border-on-surface: color-mix(in srgb, var(--app-canvas-fg) 18%, transparent);
    background: var(--app-canvas);
}
</style>
