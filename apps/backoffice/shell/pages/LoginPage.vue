<script setup>
import { computed, onMounted, ref } from "vue";
import { RouterLink, useRouter, useRoute } from "vue-router";
import { list as listRoster, remove as removeRoster } from "../deviceAccountRoster.js";
import { useAuthStore } from "../store/authStore";
import { useSessionStore } from "../store/sessionStore";
import { isRegisteredRole } from "../roles/registry";
import UiButton from "../components/ui/UiButton.vue";
import UiInput from "../components/ui/UiInput.vue";

const LEGACY_ROSTER_KEY = "bo.device.account_roster.v1";

const auth = useAuthStore();
const session = useSessionStore();
const router = useRouter();
const route = useRoute();

const roster = ref([]);
const mode = ref("email");
const email = ref("");
const password = ref("");
const error = ref("");
const submitting = ref(false);
const selectedAccount = ref(null);
const pinDigits = ref("");
const pinReadyBanner = ref("");

const roleLabels = {
    owner: "Владелец",
    administrator: "Админ",
    kitchen: "Кухня",
    courier: "Курьер",
};

const pinDisplay = computed(() => "•".repeat(pinDigits.value.length));
const hasRoster = computed(() => roster.value.length > 0);

function purgeLegacyRoster() {
    if (typeof window === "undefined") {
        return;
    }
    try {
        window.localStorage.removeItem(LEGACY_ROSTER_KEY);
    } catch {
        // ignore
    }
}

function refreshRoster() {
    roster.value = listRoster();
}

function rolesText(roles) {
    if (!Array.isArray(roles) || roles.length === 0) {
        return "";
    }
    return roles.map((role) => roleLabels[role] ?? role).join(" · ");
}

async function goPanelOrHome(employee) {
    if (employee?.has_pin !== true || !auth.assertCanEnterPanel()) {
        await router.replace({
            name: "backoffice-setup-pin",
            query: route.query.redirect ? { redirect: String(route.query.redirect) } : undefined,
        });
        return;
    }
    const roles = Array.isArray(employee?.roles) ? employee.roles : [];
    if (roles.length > 1) {
        await router.replace({
            name: "backoffice-select-panel",
            query: route.query.redirect ? { redirect: String(route.query.redirect) } : undefined,
        });
        return;
    }
    const role = roles[0] ?? employee?.role;
    if (!isRegisteredRole(role)) {
        throw new Error("Неизвестная роль сотрудника.");
    }
    auth.setActiveRole(role);
    if (!auth.assertCanEnterPanel()) {
        await router.replace({ name: "backoffice-setup-pin" });
        return;
    }
    const module = await session.activateRole(role, router);
    const redirect = typeof route.query.redirect === "string" ? route.query.redirect : null;
    if (redirect && redirect.startsWith("/") && router.resolve(redirect).name) {
        await router.replace(redirect);
        return;
    }
    await router.replace({ name: module.home });
}

/** Полный email-login: SetupPin только если has_pin=false. */
async function finishFullLogin(employee) {
    if (employee?.has_pin !== true) {
        await router.replace({
            name: "backoffice-setup-pin",
            query: route.query.redirect ? { redirect: String(route.query.redirect) } : undefined,
        });
        return;
    }
    await goPanelOrHome(employee);
}

/** PIN-login: SetupPin запрещён. Без PIN на сервере login-pin уже фейлится. */
async function finishQuickLogin(employee) {
    if (employee?.has_pin !== true) {
        throw new Error("Неверный PIN или аккаунт.");
    }
    await goPanelOrHome(employee);
}

async function submitEmail() {
    error.value = "";
    pinReadyBanner.value = "";
    submitting.value = true;
    try {
        const employee = await auth.login(email.value.trim(), password.value);
        refreshRoster();
        if (employee?.has_pin === true) {
            pinReadyBanner.value = "Быстрый вход по PIN доступен на этом устройстве.";
        }
        await finishFullLogin(employee);
    } catch (reason) {
        error.value = reason instanceof Error ? reason.message : "Не удалось войти.";
    } finally {
        submitting.value = false;
    }
}

function selectAccount(account) {
    selectedAccount.value = account;
    pinDigits.value = "";
    error.value = "";
    mode.value = "quick";
}

function forgetAccount(account, event) {
    event?.stopPropagation?.();
    removeRoster(account.employee_id);
    if (selectedAccount.value?.employee_id === account.employee_id) {
        selectedAccount.value = null;
        pinDigits.value = "";
    }
    refreshRoster();
    if (roster.value.length === 0) {
        mode.value = "email";
    }
}

function appendPin(digit) {
    if (pinDigits.value.length >= 6 || submitting.value) {
        return;
    }
    pinDigits.value += String(digit);
    if (pinDigits.value.length === 6) {
        void submitPin();
    }
}

function backspacePin() {
    pinDigits.value = pinDigits.value.slice(0, -1);
}

function clearPin() {
    pinDigits.value = "";
}

async function submitPin() {
    if (!selectedAccount.value || pinDigits.value.length < 4 || submitting.value) {
        return;
    }
    error.value = "";
    submitting.value = true;
    try {
        const employee = await auth.loginPin(selectedAccount.value.employee_id, pinDigits.value);
        await finishQuickLogin(employee);
    } catch (reason) {
        error.value = reason instanceof Error ? reason.message : "Неверный PIN или аккаунт.";
        pinDigits.value = "";
    } finally {
        submitting.value = false;
    }
}

function openEmailMode() {
    mode.value = "email";
    selectedAccount.value = null;
    pinDigits.value = "";
    error.value = "";
}

function openQuickMode() {
    mode.value = "quick";
    error.value = "";
}

onMounted(() => {
    purgeLegacyRoster();
    refreshRoster();
    mode.value = roster.value.length > 0 ? "quick" : "email";
});
</script>

<template>
    <section
        class="w-full max-w-md border border-bo-border bg-bo-glass p-6 shadow-bo-lg backdrop-blur-md sm:p-8"
    >
        <h1 class="text-xl font-semibold text-bo-fg">Вход в бэкофис</h1>
        <p class="mt-1 text-sm text-bo-muted">Только для сотрудников.</p>

        <div v-if="hasRoster" class="mt-4 flex gap-2 text-sm">
            <button
                type="button"
                class="px-3 py-1.5 transition-colors"
                :class="
                    mode === 'quick'
                        ? 'bg-bo-accent-soft text-bo-fg'
                        : 'text-bo-muted hover:text-bo-fg'
                "
                @click="openQuickMode"
            >
                Быстрый вход
            </button>
            <button
                type="button"
                class="px-3 py-1.5 transition-colors"
                :class="
                    mode === 'email'
                        ? 'bg-bo-accent-soft text-bo-fg'
                        : 'text-bo-muted hover:text-bo-fg'
                "
                @click="openEmailMode"
            >
                Email
            </button>
        </div>

        <p
            v-if="pinReadyBanner"
            class="mt-4 border border-bo-border bg-bo-elevated px-3 py-2 text-sm text-bo-fg"
        >
            {{ pinReadyBanner }}
        </p>

        <p
            v-if="error"
            class="mt-4 border border-red-500/40 bg-red-950/40 px-3 py-2 text-sm text-red-200"
        >
            {{ error }}
        </p>

        <div v-if="mode === 'quick' && hasRoster" class="mt-6 space-y-4">
            <div v-if="!selectedAccount" class="grid gap-2">
                <button
                    v-for="account in roster"
                    :key="account.employee_id"
                    type="button"
                    class="border border-bo-border bg-bo-field px-3 py-3 text-left transition-colors hover:border-bo-border-strong"
                    @click="selectAccount(account)"
                >
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <p class="truncate text-sm font-medium text-bo-fg">{{ account.name }}</p>
                            <p class="mt-1 truncate text-xs text-bo-muted">
                                {{ rolesText(account.roles) }}
                            </p>
                        </div>
                        <span
                            role="button"
                            tabindex="0"
                            class="shrink-0 text-xs text-bo-muted underline hover:text-bo-fg"
                            @click="forgetAccount(account, $event)"
                            @keydown.enter.prevent="forgetAccount(account, $event)"
                        >
                            Забыть
                        </span>
                    </div>
                </button>
            </div>

            <div v-else class="space-y-4">
                <div class="flex items-center justify-between gap-3">
                    <div>
                        <p class="text-sm font-medium text-bo-fg">{{ selectedAccount.name }}</p>
                        <p class="text-xs text-bo-muted">{{ rolesText(selectedAccount.roles) }}</p>
                    </div>
                    <button
                        type="button"
                        class="text-sm text-bo-muted underline hover:text-bo-fg"
                        @click="selectedAccount = null"
                    >
                        Другой
                    </button>
                </div>
                <div
                    class="flex h-12 items-center justify-center border border-bo-border bg-bo-field text-2xl tracking-[0.4em] text-bo-fg"
                >
                    {{ pinDisplay || "PIN" }}
                </div>
                <div class="grid grid-cols-3 gap-2">
                    <button
                        v-for="digit in [1, 2, 3, 4, 5, 6, 7, 8, 9]"
                        :key="digit"
                        type="button"
                        class="h-12 border border-bo-border bg-bo-field text-lg text-bo-fg transition-colors hover:border-bo-border-strong"
                        :disabled="submitting"
                        @click="appendPin(digit)"
                    >
                        {{ digit }}
                    </button>
                    <button
                        type="button"
                        class="h-12 border border-bo-border bg-bo-field text-sm text-bo-muted"
                        :disabled="submitting"
                        @click="clearPin"
                    >
                        C
                    </button>
                    <button
                        type="button"
                        class="h-12 border border-bo-border bg-bo-field text-lg text-bo-fg"
                        :disabled="submitting"
                        @click="appendPin(0)"
                    >
                        0
                    </button>
                    <button
                        type="button"
                        class="h-12 border border-bo-border bg-bo-field text-sm text-bo-muted"
                        :disabled="submitting"
                        @click="backspacePin"
                    >
                        ←
                    </button>
                </div>
                <UiButton
                    class="w-full justify-center"
                    :disabled="submitting || pinDigits.length < 4"
                    @click="submitPin"
                >
                    Войти
                </UiButton>
            </div>

            <p class="text-sm">
                <button
                    type="button"
                    class="text-bo-muted underline transition-colors hover:text-bo-accent"
                    @click="openEmailMode"
                >
                    Другой аккаунт / email
                </button>
            </p>
        </div>

        <form v-else class="mt-6 space-y-4" @submit.prevent="submitEmail">
            <p v-if="!hasRoster" class="text-sm text-bo-muted">
                На этом устройстве ещё нет аккаунтов для быстрого входа. Войди по email и паролю.
            </p>
            <label class="block text-sm">
                <span class="text-bo-muted">Email</span>
                <UiInput v-model="email" type="email" required autocomplete="username" />
            </label>
            <label class="block text-sm">
                <span class="text-bo-muted">Пароль</span>
                <UiInput
                    v-model="password"
                    type="password"
                    required
                    autocomplete="current-password"
                />
            </label>
            <UiButton type="submit" class="w-full justify-center" :disabled="submitting">
                Войти
            </UiButton>
            <p class="text-sm">
                <RouterLink
                    :to="{ name: 'backoffice-forgot-password' }"
                    class="text-bo-muted underline transition-colors hover:text-bo-accent"
                >
                    Забыли пароль?
                </RouterLink>
            </p>
            <p v-if="hasRoster" class="text-sm">
                <button
                    type="button"
                    class="text-bo-muted underline transition-colors hover:text-bo-accent"
                    @click="openQuickMode"
                >
                    Быстрый вход по PIN
                </button>
            </p>
        </form>
    </section>
</template>
