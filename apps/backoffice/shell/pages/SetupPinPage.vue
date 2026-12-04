<script setup>
import { onMounted, ref } from "vue";
import { useRouter, useRoute } from "vue-router";
import { useAuthStore } from "../store/authStore";
import { useSessionStore } from "../store/sessionStore";
import { isRegisteredRole } from "../roles/registry";
import UiButton from "../components/ui/UiButton.vue";
import UiInput from "../components/ui/UiInput.vue";

const auth = useAuthStore();
const session = useSessionStore();
const router = useRouter();
const route = useRoute();

const pin = ref("");
const pinConfirmation = ref("");
const error = ref("");
const submitting = ref(false);
const ready = ref(false);

async function goNext() {
    if (!auth.assertCanEnterPanel()) {
        await router.replace({ name: "backoffice-setup-pin" });
        return;
    }
    const roles = auth.roles;
    if (roles.length > 1) {
        await router.replace({
            name: "backoffice-select-panel",
            query: route.query.redirect ? { redirect: String(route.query.redirect) } : undefined,
        });
        return;
    }
    const role = roles[0];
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

async function submit() {
    error.value = "";
    const value = pin.value.trim();
    const confirm = pinConfirmation.value.trim();
    if (!/^\d{4,6}$/.test(value)) {
        error.value = "PIN должен быть 4–6 цифр.";
        return;
    }
    if (value !== confirm) {
        error.value = "PIN и подтверждение не совпадают.";
        return;
    }
    submitting.value = true;
    try {
        await auth.setPin(value, confirm);
        await goNext();
    } catch (reason) {
        error.value = reason instanceof Error ? reason.message : "Не удалось сохранить PIN.";
    } finally {
        submitting.value = false;
    }
}

async function logout() {
    await auth.logout();
    session.clear();
    await router.replace({ name: "backoffice-login" });
}

onMounted(async () => {
    if (!auth.isAuthenticated) {
        await router.replace({ name: "backoffice-login" });
        return;
    }
    if (auth.employee?.has_pin === true) {
        await goNext();
        return;
    }
    ready.value = true;
});
</script>

<template>
    <section
        v-if="ready"
        class="w-full max-w-sm border border-bo-border bg-bo-glass p-6 shadow-bo-lg backdrop-blur-md sm:p-8"
    >
        <h1 class="text-xl font-semibold text-bo-fg">Создайте PIN</h1>
        <p class="mt-1 text-sm text-bo-muted">
            Создайте PIN для быстрого входа. PIN привязан к вашему аккаунту. После сохранения
            аккаунт появится в быстром входе на этом устройстве.
        </p>
        <p class="mt-2 text-sm text-bo-fg">{{ auth.employee?.name }}</p>
        <p
            v-if="error"
            class="mt-4 border border-red-500/40 bg-red-950/40 px-3 py-2 text-sm text-red-200"
        >
            {{ error }}
        </p>
        <form class="mt-6 space-y-4" @submit.prevent="submit">
            <label class="block text-sm">
                <span class="text-bo-muted">PIN (4–6 цифр)</span>
                <UiInput
                    v-model="pin"
                    inputmode="numeric"
                    maxlength="6"
                    autocomplete="off"
                    required
                />
            </label>
            <label class="block text-sm">
                <span class="text-bo-muted">Подтверждение PIN</span>
                <UiInput
                    v-model="pinConfirmation"
                    inputmode="numeric"
                    maxlength="6"
                    autocomplete="off"
                    required
                />
            </label>
            <UiButton type="submit" class="w-full justify-center" :disabled="submitting">
                Сохранить PIN
            </UiButton>
        </form>
        <p class="mt-4 text-sm">
            <button
                type="button"
                class="text-bo-muted underline hover:text-bo-fg"
                :disabled="submitting"
                @click="logout"
            >
                Выйти
            </button>
        </p>
    </section>
</template>
