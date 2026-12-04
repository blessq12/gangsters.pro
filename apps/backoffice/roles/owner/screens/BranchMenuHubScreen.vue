<script setup>
import { onMounted } from "vue";
import { useRoute, useRouter } from "vue-router";

/** Legacy: редирект на объединённый хаб Каталог → режим Филиал. */
const route = useRoute();
const router = useRouter();

onMounted(() => {
    router.replace({
        name: "owner-catalog",
        query: {
            ctx: "branch",
            section: route.query.section || "prices",
        },
    });
});
</script>

<template>
    <div class="px-4 py-10 text-sm text-bo-muted">Перенаправление…</div>
</template>
