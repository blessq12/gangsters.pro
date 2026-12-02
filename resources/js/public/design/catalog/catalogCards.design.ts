/**
 * Карточки товара: десктоп, мобильная сетка, горизонтальная мобильная.
 */

import { shellColorRoles } from "../layout/shell.design";

const mediaFooterGradient =
    "pointer-events-none absolute inset-x-0 bottom-0 z-[2] h-[52%] bg-gradient-to-t from-black/80 via-black/40 to-transparent";
const mediaFooterStack =
    "absolute inset-x-0 bottom-0 z-10 flex flex-col gap-2 px-3 pb-3 pt-2 sm:inset-x-3 sm:pb-3";

const titleUnderPhotoBase = `font-heading font-normal leading-snug line-clamp-2 sm:line-clamp-3 drop-shadow-[0_1px_4px_rgba(0,0,0,0.9)] ${shellColorRoles.canvasFg}`;
/** Единый заголовок mobile grid + horizontal list. */
const catalogProductTitleMobile = `${titleUnderPhotoBase} text-[13px] sm:text-sm`;

export const catalogCardsDesign = {
    commerce: {
        root: {
            desktop:
                "flex w-full items-center justify-between gap-2",
            desktopCompact:
                "gap-1.5",
            mobileGrid:
                "flex w-full shrink-0 items-center gap-3",
            horizontal:
                "flex min-w-0 flex-1 flex-nowrap items-center gap-2",
        },
        priceChip: {
            desktop:
                "ml-auto inline-flex shrink-0 items-baseline gap-1.5 whitespace-nowrap bg-app-accent/15 px-2.5 py-1.5 sm:px-3",
            mobileGrid:
                "ml-auto inline-flex min-h-10 shrink-0 items-baseline gap-1.5 whitespace-nowrap bg-app-accent/15 px-3 py-1.5",
            horizontal:
                "ml-auto inline-flex h-9 shrink-0 items-baseline gap-1 whitespace-nowrap bg-app-accent/15 px-2.5 py-1.5",
        },
        oldPrice: {
            desktop:
                "whitespace-nowrap text-[11px] font-medium tabular-nums text-app-muted line-through sm:text-xs",
            mobileGrid:
                "whitespace-nowrap text-[10px] font-medium tabular-nums text-app-muted line-through",
            horizontal:
                "whitespace-nowrap text-[10px] font-medium tabular-nums text-app-muted line-through",
        },
        priceIdle: {
            desktop:
                "whitespace-nowrap text-sm font-semibold tabular-nums text-app-accent sm:text-base",
            mobileGrid:
                "whitespace-nowrap text-[12px] font-semibold tabular-nums text-app-accent",
            horizontal:
                "whitespace-nowrap text-[11px] font-semibold tabular-nums text-app-accent sm:text-xs",
        },
        priceInCart: {
            desktop:
                "whitespace-nowrap text-xs font-semibold tabular-nums text-app-muted sm:text-sm",
            mobileGrid:
                "whitespace-nowrap text-[12px] font-semibold tabular-nums text-app-muted",
            horizontal:
                "whitespace-nowrap text-[11px] font-semibold tabular-nums text-app-muted sm:text-xs",
        },
    },

    shared: {
        noPhotoText: "Нет фото",
        tagTone: {
            amber: "border-amber-400/50 bg-amber-500/20 text-amber-100",
            blue: "border-blue-400/50 bg-blue-500/20 text-blue-100",
            cyan: "border-cyan-400/50 bg-cyan-500/20 text-cyan-100",
            emerald: "border-emerald-400/50 bg-emerald-500/20 text-emerald-100",
            fuchsia: "border-fuchsia-400/50 bg-fuchsia-500/20 text-fuchsia-100",
            gray: "border-gray-400/50 bg-gray-500/20 text-app-canvas-fg",
            green: "border-green-400/50 bg-green-500/20 text-green-100",
            indigo: "border-indigo-400/50 bg-indigo-500/20 text-indigo-100",
            lime: "border-lime-400/50 bg-lime-500/20 text-lime-100",
            orange: "border-orange-400/50 bg-orange-500/20 text-orange-100",
            pink: "border-pink-400/50 bg-pink-500/20 text-pink-100",
            purple: "border-purple-400/50 bg-purple-500/20 text-purple-100",
            red: "border-red-400/50 bg-red-500/20 text-red-100",
            rose: "border-rose-400/50 bg-rose-500/20 text-rose-100",
            sky: "border-sky-400/50 bg-sky-500/20 text-sky-100",
            slate: "border-slate-400/50 bg-slate-500/20 text-app-canvas-fg",
            stone: "border-stone-400/50 bg-stone-500/20 text-app-canvas-fg",
            teal: "border-teal-400/50 bg-teal-500/20 text-teal-100",
            violet: "border-violet-400/50 bg-violet-500/20 text-violet-100",
            yellow: "border-yellow-400/50 bg-yellow-500/20 text-yellow-100",
            zinc: "border-zinc-400/50 bg-zinc-500/20 text-app-canvas-fg",
            default:
                "border-app-accent/60 bg-app-accent/20 text-app-accent",
        },
        setBadge:
            "inline-flex w-fit items-center border border-violet-400/50 bg-violet-500/20 px-2 py-0.5 text-[10px] font-semibold uppercase tracking-wide text-violet-100 backdrop-blur sm:text-[11px]",
        setCountPill:
            "inline-flex w-fit items-center bg-black/55 px-2 py-1 text-[10px] font-medium text-app-canvas-fg backdrop-blur sm:px-2.5 sm:text-[11px]",
    },

    desktop: {
        article:
            "relative z-[1] group flex h-full flex-col overflow-hidden bg-app-glass-fill shadow-[0_18px_45px_rgba(0,0,0,0.85)] transition duration-300 hover:-translate-y-1 hover:bg-app-accent-soft-bg",
        mediaWrap:
            "relative w-full overflow-hidden aspect-[4/3] sm:aspect-[5/4] lg:h-full lg:aspect-auto",
        img: "absolute inset-0 h-full w-full object-cover transition-transform duration-500 ease-out group-hover:scale-105",
        placeholder:
            "absolute inset-0 flex items-center justify-center bg-neutral-950/50 text-xs text-app-muted",
        gradient: "pointer-events-none absolute inset-0 hidden",
        badgesCol:
            "pointer-events-none absolute left-2.5 top-2.5 z-20 flex max-w-[70%] flex-col gap-1 sm:left-3 sm:top-3",
        weightPill:
            "inline-flex w-fit items-center bg-black/70 px-2 py-1 text-[10px] font-semibold tabular-nums text-app-canvas-fg backdrop-blur sm:px-2.5 sm:text-[11px]",
        tagsRow: "flex flex-wrap gap-1",
        tagPill:
            "inline-flex items-center px-2 py-0.5 text-[10px] font-medium backdrop-blur",
        imageHit:
            "absolute inset-0 z-[1] cursor-pointer",
        cartAddIconBtn:
            "inline-flex h-9 w-9 shrink-0 items-center justify-center bg-app-accent text-black transition hover:scale-[1.03] sm:h-8 sm:w-8",
        cartAddIcon: "mdi mdi-cart-outline text-lg",
        mediaFooterGradient,
        mediaFooterStack,
        titleRow: "flex items-start gap-2",
        titleText: "min-w-0 flex-1",
        titleUnderPhoto: `${titleUnderPhotoBase} text-sm sm:text-base`,
        favBtn:
            "shrink-0 flex h-9 w-9 items-center justify-center border border-transparent bg-black/45 text-[15px] text-app-canvas-fg backdrop-blur transition-colors hover:border-app-accent hover:text-app-accent sm:h-8 sm:w-8",
        favBtnActive: "border-app-accent text-app-accent",
        addBtn:
            "inline-flex min-h-10 flex-1 items-center justify-center bg-app-accent px-3 py-2 text-xs font-semibold text-black transition-transform hover:scale-[1.02] sm:min-h-0 sm:py-1.5 sm:text-sm",
        qtyBar:
            "inline-flex min-h-10 flex-1 items-center justify-between border border-app-accent/60 bg-black/45 px-2 py-1 text-xs text-app-canvas-fg backdrop-blur",
        qtyBtn:
            "flex h-8 w-8 items-center justify-center bg-transparent text-[16px] sm:h-6 sm:w-6 sm:text-[14px]",
        qtyLabel:
            "px-1 text-xs sm:text-sm font-semibold",
    },

    mobileGrid: {
        article:
            "relative z-[1] group flex h-full flex-col overflow-hidden bg-app-glass-fill shadow-[0_18px_45px_rgba(0,0,0,0.85)] transition duration-300 hover:-translate-y-1 hover:bg-app-accent-soft-bg",
        srOnlyAria: "sr-only",
        mediaWrap:
            "relative w-full overflow-hidden aspect-[4/3] lg:h-full lg:aspect-auto",
        img: "absolute inset-0 h-full w-full object-cover transition-transform duration-500 ease-out group-hover:scale-105",
        placeholder:
            "absolute inset-0 flex items-center justify-center bg-neutral-950/50 text-xs text-app-muted",
        gradient: "pointer-events-none absolute inset-0 hidden",
        imageHit:
            "absolute inset-0 z-[1] cursor-pointer",
        badgesCol:
            "pointer-events-none absolute left-3 top-3 z-20 flex max-w-[70%] flex-col gap-1",
        weightPill:
            "inline-flex items-center bg-black/70 px-2.5 py-1 text-[10px] font-semibold tabular-nums text-app-canvas-fg backdrop-blur",
        tagsRow: "flex flex-wrap gap-1",
        tagPill:
            "inline-flex items-center px-2 py-0.5 text-[10px] font-medium backdrop-blur",
        favFab:
            "absolute right-3 top-3 z-10 flex h-10 w-10 items-center justify-center border border-transparent bg-black/45 text-app-canvas-fg backdrop-blur transition-[transform,box-shadow,border-color,color] duration-300 ease-out hover:border-app-accent/60 hover:text-app-accent",
        favFabActive: "border-app-accent/60 text-app-accent",
        favFabIcon:
            "mdi text-xl transition-transform duration-500 ease-[cubic-bezier(0.22,1,0.36,1)]",
        feedbackRing:
            "pc-feedback-ring pointer-events-none absolute inset-0 ring-2 ring-app-accent/45",
        mediaFooterGradient,
        mediaFooterStack,
        titleUnderPhoto: catalogProductTitleMobile,
        cartAddText:
            "relative inline-flex min-h-11 items-center justify-center gap-1.5 bg-app-accent px-3 py-2 text-xs font-semibold text-black transition-transform duration-500 ease-[cubic-bezier(0.22,1,0.36,1)] sm:text-[13px]",
        cartAddIcon:
            "mdi mdi-cart-outline text-lg transition-transform duration-500 ease-[cubic-bezier(0.22,1,0.36,1)]",
        feedbackCartRing:
            "pc-feedback-ring pc-feedback-ring--cart pointer-events-none absolute -inset-1 ring-2 ring-app-accent/55",
        qtyCluster:
            "flex h-10 items-center gap-0.5 border border-app-accent/50 bg-black/45 px-0.5 backdrop-blur transition-transform duration-500 ease-[cubic-bezier(0.22,1,0.36,1)]",
        qtyMiniBtn:
            "flex h-9 w-9 shrink-0 items-center justify-center bg-transparent text-base font-semibold leading-none text-app-canvas-fg transition-colors hover:bg-black/20",
        qtyNum:
            "min-w-[1.5rem] px-0.5 text-center text-[12px] font-semibold tabular-nums text-app-accent",
    },

    horizontalMobile: {
        article:
            "relative z-[1] group flex overflow-hidden bg-app-glass-fill shadow-[0_10px_32px_rgba(0,0,0,0.7)]",
        thumbCol:
            "relative w-28 min-h-[7.5rem] shrink-0 cursor-pointer overflow-hidden self-stretch sm:w-32 sm:min-h-[8.5rem]",
        thumbImg:
            "absolute inset-0 h-full w-full object-cover transition-transform duration-500 group-hover:scale-105",
        thumbPlaceholder:
            "flex h-full w-full items-center justify-center bg-neutral-950/50 text-xs text-app-muted",
        thumbGradient: "pointer-events-none absolute inset-0 hidden",
        body: "flex min-w-0 flex-1 flex-col justify-center gap-1.5 p-2.5 sm:p-3",
        titleRow: "flex min-w-0 items-baseline gap-2",
        title: `min-w-0 flex-1 ${catalogProductTitleMobile}`,
        weightInline:
            "shrink-0 text-[11px] font-semibold tabular-nums text-app-canvas-fg/85",
        setBadgeInline:
            "shrink-0 inline-flex w-fit items-center border px-1.5 py-0.5 text-[10px] font-semibold uppercase tracking-wide backdrop-blur",
        primaryTagInline: "self-start",
        actionsBar:
            "flex w-full min-w-0 shrink-0 flex-nowrap items-center gap-2",
        favBtn:
            "flex h-9 w-9 shrink-0 items-center justify-center border border-transparent bg-black/45 text-app-canvas-fg backdrop-blur transition hover:border-app-accent/60 hover:text-app-accent",
        favBtnActive: "border-app-accent/60 text-app-accent",
        favIcon: "mdi text-lg",
        cartAddIconBtn:
            "relative inline-flex h-9 w-9 items-center justify-center bg-app-accent text-black transition hover:scale-[1.03]",
        cartAddIcon: "mdi mdi-cart-outline text-lg",
        qtyCluster:
            "flex h-9 shrink-0 items-center gap-0.5 border border-app-accent/50 bg-black/45 px-0.5 backdrop-blur",
        qtyMiniBtn:
            "flex h-8 w-8 shrink-0 items-center justify-center text-sm font-semibold text-app-canvas-fg transition-colors hover:bg-black/20",
        qtyNum:
            "min-w-[1.25rem] px-0.5 text-center text-[11px] font-semibold tabular-nums text-app-accent",
    },
} as const;

export type CatalogCardsDesign = typeof catalogCardsDesign;
