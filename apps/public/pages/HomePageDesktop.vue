<script setup>
import { computed, nextTick, ref, unref, watch } from "vue";
import { useCatalogPageModel } from "../modules/catalog/application/models";
import { useCatalogCategoryScrollSpy } from "../modules/catalog/application/useCatalogCategoryScrollSpy";
import { useAppDesign } from "../design/useAppDesign";

const d = useAppDesign().components.pages.home.desktop;
const dp = useAppDesign().components.catalog.products;

const {
    showProductDetailModal,
    openProductDetail,
    selectedCategoryId,
    selectedFilterTag,
    nameQuery,
    desktopCardsPerRow,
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
    syncPillScroll: false,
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
    <HomeJumbotronBase variant="desktop" />

    <div :class="d.root">
        <HomePromotionsDesktop />

        <section>
            <header :class="d.menuHeader">
                <div :class="d.menuTitleBlock">
                    <h2 :class="d.menuTitle">Меню</h2>
                    <p :class="d.menuSubtitle">Категории и теги сверху — фильтр по названию.</p>
                </div>
            </header>

            <div :class="dp.nameFilterRow">
                <input
                    v-model="nameQuery"
                    type="search"
                    :class="dp.nameFilterInput"
                    placeholder="Фильтр по названию…"
                    autocomplete="off"
                    enterkeyhint="search"
                    aria-label="Фильтр каталога по названию"
                />
            </div>

            <div v-if="showCategorySkeleton" :class="dp.categorySkeletonRow" aria-hidden="true">
                <div v-for="n in 6" :key="`cat-sk-${n}`" :class="dp.categorySkeletonPill" />
            </div>
            <CatalogCategoriesBase
                v-else
                ref="categoryBarRef"
                v-model="selectedCategoryId"
                v-model:filter-tag="selectedFilterTag"
                :categories="categoryTabs"
                :filter-tags="filterTagTabs"
                variant="desktop"
                :show-all="false"
                pin-on-scroll
                @change="onCategoryChange"
            />

            <div :class="d.catalogControlsRow">
                <CatalogViewControlsDesktop v-model:cards-per-row="desktopCardsPerRow" />
            </div>

            <!-- Лента не ждёт dockReady: скелетон/карточки параллельно intro. -->
            <CatalogProductsBase
                ref="productsCompRef"
                :sections="displayMenuSections"
                :loading="loading"
                :empty-message="catalogEmptyMessage"
                :cards-per-row="desktopCardsPerRow"
                variant="desktop"
                @product-image-click="openProductDetail"
            />
        </section>
    </div>

    <ProductDetailModalBase
        v-model="showProductDetailModal"
        :product="selectedProduct"
        variant="desktop"
    />
</template>

<style scoped></style>
