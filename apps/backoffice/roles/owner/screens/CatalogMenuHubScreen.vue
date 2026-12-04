<script setup>
import { computed, defineAsyncComponent, watch } from "vue";
import { useRoute, useRouter } from "vue-router";
import OwnerBranchSelector from "../components/branch/OwnerBranchSelector.vue";
import { useOwnerBranchContext } from "../composables/useOwnerBranchContext.js";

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
const { selectedBranchId, ensureLoaded } = useOwnerBranchContext();

ensureLoaded();

const CTX_CATALOG = "catalog";
const CTX_BRANCH = "branch";

const catalogSections = [
    { id: "products", label: "Товары" },
    { id: "sets", label: "Наборы" },
    { id: "categories", label: "Категории" },
    { id: "tags", label: "Теги" },
];

const branchSections = [
    { id: "prices", label: "Цены и доступность" },
    { id: "sets", label: "Наборы в продаже" },
    { id: "showcase", label: "Витрина категорий" },
    { id: "tags", label: "Теги на позициях" },
];

const ctx = computed(() =>
    String(route.query.ctx) === CTX_BRANCH ? CTX_BRANCH : CTX_CATALOG,
);

const sectionIds = computed(() =>
    ctx.value === CTX_BRANCH
        ? branchSections.map((item) => item.id)
        : catalogSections.map((item) => item.id),
);

const section = computed(() => {
    const raw = String(route.query.section || "");
    if (sectionIds.value.includes(raw)) {
        return raw;
    }
    return ctx.value === CTX_BRANCH ? "prices" : "products";
});

const sections = computed(() =>
    ctx.value === CTX_BRANCH ? branchSections : catalogSections,
);

/**
 * @param {'catalog'|'branch'} nextCtx
 * @param {string} [nextSection]
 */
function setCtx(nextCtx, nextSection) {
    const defaultSection = nextCtx === CTX_BRANCH ? "prices" : "products";
    const sectionId = nextSection || defaultSection;
    router.replace({
        name: "owner-catalog",
        query: { ctx: nextCtx, section: sectionId },
    });
}

/**
 * @param {string} id
 */
function setSection(id) {
    if (section.value === id && String(route.query.ctx || CTX_CATALOG) === ctx.value) {
        return;
    }
    router.replace({
        name: "owner-catalog",
        query: { ctx: ctx.value, section: id },
    });
}

watch(
    () => [route.query.ctx, route.query.section],
    () => {
        const nextCtx = String(route.query.ctx) === CTX_BRANCH ? CTX_BRANCH : CTX_CATALOG;
        const allowed =
            nextCtx === CTX_BRANCH
                ? branchSections.map((item) => item.id)
                : catalogSections.map((item) => item.id);
        const raw = String(route.query.section || "");
        if (raw && !allowed.includes(raw)) {
            setCtx(nextCtx);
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
                    {{
                        ctx === "branch"
                            ? "Этот филиал: цены, витрина и офферы."
                            : "Сеть: товары, наборы, категории и теги — без цен."
                    }}
                </p>
            </div>

            <div class="flex flex-wrap gap-2">
                <button
                    type="button"
                    class="h-11 px-4 text-sm font-medium transition-colors duration-150"
                    :class="
                        ctx === 'catalog'
                            ? 'bg-bo-accent text-white'
                            : 'bg-white/[0.04] text-bo-muted hover:bg-white/[0.08] hover:text-bo-fg'
                    "
                    @click="setCtx('catalog', 'products')"
                >
                    Справочник
                </button>
                <button
                    type="button"
                    class="h-11 px-4 text-sm font-medium transition-colors duration-150"
                    :class="
                        ctx === 'branch'
                            ? 'bg-bo-accent text-white'
                            : 'bg-white/[0.04] text-bo-muted hover:bg-white/[0.08] hover:text-bo-fg'
                    "
                    @click="setCtx('branch', 'prices')"
                >
                    Филиал
                </button>
            </div>

            <OwnerBranchSelector v-if="ctx === 'branch'" />

            <div class="flex flex-wrap gap-2 pt-1">
                <button
                    v-for="item in sections"
                    :key="`${ctx}-${item.id}`"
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

        <template v-if="ctx === 'catalog'">
            <CatalogScreen v-if="section === 'products'" embedded />
            <CatalogSetsPanel v-else-if="section === 'sets'" />
            <CatalogCategoriesPanel v-else-if="section === 'categories'" />
            <CatalogTagsPanel v-else />
        </template>

        <template v-else>
            <template v-if="selectedBranchId">
                <MenuScreen v-if="section === 'prices'" embedded />
                <BranchSetOffersPanel v-else-if="section === 'sets'" embedded />
                <BranchShowcasePanel v-else-if="section === 'showcase'" embedded />
                <BranchEntryTagsPanel v-else embedded />
            </template>
            <p v-else class="text-sm text-bo-muted">Выбери филиал, чтобы управлять меню.</p>
        </template>
    </div>
</template>
