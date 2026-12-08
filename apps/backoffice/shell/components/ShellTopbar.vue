<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from "vue";
import { useRoute, useRouter } from "vue-router";
import { getDashboardSummary } from "../../api/dashboard.js";
import { createSearchContext } from "../search/createSearchContext.js";
import { roleHasGlobalSearch } from "../search/providers/index.js";
import AccountMenu from "./AccountMenu.vue";
import BranchMenuModal from "./menu/BranchMenuModal.vue";
import GlobalSearchPanel from "./search/GlobalSearchPanel.vue";
import { useOpsListSync } from "../composables/useOpsListSync.js";
import { matchTopbarReady } from "../realtime/opsListMatch.js";
import ShellIcon from "./ShellIcon.vue";

/** Safety-net: realtime packing/kitchen.completed обновляет счётчик. */
const READY_POLL_MS = 60_000;

const props = defineProps({
    collapsed: { type: Boolean, default: false },
    isDesktop: { type: Boolean, default: true },
    mobileOpen: { type: Boolean, default: false },
});

const emit = defineEmits(["toggle-sidebar"]);

const router = useRouter();
const route = useRoute();
const { role, branchId, ensureContext } = createSearchContext();

const menuOpen = ref(false);
/** Последний известный ops.ready; при ошибке refresh не сбрасываем. */
const readyCount = ref(0);

/** @type {ReturnType<typeof setInterval>|null} */
let pollTimer = null;

const showBranchMenu = computed(
    () => (role.value === "administrator" || role.value === "owner") && branchId.value != null,
);

const showGlobalSearch = computed(() => roleHasGlobalSearch(role.value));

const showPacking = computed(() => role.value === "administrator");

const packingActive = computed(() => route.name === "administrator-packing");

const readyBadge = computed(() => {
    const n = readyCount.value;
    if (!Number.isFinite(n) || n < 1) {
        return "";
    }
    if (n > 99) {
        return "99+";
    }
    return String(n);
});

const toggleLabel = computed(() => {
    if (props.isDesktop) {
        return props.collapsed ? "Развернуть меню" : "Свернуть меню";
    }
    return props.mobileOpen ? "Закрыть меню" : "Открыть меню";
});

async function refreshReadyCount() {
    if (!showPacking.value || branchId.value == null) {
        return;
    }
    try {
        const summary = await getDashboardSummary({ branch_id: branchId.value });
        const n = Number(summary?.ops?.ready ?? 0);
        if (Number.isFinite(n) && n >= 0) {
            readyCount.value = n;
        }
    } catch {
        // тихо: оставляем прошлый count
    }
}

function goPacking() {
    router.push({ name: "administrator-packing" });
}

function onWindowFocus() {
    refreshReadyCount();
}

function onVisibilityChange() {
    if (document.visibilityState === "visible") {
        refreshReadyCount();
    }
}

function startReadyPolling() {
    stopReadyPolling();
    if (!showPacking.value) {
        return;
    }
    pollTimer = setInterval(() => {
        refreshReadyCount();
    }, READY_POLL_MS);
    window.addEventListener("focus", onWindowFocus);
    document.addEventListener("visibilitychange", onVisibilityChange);
}

function stopReadyPolling() {
    if (pollTimer != null) {
        clearInterval(pollTimer);
        pollTimer = null;
    }
    window.removeEventListener("focus", onWindowFocus);
    document.removeEventListener("visibilitychange", onVisibilityChange);
}

useOpsListSync({
    match: (payload) => showPacking.value && matchTopbarReady(payload),
    onSync: () => {
        refreshReadyCount();
    },
});

onMounted(async () => {
    await ensureContext();
    if (showPacking.value) {
        await refreshReadyCount();
        startReadyPolling();
    }
});

onBeforeUnmount(() => {
    stopReadyPolling();
});

watch(branchId, (id) => {
    if (showPacking.value && id != null) {
        refreshReadyCount();
    }
});

watch(
    () => route.name,
    (name) => {
        if (showPacking.value && name === "administrator-packing") {
            refreshReadyCount();
        }
    },
);
</script>

<template>
    <header
        class="sticky top-0 z-20 flex min-h-16 shrink-0 items-center gap-3 border-b border-bo-border bg-bo-canvas/80 px-3 backdrop-blur-md sm:gap-4 sm:px-6 lg:px-10"
        style="padding-top: env(safe-area-inset-top, 0px); padding-left: max(0.75rem, env(safe-area-inset-left, 0px)); padding-right: max(0.75rem, env(safe-area-inset-right, 0px))"
    >
        <button
            type="button"
            class="flex h-10 w-10 items-center justify-center text-bo-muted transition-colors hover:bg-white/[0.06] hover:text-bo-fg"
            :aria-label="toggleLabel"
            :title="toggleLabel"
            @click="emit('toggle-sidebar')"
        >
            <span class="flex flex-col gap-[5px]" aria-hidden="true">
                <span class="block h-px w-5 bg-current" />
                <span class="block h-px w-5 bg-current" />
                <span class="block h-px w-3.5 bg-current" />
            </span>
        </button>

        <div class="flex min-w-0 items-center gap-2.5 lg:hidden">
            <img src="/images/load_logo.svg" alt="Gangsters" class="h-8 w-auto shrink-0" />
            <img
                src="/images/logo_text.svg"
                alt=""
                class="hidden h-4 w-auto min-w-0 min-[400px]:block"
            />
        </div>

        <div class="ml-auto flex min-w-0 items-center gap-3 overflow-visible sm:gap-4">
            <GlobalSearchPanel v-if="showGlobalSearch" :is-desktop="isDesktop" />
            <button
                v-if="showPacking"
                type="button"
                class="relative flex h-10 w-10 shrink-0 items-center justify-center overflow-visible transition-colors"
                :class="
                    packingActive
                        ? 'bg-bo-accent/20 text-bo-fg'
                        : 'text-bo-muted hover:bg-white/[0.06] hover:text-bo-fg'
                "
                aria-label="Сборка"
                title="Сборка"
                @click="goPacking"
            >
                <ShellIcon name="pack" class="h-5 w-5" />
                <span
                    v-if="readyBadge"
                    class="absolute -right-0.5 -top-0.5 z-10 inline-flex min-w-[1.125rem] items-center justify-center rounded-sm bg-bo-accent px-1 text-[10px] font-semibold leading-4 text-bo-fg tabular-nums"
                >
                    {{ readyBadge }}
                </span>
            </button>
            <button
                v-if="showBranchMenu"
                type="button"
                class="flex h-10 w-10 shrink-0 items-center justify-center text-bo-muted transition-colors hover:bg-white/[0.06] hover:text-bo-fg"
                aria-label="Меню филиала"
                title="Меню филиала"
                @click="menuOpen = true"
            >
                <ShellIcon name="catalog" class="h-5 w-5" />
            </button>
            <AccountMenu />
        </div>
    </header>

    <BranchMenuModal
        v-if="showBranchMenu"
        v-model:open="menuOpen"
        :branch-id="branchId"
        :is-desktop="isDesktop"
    />
</template>
