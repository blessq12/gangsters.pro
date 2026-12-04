<script setup>
import { computed, onMounted, reactive, ref } from "vue";
import { useRouter } from "vue-router";
import { changeMyPassword, fetchMe, updateMyProfile } from "../../api/auth.js";
import { isRegisteredRole } from "../roles/registry";
import { roleLabel } from "../roleLabels.js";
import { useAuthStore } from "../store/authStore";
import { useSessionStore } from "../store/sessionStore";
import { useToast } from "../composables/useToast.js";
import UiBadge from "../components/ui/UiBadge.vue";
import UiButton from "../components/ui/UiButton.vue";
import UiCard from "../components/ui/UiCard.vue";
import UiFormField from "../components/ui/UiFormField.vue";
import UiInput from "../components/ui/UiInput.vue";

const auth = useAuthStore();
const session = useSessionStore();
const router = useRouter();
const toast = useToast();

const loading = ref(false);
const profileSaving = ref(false);
const passwordSaving = ref(false);
const pinSaving = ref(false);

const profile = reactive({
    name: "",
    phone: "",
});
const profileErrors = reactive({});

const passwordForm = reactive({
    current: "",
    next: "",
    confirm: "",
});
const passwordErrors = reactive({});

const pinForm = reactive({
    pin: "",
    confirm: "",
});
const pinErrors = reactive({});

const roles = computed(() => auth.roles);
const panelRoles = computed(() => roles.value.filter(isRegisteredRole));
const showPanels = computed(() => panelRoles.value.length > 1);

const branchText = computed(() => {
    const id = auth.employee?.branch_id;
    if (id == null || id === "") {
        return "Вся компания";
    }
    return `Филиал #${id}`;
});

const pinStatus = computed(() =>
    auth.employee?.has_pin ? "задан" : "не задан",
);

function clearObject(target) {
    Object.keys(target).forEach((key) => {
        delete target[key];
    });
}

function applyEmployeeToForm() {
    profile.name = auth.employee?.name ?? "";
    profile.phone = auth.employee?.phone ?? "";
}

async function refreshMe() {
    loading.value = true;
    try {
        const payload = await fetchMe();
        if (payload?.employee) {
            auth.mergeEmployee(payload.employee);
        }
        applyEmployeeToForm();
    } catch (err) {
        toast.error(err instanceof Error ? err.message : "Не удалось загрузить профиль");
    } finally {
        loading.value = false;
    }
}

async function saveProfile() {
    clearObject(profileErrors);
    if (!String(profile.name).trim()) {
        profileErrors.name = "Обязательное поле";
        toast.error("Проверьте обязательные поля");
        return;
    }
    profileSaving.value = true;
    try {
        const payload = await updateMyProfile({
            name: profile.name.trim(),
            phone: profile.phone.trim() || null,
        });
        if (payload?.employee) {
            auth.mergeEmployee(payload.employee);
        }
        applyEmployeeToForm();
        toast.success("Профиль сохранён");
    } catch (err) {
        toast.error(err instanceof Error ? err.message : "Ошибка сохранения");
    } finally {
        profileSaving.value = false;
    }
}

async function savePassword() {
    clearObject(passwordErrors);
    if (!passwordForm.current) {
        passwordErrors.current = "Обязательное поле";
    }
    if (passwordForm.next.length < 6) {
        passwordErrors.next = "Минимум 6 символов";
    }
    if (passwordForm.next !== passwordForm.confirm) {
        passwordErrors.confirm = "Пароли не совпадают";
    }
    if (Object.keys(passwordErrors).length > 0) {
        toast.error("Проверьте поля пароля");
        return;
    }
    passwordSaving.value = true;
    try {
        await changeMyPassword({
            currentPassword: passwordForm.current,
            newPassword: passwordForm.next,
            newPasswordConfirmation: passwordForm.confirm,
        });
        passwordForm.current = "";
        passwordForm.next = "";
        passwordForm.confirm = "";
        toast.success("Пароль изменён");
    } catch (err) {
        toast.error(err instanceof Error ? err.message : "Не удалось сменить пароль");
    } finally {
        passwordSaving.value = false;
    }
}

async function savePin() {
    clearObject(pinErrors);
    const pin = pinForm.pin.trim();
    const confirm = pinForm.confirm.trim();
    if (!/^\d{4,6}$/.test(pin)) {
        pinErrors.pin = "PIN: 4–6 цифр";
    }
    if (pin !== confirm) {
        pinErrors.confirm = "PIN и подтверждение не совпадают";
    }
    if (Object.keys(pinErrors).length > 0) {
        toast.error("Проверьте PIN");
        return;
    }
    pinSaving.value = true;
    try {
        await auth.setPin(pin, confirm);
        pinForm.pin = "";
        pinForm.confirm = "";
        toast.success("PIN сохранён");
    } catch (err) {
        toast.error(err instanceof Error ? err.message : "Не удалось сохранить PIN");
    } finally {
        pinSaving.value = false;
    }
}

async function switchPanel(nextRole) {
    if (!isRegisteredRole(nextRole) || nextRole === auth.activeRole) {
        return;
    }
    auth.setActiveRole(nextRole);
    const module = await session.activateRole(nextRole, router);
    await router.push({ name: module.home });
}

async function logout() {
    await auth.logout();
    session.clear();
    await router.push({ name: "backoffice-login" });
}

function roleVariant(role) {
    if (role === "owner") {
        return "danger";
    }
    if (role === "administrator") {
        return "warning";
    }
    if (role === "kitchen") {
        return "success";
    }
    return "neutral";
}

onMounted(async () => {
    applyEmployeeToForm();
    await refreshMe();
});
</script>

<template>
    <div class="mx-auto w-full max-w-3xl space-y-6 px-4 py-6 sm:px-6 lg:px-10 lg:py-8">
        <div>
            <h1 class="text-xl font-semibold tracking-tight text-bo-fg">Аккаунт</h1>
            <p class="mt-1 text-sm text-bo-muted">настройки вашей учётки</p>
        </div>

        <p v-if="loading" class="text-sm text-bo-muted">Загрузка…</p>

        <UiCard title="Профиль">
            <div class="grid gap-4 sm:grid-cols-2">
                <UiFormField label="Имя" required :error="profileErrors.name">
                    <UiInput v-model="profile.name" />
                </UiFormField>
                <UiFormField label="Телефон">
                    <UiInput v-model="profile.phone" type="tel" />
                </UiFormField>
                <UiFormField label="Email">
                    <UiInput :model-value="auth.employee?.email ?? ''" disabled />
                </UiFormField>
                <UiFormField label="Филиал">
                    <UiInput :model-value="branchText" disabled />
                </UiFormField>
                <UiFormField label="Роли" class="sm:col-span-2">
                    <div class="mt-1 flex flex-wrap gap-1.5">
                        <UiBadge
                            v-for="role in roles"
                            :key="role"
                            :variant="roleVariant(role)"
                            :text="roleLabel(role)"
                        />
                    </div>
                </UiFormField>
                <UiFormField label="Текущая панель">
                    <UiInput :model-value="roleLabel(auth.activeRole)" disabled />
                </UiFormField>
            </div>
            <div class="mt-4">
                <UiButton :disabled="profileSaving || loading" @click="saveProfile">
                    Сохранить профиль
                </UiButton>
            </div>
        </UiCard>

        <UiCard title="Безопасность">
            <div class="space-y-8">
                <div>
                    <h3 class="text-sm font-medium text-bo-fg">Смена пароля</h3>
                    <div class="mt-3 grid gap-4 sm:grid-cols-2">
                        <UiFormField
                            label="Текущий пароль"
                            required
                            :error="passwordErrors.current"
                            class="sm:col-span-2"
                        >
                            <UiInput
                                v-model="passwordForm.current"
                                type="password"
                                autocomplete="current-password"
                            />
                        </UiFormField>
                        <UiFormField label="Новый пароль" required :error="passwordErrors.next">
                            <UiInput
                                v-model="passwordForm.next"
                                type="password"
                                autocomplete="new-password"
                            />
                        </UiFormField>
                        <UiFormField
                            label="Подтверждение"
                            required
                            :error="passwordErrors.confirm"
                        >
                            <UiInput
                                v-model="passwordForm.confirm"
                                type="password"
                                autocomplete="new-password"
                            />
                        </UiFormField>
                    </div>
                    <div class="mt-3">
                        <UiButton :disabled="passwordSaving" @click="savePassword">
                            Сменить пароль
                        </UiButton>
                    </div>
                </div>

                <div class="border-t border-bo-border pt-6">
                    <h3 class="text-sm font-medium text-bo-fg">PIN для быстрого входа</h3>
                    <p class="mt-1 text-sm text-bo-muted">
                        Статус: {{ pinStatus }}. PIN нужен для быстрого входа после полного логина
                        на устройстве.
                    </p>
                    <div class="mt-3 grid gap-4 sm:grid-cols-2">
                        <UiFormField label="Новый PIN" required :error="pinErrors.pin">
                            <UiInput
                                v-model="pinForm.pin"
                                inputmode="numeric"
                                maxlength="6"
                                autocomplete="off"
                            />
                        </UiFormField>
                        <UiFormField label="Подтверждение" required :error="pinErrors.confirm">
                            <UiInput
                                v-model="pinForm.confirm"
                                inputmode="numeric"
                                maxlength="6"
                                autocomplete="off"
                            />
                        </UiFormField>
                    </div>
                    <div class="mt-3">
                        <UiButton :disabled="pinSaving" @click="savePin">Сохранить PIN</UiButton>
                    </div>
                </div>

                <div class="border-t border-bo-border pt-6">
                    <UiButton class="!bg-white/10 !text-bo-fg" @click="logout">
                        Выйти из аккаунта
                    </UiButton>
                </div>
            </div>
        </UiCard>

        <UiCard v-if="showPanels" title="Панели">
            <ul class="divide-y divide-bo-border border border-bo-border">
                <li
                    v-for="panelRole in panelRoles"
                    :key="panelRole"
                    class="flex items-center justify-between gap-3 px-3 py-3"
                >
                    <div>
                        <p class="text-sm text-bo-fg">{{ roleLabel(panelRole) }}</p>
                        <p
                            v-if="panelRole === auth.activeRole"
                            class="text-xs text-bo-muted"
                        >
                            текущая
                        </p>
                    </div>
                    <UiButton
                        class="!h-9"
                        :disabled="panelRole === auth.activeRole"
                        @click="switchPanel(panelRole)"
                    >
                        Открыть
                    </UiButton>
                </li>
            </ul>
        </UiCard>
    </div>
</template>
