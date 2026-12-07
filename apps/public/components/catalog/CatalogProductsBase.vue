<script setup>
import { computed, ref } from "vue";
import { useAppDesign } from "../../design/useAppDesign";

const props = defineProps({
    sections: {
        type: Array,
        default: () => [],
    },
    loading: {
        type: Boolean,
        default: false,
    },
    emptyMessage: {
        type: String,
        default: "Тут пока тихо. Выберите другую категорию.",
    },
    variant: {
        type: String,
        default: "mobile", // mobile | desktop
    },
    cardsPerRow: {
        type: Number,
        default: 1,
    },
    mobileCardViewMode: {
        type: String,
        default: "grid", // grid | horizontal
    },
});

const emit = defineEmits(["productImageClick"]);

const dp = useAppDesign().components.catalog.products;

const loadingCopy = computed(() => dp.loadingText);
const emptyCopy = computed(() => props.emptyMessage || dp.emptyText);

const containerRef = ref(null);
const isHorizontalMobileMode = computed(
    () => props.variant === "mobile" && props.mobileCardViewMode === "horizontal",
);
const gridClass = computed(() => {
    if (props.variant === "desktop") {
        return props.cardsPerRow === 3 ? "catalog-grid--desktop-3" : "catalog-grid--desktop-4";
    }
    return "catalog-grid--mobile-1";
});
const isDesktopCardCompact = computed(() => props.variant === "desktop" && props.cardsPerRow === 4);

defineExpose({
    sectionsRoot: containerRef,
});
</script>

<template>
    <div :class="dp.root">
        <div v-if="loading" :class="dp.loading">
            {{ loadingCopy }}
        </div>

        <div v-else-if="!sections.length" :class="dp.empty">
            {{ emptyCopy }}
        </div>

        <div v-else ref="containerRef" :class="dp.sectionsStack" data-catalog-products-root>
            <section
                v-for="section in sections"
                :key="section.id ?? section.name"
                class="catalog-section"
                :data-catalog-category-section="section.id ?? ''"
            >
                <h3 :class="dp.sectionTitle">
                    {{ section.name }}
                </h3>

                <div class="catalog-grid" :class="gridClass">
                    <div
                        v-for="product in section.products"
                        :key="product.id || product.sku"
                        class="catalog-item"
                    >
                        <ProductCardHorizontalMobile
                            v-if="isHorizontalMobileMode"
                            :product="product"
                            @image-click="emit('productImageClick', $event)"
                        />
                        <ProductCard
                            v-else-if="variant === 'desktop'"
                            :product="product"
                            :compact="isDesktopCardCompact"
                            @image-click="emit('productImageClick', $event)"
                        />
                        <ProductCardMobile
                            v-else
                            :product="product"
                            @image-click="emit('productImageClick', $event)"
                        />
                    </div>
                </div>
            </section>
        </div>
    </div>
</template>

<style scoped>
.catalog-grid {
    display: grid;
    gap: 1rem;
}

.catalog-grid--mobile-1 {
    grid-template-columns: repeat(1, minmax(0, 1fr));
}

.catalog-grid--desktop-3 {
    grid-template-columns: repeat(3, minmax(0, 1fr));
    grid-auto-rows: minmax(260px, auto);
    gap: 1.25rem;
}

.catalog-grid--desktop-4 {
    grid-template-columns: repeat(4, minmax(0, 1fr));
    grid-auto-rows: minmax(260px, auto);
    gap: 1.25rem;
}

.catalog-item {
    height: 100%;
}

/* Секции вне viewport: меньше paint/layout cost; DOM и scroll-spy атрибуты остаются. */
.catalog-section {
    content-visibility: auto;
    contain-intrinsic-size: auto 28rem;
}
</style>
