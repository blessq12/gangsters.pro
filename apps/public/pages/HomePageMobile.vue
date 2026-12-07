<script setup>
import { computed, nextTick, ref, unref, watch } from "vue";
import { storeToRefs } from "pinia";
import { useCatalogPageModel } from "../modules/catalog/application/models";
import { useCatalogSearch } from "../modules/catalog/application/search";
import { useCatalogCategoryScrollSpy } from "../modules/catalog/application/useCatalogCategoryScrollSpy";
import { useAppDesign } from "../design/useAppDesign";
import { useShellStore } from "../modules/shell/store/shellStore";

const m = useAppDesign().components.pages.home.mobile;
const { openSearch } = useCatalogSearch();
const { dockReady } = storeToRefs(useShellStore());

const {
    showProductDetailModal,
    openProductDetail,
    selectedCategoryId,
    mobileCardViewMode,
    menuSections,
    categoryTabs,
    selectedProduct,
    loading,
    catalogEmptyMessage,
} = useCatalogPageModel();

const categoryBarRef = ref(null);
const productsCompRef = ref(null);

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
    [menuSections, loading, dockReady],
    async () => {
        await nextTick();
        reconnect();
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

            <CatalogCategoriesBase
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

            <CatalogViewControlsMobile
                :class="m.viewControls"
                v-model:view-mode="mobileCardViewMode"
            />

            <!-- Лента после dock: mount карточек не блокирует intro/dock. -->
            <CatalogProductsBase
                v-if="dockReady"
                ref="productsCompRef"
                :sections="menuSections"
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
