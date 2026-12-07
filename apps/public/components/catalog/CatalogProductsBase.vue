<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from "vue";
import gsap from "gsap";
import { useAppDesign } from "../../design/useAppDesign";
import { playCatalogItemsEnter } from "../../animations/animationManager";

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

/** Сигнатура секций без deep-watch всего дерева products. */
const sectionsSignature = computed(() =>
    (props.sections || [])
        .map((section) => `${section?.id ?? section?.name ?? ""}:${section?.products?.length ?? 0}`)
        .join("|"),
);

defineExpose({
    sectionsRoot: containerRef,
});

/** @type {IntersectionObserver|null} */
let enterObserver = null;

function catalogItemsInContainer(container) {
    if (!container?.isConnected) return [];
    return Array.from(container.querySelectorAll(".catalog-item"));
}

function teardownEnterObserver() {
    enterObserver?.disconnect();
    enterObserver = null;
}

/**
 * GSAP enter только для in-view (и чуть ниже fold) — не по всему каталогу.
 */
function bindInViewEnter(container) {
    teardownEnterObserver();
    if (!container?.isConnected || typeof IntersectionObserver === "undefined") {
        return;
    }

    const pending = [];
    /** @type {ReturnType<typeof setTimeout>|null} */
    let flushTimer = null;

    function flushPending() {
        flushTimer = null;
        if (!pending.length) {
            return;
        }
        const batch = pending.splice(0, pending.length);
        playCatalogItemsEnter(container, { onlyItems: batch });
    }

    function queueEnter(el) {
        if (!(el instanceof HTMLElement) || el.dataset.catalogEnterDone === "1") {
            return;
        }
        el.dataset.catalogEnterDone = "1";
        pending.push(el);
        if (flushTimer != null) {
            return;
        }
        flushTimer = window.setTimeout(flushPending, 32);
    }

    enterObserver = new IntersectionObserver(
        (entries) => {
            for (const entry of entries) {
                if (!entry.isIntersecting) {
                    continue;
                }
                const el = entry.target;
                enterObserver?.unobserve(el);
                queueEnter(el);
            }
        },
        {
            root: null,
            rootMargin: "120px 0px",
            threshold: 0.01,
        },
    );

    for (const el of catalogItemsInContainer(container)) {
        if (el.dataset.catalogEnterDone === "1") {
            continue;
        }
        enterObserver.observe(el);
    }
}

const scheduleInViewEnter = async () => {
    if (props.loading) {
        return;
    }
    await nextTick();
    const container = containerRef.value;
    if (!container?.isConnected) {
        return;
    }
    if (!catalogItemsInContainer(container).length) {
        return;
    }
    bindInViewEnter(container);
};

onMounted(() => {
    scheduleInViewEnter();
});

onBeforeUnmount(() => {
    teardownEnterObserver();
    const container = containerRef.value;
    if (!container) {
        return;
    }
    gsap.killTweensOf(catalogItemsInContainer(container));
});

watch(sectionsSignature, () => {
    scheduleInViewEnter();
});

watch(
    () => props.loading,
    (loading) => {
        if (!loading) {
            scheduleInViewEnter();
        }
    },
);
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
