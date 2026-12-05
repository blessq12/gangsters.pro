<script setup>
import { onMounted } from "vue";
import { useRouter } from "vue-router";
import { useAuthStore } from "../store/authStore";
import { useSessionStore } from "../store/sessionStore";
import { resolveRootRedirect } from "../guard/resolveRootRedirect.js";
import UiLoader from "../components/ui/UiLoader.vue";

const auth = useAuthStore();
const session = useSessionStore();
const router = useRouter();

onMounted(async () => {
    await auth.bootstrap();

    // authRequired не влияет: root всегда уводит с UiLoader (login / panel / home роли).
    const decision = resolveRootRedirect({
        isAuthenticated: auth.isAuthenticated,
        needsPinSetup: auth.needsPinSetup,
        needsPanelSelect: auth.needsPanelSelect,
        role: auth.role,
    });

    if (decision.type === "route") {
        await router.replace({ name: decision.name });
        return;
    }

    const module = await session.activateRole(decision.role, router);
    await router.replace({ name: module.home });
});
</script>

<template>
    <UiLoader />
</template>
