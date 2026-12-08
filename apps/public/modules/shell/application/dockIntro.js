import { nextTick, ref } from "vue";
import {
    INTRO_DOCK_FAILSAFE_MS,
    playIntroScene,
    revealShellMainContent,
    scheduleDockRevealAfterIntro,
} from "../../../animations/animationManager";
import { markPerf, measurePerf } from "./perfMarks";
import { useShellStore } from "../store/shellStore";

/**
 * Порядок shell: intro → dock (bottomBarReady / revealDock).
 * Лента каталога на Home монтируется независимо (скелетон/данные параллельно).
 * bottomBarReady / showBottomNav НЕ зависят от catalog.hasLoaded / decode img.
 *
 * @param {{ themeStore?: { syncThemeColorFromCanvas: () => void }, onDockReveal?: () => void }} [options]
 */
export function useShellIntroDockTimeline({ themeStore, onDockReveal } = {}) {
    const shellStore = useShellStore();

    const introOverlayRef = ref(null);
    const introGlowRef = ref(null);
    const introLogoRef = ref(null);
    const mainRef = ref(null);
    const showIntro = ref(true);
    const bottomBarReady = ref(false);

    /** @type {ReturnType<typeof setTimeout> | null} */
    let dockRevealTimer = null;
    /** @type {ReturnType<typeof setTimeout> | null} */
    let dockFailsafeTimer = null;
    let dockRevealed = false;

    function revealDockNow() {
        if (dockRevealed) {
            return;
        }
        dockRevealed = true;

        if (dockRevealTimer != null) {
            clearTimeout(dockRevealTimer);
            dockRevealTimer = null;
        }
        if (dockFailsafeTimer != null) {
            clearTimeout(dockFailsafeTimer);
            dockFailsafeTimer = null;
        }

        bottomBarReady.value = true;
        shellStore.revealDock();
        markPerf("dock_ready");
        measurePerf("intro_to_dock", "intro_done", "dock_ready");
        onDockReveal?.();
    }

    function onIntroSceneComplete() {
        revealShellMainContent(mainRef.value);
        showIntro.value = false;
        themeStore?.syncThemeColorFromCanvas?.();
        shellStore.completeIntro();
        markPerf("intro_done");

        dockRevealTimer = scheduleDockRevealAfterIntro(() => {
            dockRevealTimer = null;
            revealDockNow();
        });
    }

    function tryPlayIntroScene() {
        const introOverlay = introOverlayRef.value;
        const introLogo = introLogoRef.value;
        const main = mainRef.value;

        if (!main) {
            return false;
        }

        if (!introOverlay || !introLogo) {
            return false;
        }

        playIntroScene({
            introOverlay,
            introGlow: introGlowRef.value,
            introLogo,
            main,
            onComplete: onIntroSceneComplete,
        });

        return true;
    }

    async function presentShellContent() {
        shellStore.beginIntro();
        dockRevealed = false;

        // Fail-safe: dock не ждёт catalog paint / зависший GSAP intro.
        if (dockFailsafeTimer != null) {
            clearTimeout(dockFailsafeTimer);
        }
        dockFailsafeTimer = setTimeout(() => {
            dockFailsafeTimer = null;
            // Всегда раскрываем main: intro мог завершиться, а opacity остаться 0 (iOS PWA / GSAP).
            revealShellMainContent(mainRef.value);
            if (showIntro.value) {
                showIntro.value = false;
                themeStore?.syncThemeColorFromCanvas?.();
                shellStore.completeIntro();
                markPerf("intro_done");
            }
            revealDockNow();
        }, INTRO_DOCK_FAILSAFE_MS);

        await nextTick();

        if (tryPlayIntroScene()) {
            return;
        }

        await nextTick();

        if (tryPlayIntroScene()) {
            return;
        }

        revealShellMainContent(mainRef.value);
        showIntro.value = false;
        shellStore.completeIntro();
        markPerf("intro_done");
        revealDockNow();
    }

    function dispose() {
        if (dockRevealTimer != null) {
            clearTimeout(dockRevealTimer);
            dockRevealTimer = null;
        }
        if (dockFailsafeTimer != null) {
            clearTimeout(dockFailsafeTimer);
            dockFailsafeTimer = null;
        }
    }

    return {
        introOverlayRef,
        introGlowRef,
        introLogoRef,
        mainRef,
        showIntro,
        bottomBarReady,
        presentShellContent,
        dispose,
    };
}
