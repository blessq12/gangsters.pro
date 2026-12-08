<script setup>
import { onMounted, onUnmounted, ref, watch, computed } from "vue";
import { useRoute } from "vue-router";
import { useAuthStore } from "../store/authStore";
import { useOpsRealtime } from "../composables/useOpsRealtime.js";
import { useWebPush } from "../composables/useWebPush.js";
import ShellSidebar from "../components/ShellSidebar.vue";
import ShellTopbar from "../components/ShellTopbar.vue";
import { OrderNotesHost, closeNotes } from "../modules/orderNotes/index.js";
import { useOrderNotesStore } from "../modules/orderNotes/orderNotesStore.js";
import { onOpsNotification } from "../realtime/opsRealtimeBus.js";
import {
    bindOpsPushSoundListener,
    bindOpsSoundUnlockOnce,
} from "../realtime/opsSound.js";

const COLLAPSE_KEY = "bo-sidebar-collapsed";
const DESKTOP_QUERY = "(min-width: 1024px)";

const route = useRoute();
const auth = useAuthStore();
const { teardown: teardownOpsRealtime } = useOpsRealtime();
useWebPush();
const orderNotesStore = useOrderNotesStore();

const collapsed = ref(readCollapsed());
const mobileOpen = ref(false);
const isDesktop = ref(true);

/** @type {MediaQueryList|null} */
let media = null;
/** @type {null | (() => void)} */
let stopNotesOps = null;

const showChrome = computed(
    () =>
        !route.meta.guest &&
        !route.meta.selectPanel &&
        !route.meta.setupPin &&
        auth.isAuthenticated,
);

function readCollapsed() {
    try {
        return localStorage.getItem(COLLAPSE_KEY) === "1";
    } catch {
        return false;
    }
}

function syncMedia() {
    isDesktop.value = media ? media.matches : true;
    if (isDesktop.value) {
        mobileOpen.value = false;
    }
}

function toggleSidebar() {
    if (isDesktop.value) {
        collapsed.value = !collapsed.value;
        return;
    }
    mobileOpen.value = !mobileOpen.value;
}

watch(collapsed, (value) => {
    try {
        localStorage.setItem(COLLAPSE_KEY, value ? "1" : "0");
    } catch {
        // localStorage недоступен — состояние живёт до перезагрузки
    }
});

watch(
    () => route.fullPath,
    () => {
        mobileOpen.value = false;
        closeNotes();
    },
);

// Пока !unlocked — listener висит; после login / remount снова bind.
watch(
    () => auth.isAuthenticated,
    (ok) => {
        if (ok) {
            bindOpsSoundUnlockOnce();
        }
    },
    { immediate: true },
);

onMounted(() => {
    bindOpsSoundUnlockOnce();
    bindOpsPushSoundListener();
    media = window.matchMedia(DESKTOP_QUERY);
    syncMedia();
    media.addEventListener("change", syncMedia);
    stopNotesOps = onOpsNotification((payload) => {
        if (String(payload?.type || "") !== "order.note_added") {
            return;
        }
        const orderId = payload.order_id;
        const note =
            payload.data && typeof payload.data === "object"
                ? /** @type {Record<string, unknown>} */ (payload.data).note
                : null;
        if (orderId == null || !note || typeof note !== "object") {
            return;
        }
        orderNotesStore.applyRemoteNote(
            orderId,
            /** @type {Record<string, unknown>} */ (note),
        );
    });
});

onUnmounted(() => {
    media?.removeEventListener("change", syncMedia);
    stopNotesOps?.();
    stopNotesOps = null;
    teardownOpsRealtime();
});
</script>

<template>
    <div class="min-h-dvh bg-bo-canvas text-bo-fg">
        <main
            v-if="!showChrome"
            class="flex min-h-dvh items-center justify-center p-4"
            style="padding-top: max(1rem, env(safe-area-inset-top, 0px)); padding-bottom: max(1rem, env(safe-area-inset-bottom, 0px))"
        >
            <RouterView />
        </main>

        <div v-else class="flex h-dvh overflow-hidden">
            <ShellSidebar
                :collapsed="collapsed && isDesktop"
                :mobile-open="mobileOpen"
                @close="mobileOpen = false"
            />

            <div class="flex min-w-0 flex-1 flex-col overflow-auto">
                <ShellTopbar
                    :collapsed="collapsed"
                    :is-desktop="isDesktop"
                    :mobile-open="mobileOpen"
                    @toggle-sidebar="toggleSidebar"
                />
                <main class="flex min-h-0 min-w-0 flex-1 flex-col">
                    <RouterView />
                </main>
            </div>
        </div>

        <OrderNotesHost v-if="showChrome" />
    </div>
</template>
