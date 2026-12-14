<script setup>
import { computed, nextTick, ref, unref, watch } from "vue";
import { storeToRefs } from "pinia";
import { useCatalogPageModel } from "../modules/catalog/application/models";
import { useCatalogSearch } from "../modules/catalog/application/search";
import { useCatalogCategoryScrollSpy } from "../modules/catalog/application/useCatalogCategoryScrollSpy";
import { useAppDesign } from "../design/useAppDesign";

const m = useAppDesign().components.pages.home.mobile;
const dp = useAppDesign().components.catalog.products;
const { openSearch } = useCatalogSearch();

const {
    showProductDetailModal,
    openProductDetail,
    selectedCategoryId,
    selectedFilterTag,
    mobileCardViewMode,
    displayMenuSections,
    categoryTabs,
    filterTagTabs,
    selectedProduct,
    loading,
    catalogEmptyMessage,
} = useCatalogPageModel();

const categoryBarRef = ref(null);
const productsCompRef = ref(null);

const showCategorySkeleton = computed(
    () => Boolean(loading.value) && (categoryTabs.value?.length ?? 0) === 0,
);

const barRef = computed(() => {
    const bar = categoryBarRef.value;
    if (!bar) return null;
    const pinned = Boolean(unref(bar.isPinned));
    if (pinned) {
        return unref(bar.pinnedIslandEl) ?? unref(bar.islandEl) ?? null;
    }
    return unref(bar.islandEl) ?? null;
});
const productsRef = computed(() => unref(productsCompRef.value?.sectionsRoot) ?? null);

const { scrollToCategory, reconnect } = useCatalogCategoryScrollSpy({
    productsRef,
    barRef,
    activeId: selectedCategoryId,
    syncPillScroll: true,
});

function onCategoryChange(id) {
    scrollToCategory(id);
}

watch(
    [displayMenuSections, loading, selectedFilterTag],
    async () => {
        await nextTick();
        if (selectedFilterTag.value == null) {
            reconnect();
        }
    },
    { flush: "post" },
);
</script>

<template>
    <HomeJumbotronBase variant="mobile" />

    <div :class="m.root">
        <HomePromotionsMobile />

        <section>
            <header :class="m.menuHeader">
                <div>
                    <h2 :class="m.menuTitle">Меню</h2>
                    <p :class="m.menuSubtitle">Категории сверху — поиск по кнопке в баре.</p>
                </div>
            </header>

            <div v-if="showCategorySkeleton" :class="dp.categorySkeletonRow" aria-hidden="true">
                <div v-for="n in 5" :key="`cat-sk-${n}`" :class="dp.categorySkeletonPill" />
            </div>
            <CatalogCategoriesBase
                v-else
                ref="categoryBarRef"
                v-model="selectedCategoryId"
                :categories="categoryTabs"
                variant="mobile"
                :show-all="false"
                show-search-button
                pin-on-scroll
                @change="onCategoryChange"
                @search="openSearch"
            />

            <CatalogFilterTagsBase v-model="selectedFilterTag" :tags="filterTagTabs" />

            <CatalogViewControlsMobile
                :class="m.viewControls"
                v-model:view-mode="mobileCardViewMode"
            />

            <!-- Лента не ждёт dockReady: скелетон/карточки параллельно intro. -->
            <CatalogProductsBase
                ref="productsCompRef"
                :sections="displayMenuSections"
                :loading="loading"
                :empty-message="catalogEmptyMessage"
                :mobile-card-view-mode="mobileCardViewMode"
                variant="mobile"
                @product-image-click="openProductDetail"
            />
        </section>
    </div>

    <ProductDetailModalBase
        v-model="showProductDetailModal"
        :product="selectedProduct"
        variant="mobile"
    />
</template>

<style scoped></style>
