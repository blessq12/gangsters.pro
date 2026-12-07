<script setup>
import { computed, ref } from "vue";
import { useAppDesign } from "../../design/useAppDesign";

const props = defineProps({
    products: {
        type: Array,
        default: () => [],
    },
    loading: {
        type: Boolean,
        default: false,
    },
    variant: {
        type: String,
        default: "mobile",
    },
    cardsPerRow: {
        type: Number,
        default: 4,
    },
    mobileCardViewMode: {
        type: String,
        default: "grid",
    },
});

const emit = defineEmits(["productImageClick"]);

const dp = useAppDesign().components.catalog.products;

const loadingCopy = computed(() => dp.loadingText);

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
</script>

<template>
    <div :class="dp.root">
        <div v-if="loading" :class="dp.loading">
            {{ loadingCopy }}
        </div>

        <div v-else ref="containerRef" class="catalog-grid" :class="gridClass">
            <div
                v-for="product in products"
                :key="`${product.kind || 'product'}:${product.id}`"
                class="catalog-item"
            >
                <template v-if="variant === 'desktop'">
                    <ProductCard
                        :product="product"
                        :compact="isDesktopCardCompact"
                        @image-click="emit('productImageClick', $event)"
                    />
                </template>
                <template v-else>
                    <ProductCardHorizontalMobile
                        v-if="isHorizontalMobileMode"
                        :product="product"
                        @image-click="emit('productImageClick', $event)"
                    />
                    <ProductCardMobile
                        v-else
                        :product="product"
                        @image-click="emit('productImageClick', $event)"
                    />
                </template>
            </div>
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
</style>
