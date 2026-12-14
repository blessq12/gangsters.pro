/**
 * Каталог: оболочки категорий, контролов сетки, списков товаров.
 * Карточки и модалка: {@link catalogCards.design}, {@link catalogModal.design}.
 */

import { dockDesign } from "../layout/dock.design";
import { catalogCardsDesign } from "./catalogCards.design";
import { catalogModalDesign } from "./catalogModal.design";
import { catalogSearchDesign } from "./catalogSearch.design";

const { chromePillInactive } = dockDesign.shared;
const categoryPillBase = "whitespace-nowrap rounded-none border transition-colors backdrop-blur";
/** Активная категория: красный фон, белый текст — сильный акцент. */
const categoryPillActive = "border-app-accent bg-app-accent font-semibold text-white";

export const catalogDesign = {
    /** CatalogCategoriesBase: остров категорий + filter tags (desktop/mobile через variant). */
    categories: {
        outer: "relative mb-5 w-full min-w-0 max-w-full",
        island: "min-w-0 max-w-full rounded-none border border-app-accent/40 bg-app-canvas backdrop-blur",
        /** Fixed-копия при pinOnScroll (геометрия — inline style). */
        islandFixed: "pointer-events-auto fixed z-20 shadow-lg shadow-black/40",
        islandScrollDimTransition: "transition-opacity duration-300 ease-out",
        islandScrollDimmed: "opacity-40",
        islandPaddingMobile: "px-2 py-1.5 sm:px-3 sm:py-2",
        islandPaddingDesktop: "px-2.5 py-1.5 lg:px-6 lg:py-2",
        barInner: "flex min-w-0 items-center gap-1.5",
        rowMobile: "cats-scroll flex min-w-0 flex-1 items-center gap-1.5 overflow-x-auto py-0.5",
        rowDesktop: "flex min-w-0 flex-1 flex-wrap items-center gap-1.5 pb-0.5",
        rowSep: "mx-0.5 h-4 w-px shrink-0 bg-app-accent/35",
        pillBase: categoryPillBase,
        pillSizingMobile: "px-3 py-1 text-xs",
        pillSizingDesktop: "px-3.5 py-1 text-sm",
        pillActiveMobile: categoryPillActive,
        pillActiveDesktop: categoryPillActive,
        pillInactive: chromePillInactive,
        pillTagBase: "border-dashed font-medium",
        pillTagInactive:
            "border-app-accent/35 bg-black/10 text-app-canvas-fg/80 hover:border-app-accent/60",
        pillTagActive: categoryPillActive,
    },

    /** CatalogViewControls * */
    viewControls: {
        desktop: {
            wrapper: "inline-flex items-center gap-2 bg-app-glass-fill p-1 backdrop-blur",
            label: "px-2 text-xs font-medium text-app-muted",
            btn: "px-3 py-1.5 text-xs font-semibold transition",
            btnActive: "bg-app-accent text-white",
            btnInactive: "text-app-muted hover:bg-black/8 hover:text-app-canvas-fg",
        },
        mobile: {
            wrapper: "inline-flex w-full items-center bg-app-glass-fill p-1 backdrop-blur",
            btn: "flex-1 px-3 py-2 text-xs font-semibold transition",
            btnActive: "bg-app-accent text-white",
            btnInactive: "text-app-muted hover:bg-black/8 hover:text-app-canvas-fg",
        },
    },

    /** CatalogProductsBase: секции и сообщения. */
    products: {
        root: "space-y-4",
        loading: "text-sm text-app-muted",
        empty: "text-sm text-app-muted",
        loadingText: "Загружаем вкусняшки…",
        emptyText: "Тут пока тихо. Выберите другую категорию.",
        sectionsStack: "space-y-7",
        sectionTitle:
            "mb-4 text-xl font-bold uppercase tracking-wider text-app-accent sm:text-2xl sm:mb-5",
        /** Скелетон до hasLoaded — perceived wait без decode img. */
        skeletonStack: "space-y-7",
        skeletonSectionTitle: "mb-4 h-6 w-40 animate-pulse rounded bg-black/10",
        skeletonGridMobile: "grid grid-cols-1 gap-4",
        skeletonGridDesktop: "grid grid-cols-3 gap-5 lg:grid-cols-4",
        skeletonCard: "overflow-hidden rounded-none border border-black/5 bg-app-glass-fill/40",
        skeletonCardMedia: "aspect-[4/3] w-full animate-pulse bg-black/10",
        skeletonCardBody: "space-y-2 p-3",
        skeletonCardLine: "h-3 animate-pulse rounded bg-black/10",
        skeletonCardLineShort: "h-3 w-2/3 animate-pulse rounded bg-black/10",
        categorySkeletonRow:
            "flex min-w-0 gap-2 overflow-hidden py-1 [-ms-overflow-style:none] [scrollbar-width:none]",
        categorySkeletonPill: "h-7 w-20 shrink-0 animate-pulse rounded-full bg-black/10",
        nameFilterRow: "mb-3",
        nameFilterInput:
            "w-full border border-app-accent/35 bg-app-canvas/80 px-3 py-2 text-sm text-app-canvas-fg placeholder:text-app-muted outline-none transition focus:border-app-accent",
    },

    cards: catalogCardsDesign,
    modal: catalogModalDesign,
    search: catalogSearchDesign,
} as const;
