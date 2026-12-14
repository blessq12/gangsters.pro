<script setup>
import { computed, defineAsyncComponent, watch } from "vue";
import { useRoute, useRouter } from "vue-router";

const CatalogScreen = defineAsyncComponent(() => import("./CatalogScreen.vue"));
const MenuScreen = defineAsyncComponent(() => import("./MenuScreen.vue"));
const CatalogSetsPanel = defineAsyncComponent(
    () => import("../components/catalog/CatalogSetsPanel.vue"),
);
const CatalogCategoriesPanel = defineAsyncComponent(
    () => import("../components/catalog/CatalogCategoriesPanel.vue"),
);
const CatalogTagsPanel = defineAsyncComponent(
    () => import("../components/catalog/CatalogTagsPanel.vue"),
);
const BranchShowcasePanel = defineAsyncComponent(
    () => import("../components/menu/BranchShowcasePanel.vue"),
);
const BranchSetOffersPanel = defineAsyncComponent(
    () => import("../components/menu/BranchSetOffersPanel.vue"),
);
const BranchEntryTagsPanel = defineAsyncComponent(
    () => import("../components/menu/BranchEntryTagsPanel.vue"),
);

const route = useRoute();
const router = useRouter();

const sections = [
    { id: "products", label: "Товары" },
    { id: "prices", label: "Цены" },
    { id: "sets", label: "Наборы" },
    { id: "set-prices", label: "Цены наборов" },
    { id: "categories", label: "Категории" },
    { id: "showcase", label: "Витрина" },
    { id: "tags", label: "Теги" },
    { id: "entry-tags", label: "Теги на позициях" },
];

const sectionIds = sections.map((item) => item.id);

const section = computed(() => {
    const raw = String(route.query.section || "");
    if (sectionIds.includes(raw)) {
        return raw;
    }
    return "products";
});

/**
 * @param {string} id
 */
function setSection(id) {
    if (section.value === id) {
        return;
    }
    router.replace({
        name: "owner-catalog",
        query: { section: id },
    });
}

watch(
    () => route.query.section,
    () => {
        const raw = String(route.query.section || "");
        if (raw && !sectionIds.includes(raw)) {
            setSection("products");
        }
    },
    { immediate: true },
);
</script>

<template>
    <div class="mx-auto w-full max-w-7xl space-y-6 px-4 py-6 sm:px-6 lg:px-10 lg:py-10">
        <div class="space-y-3">
            <div class="space-y-1">
                <h1 class="text-2xl font-semibold tracking-tight text-bo-fg">Каталог</h1>
                <p class="text-sm text-bo-muted">
                    Товары, цены, наборы, категории и витрина — один каталог сети.
                </p>
            </div>

            <div class="flex flex-wrap gap-2 pt-1">
                <button
                    v-for="item in sections"
                    :key="item.id"
                    type="button"
                    class="h-11 px-4 text-sm font-medium transition-colors duration-150"
                    :class="
                        section === item.id
                            ? 'bg-bo-accent text-white'
                            : 'bg-white/[0.04] text-bo-muted hover:bg-white/[0.08] hover:text-bo-fg'
                    "
                    @click="setSection(item.id)"
                >
                    {{ item.label }}
                </button>
            </div>
        </div>

        <CatalogScreen v-if="section === 'products'" embedded />
        <MenuScreen v-else-if="section === 'prices'" embedded />
        <CatalogSetsPanel v-else-if="section === 'sets'" />
        <BranchSetOffersPanel v-else-if="section === 'set-prices'" embedded />
        <CatalogCategoriesPanel v-else-if="section === 'categories'" />
        <BranchShowcasePanel v-else-if="section === 'showcase'" embedded />
        <CatalogTagsPanel v-else-if="section === 'tags'" />
        <BranchEntryTagsPanel v-else embedded />
    </div>
</template>
