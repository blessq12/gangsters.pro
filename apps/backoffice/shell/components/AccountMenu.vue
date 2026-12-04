<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from "vue";
import { useRouter } from "vue-router";
import { isRegisteredRole } from "../roles/registry";
import { roleLabel } from "../roleLabels.js";
import { useAuthStore } from "../store/authStore";
import { useSessionStore } from "../store/sessionStore";

const auth = useAuthStore();
const session = useSessionStore();
const router = useRouter();

const open = ref(false);
const rootEl = ref(null);
const menuEl = ref(null);

const userInitial = computed(() =>
    String(auth.employee?.name ?? "")
        .trim()
        .charAt(0)
        .toUpperCase(),
);

const activeRoleLabel = computed(() => roleLabel(auth.activeRole));

const branchHint = computed(() => {
    const id = auth.employee?.branch_id;
    if (id == null || id === "") {
        return null;
    }
    return `филиал #${id}`;
});

const subtitle = computed(() => {
    const parts = [];
    if (activeRoleLabel.value) {
        parts.push(activeRoleLabel.value);
    }
    if (branchHint.value) {
        parts.push(branchHint.value);
    }
    return parts.join(" · ");
});

const panelRoles = computed(() => auth.roles.filter(isRegisteredRole));
const showPanels = computed(() => panelRoles.value.length > 1);

function close() {
    open.value = false;
}

function toggle() {
    open.value = !open.value;
}

async function goProfile() {
    close();
    await router.push({ name: "backoffice-account" });
}

async function switchPanel(nextRole) {
    if (!isRegisteredRole(nextRole) || nextRole === auth.activeRole) {
        return;
    }
    close();
    auth.setActiveRole(nextRole);
    const module = await session.activateRole(nextRole, router);
    await router.push({ name: module.home });
}

async function logout() {
    close();
    await auth.logout();
    session.clear();
    await router.push({ name: "backoffice-login" });
}

function onDocumentPointerDown(event) {
    if (!open.value) {
        return;
    }
    const target = event.target;
    if (!(target instanceof Node)) {
        return;
    }
    if (rootEl.value?.contains(target)) {
        return;
    }
    close();
}

function onDocumentKeydown(event) {
    if (!open.value) {
        return;
    }
    if (event.key === "Escape") {
        event.preventDefault();
        close();
        rootEl.value?.querySelector("button")?.focus();
    }
}

watch(open, async (value) => {
    if (value) {
        await nextTick();
        menuEl.value?.querySelector("[data-menu-focus]")?.focus();
    }
});

onMounted(() => {
    document.addEventListener("pointerdown", onDocumentPointerDown);
    document.addEventListener("keydown", onDocumentKeydown);
});

onBeforeUnmount(() => {
    document.removeEventListener("pointerdown", onDocumentPointerDown);
    document.removeEventListener("keydown", onDocumentKeydown);
});
</script>

<template>
    <div v-if="auth.employee" ref="rootEl" class="relative">
        <button
            type="button"
            class="flex min-w-0 max-w-full items-center gap-3 text-left transition-colors hover:bg-white/[0.06]"
            aria-haspopup="menu"
            :aria-expanded="open ? 'true' : 'false'"
            aria-label="Меню аккаунта"
            @click="toggle"
        >
            <div class="hidden min-w-0 text-right sm:block">
                <p class="truncate text-sm font-medium text-bo-fg">{{ auth.employee.name }}</p>
                <p v-if="activeRoleLabel" class="truncate text-xs text-bo-muted">
                    Панель: {{ activeRoleLabel }}
                </p>
            </div>
            <span
                class="flex h-10 w-10 shrink-0 items-center justify-center bg-bo-elevated text-sm font-semibold text-bo-fg"
                aria-hidden="true"
            >
                {{ userInitial }}
            </span>
            <span class="hidden pr-1 text-bo-muted sm:inline" aria-hidden="true">▾</span>
        </button>

        <div
            v-if="open"
            ref="menuEl"
            role="menu"
            class="absolute right-0 z-40 mt-2 w-72 border border-bo-border bg-bo-elevated py-1 shadow-bo-lg"
        >
            <div class="border-b border-bo-border px-3 py-2.5">
                <p class="truncate text-sm font-medium text-bo-fg">{{ auth.employee.name }}</p>
                <p v-if="subtitle" class="mt-0.5 truncate text-xs text-bo-muted">{{ subtitle }}</p>
            </div>

            <button
                type="button"
                role="menuitem"
                data-menu-focus
                class="flex w-full px-3 py-2.5 text-left text-sm text-bo-fg transition-colors hover:bg-white/[0.06]"
                @click="goProfile"
            >
                Профиль
            </button>

            <div v-if="showPanels" class="border-t border-bo-border py-1">
                <p class="px-3 py-1.5 text-xs font-medium uppercase tracking-wide text-bo-muted">
                    Панели
                </p>
                <button
                    v-for="panelRole in panelRoles"
                    :key="panelRole"
                    type="button"
                    role="menuitem"
                    class="flex w-full items-center justify-between gap-2 px-3 py-2 text-left text-sm transition-colors"
                    :class="
                        panelRole === auth.activeRole
                            ? 'cursor-default text-bo-muted'
                            : 'text-bo-fg hover:bg-white/[0.06]'
                    "
                    :aria-current="panelRole === auth.activeRole ? 'true' : undefined"
                    :disabled="panelRole === auth.activeRole"
                    @click="switchPanel(panelRole)"
                >
                    <span>{{ roleLabel(panelRole) }}</span>
                    <span v-if="panelRole === auth.activeRole" aria-hidden="true">✓</span>
                </button>
            </div>

            <div class="border-t border-bo-border py-1">
                <button
                    type="button"
                    role="menuitem"
                    class="flex w-full px-3 py-2.5 text-left text-sm text-bo-fg transition-colors hover:bg-white/[0.06]"
                    @click="logout"
                >
                    Выйти
                </button>
            </div>
        </div>
    </div>
</template>
