<script setup>
import { computed } from "vue";
import { useRouter, useRoute } from "vue-router";
import { useAuthStore } from "../store/authStore";
import { useSessionStore } from "../store/sessionStore";
import { isRegisteredRole } from "../roles/registry";
import UiButton from "../components/ui/UiButton.vue";

const auth = useAuthStore();
const session = useSessionStore();
const router = useRouter();
const route = useRoute();

const roleLabels = {
    owner: "Владелец",
    administrator: "Администратор",
    kitchen: "Кухня",
    courier: "Курьер",
};

const panels = computed(() =>
    auth.roles.filter(isRegisteredRole).map((role) => ({
        role,
        label: roleLabels[role] ?? role,
    })),
);

async function choose(role) {
    auth.setActiveRole(role);
    const module = await session.activateRole(role, router);
    const redirect = typeof route.query.redirect === "string" ? route.query.redirect : null;
    if (redirect && redirect.startsWith("/") && router.resolve(redirect).name) {
        await router.replace(redirect);
        return;
    }
    await router.replace({ name: module.home });
}
</script>

<template>
    <section
        class="w-full max-w-md border border-bo-border bg-bo-glass p-6 shadow-bo-lg backdrop-blur-md sm:p-8"
    >
        <h1 class="text-xl font-semibold text-bo-fg">Выбор панели</h1>
        <p class="mt-1 text-sm text-bo-muted">
            {{ auth.employee?.name }} — доступно несколько ролей.
        </p>
        <div class="mt-6 grid gap-3">
            <UiButton
                v-for="panel in panels"
                :key="panel.role"
                class="w-full justify-center"
                @click="choose(panel.role)"
            >
                {{ panel.label }}
            </UiButton>
        </div>
    </section>
</template>
