/**
 * Dock content panels (Cart / Profile / Favorites).
 * Shell: DockPanelLayout — header | body (scroll) | footer.
 * Background: canvas + pattern (`.dock-panel-shell`), как `.app-shell`.
 */

import { shellColorRoles, shellTypography } from "./shell.design";

const dockPanelCardSurface =
    "dock-panel-shell rounded-none border border-app-accent/30 bg-app-canvas ";

/** Phone: плотнее; sm+: прежние отступы. min-h-0 + h-full — цепочка для flex scroll body. */
const dockPanelShell = `relative flex h-full max-h-full min-h-0 w-full min-w-0 max-w-full flex-col gap-2 overflow-hidden ${dockPanelCardSurface} px-3 py-3 sm:gap-3 sm:px-6 sm:py-4 lg:px-8`;

/** Sticky CTA внутри body (один scroll у panel) — фон canvas, не просвечивает контент. */
const sheetStickyFooter =
    "sticky bottom-0 z-[1] shrink-0 space-y-2 border-t border-app-accent/15 bg-app-canvas pt-2";

export const dockPanelsDesign = {
    shared: {
        layout: {
            root: dockPanelShell,
            header: "relative z-[1] shrink-0 space-y-1 sm:space-y-2",
            headerRow: "flex min-w-0 items-start justify-between gap-2 sm:gap-3",
            title: `font-heading ${shellTypography.scale.heading.section} ${shellColorRoles.accent}`,
            description: `${shellTypography.body.secondaryDescription} ${shellColorRoles.muted}`,
            body: "relative z-[1] flex min-h-0 flex-1 flex-col touch-pan-y overflow-y-auto overscroll-contain bg-transparent text-xs text-app-canvas-fg sm:text-sm",
            footer: "relative z-[1] mt-0 shrink-0 border-t border-app-accent/15 bg-transparent pt-2 sm:mt-1 sm:pt-3",
            /** Cart checkout: chrome на flowNav; пустой portal не занимает место. */
            footerBare: "relative z-[1] shrink-0",
        },
        /** Колонка на всю высоту scrollport body (Empty fill / Form sheet / Hub). */
        fillColumn: "flex min-h-full flex-1 flex-col",
        fillMain: "flex min-h-0 flex-1 flex-col",
        /** Wizard host / step root до StepFrame. */
        wizardFill: "flex min-h-full flex-1 flex-col [&>*]:min-h-full [&>*]:flex-1",
        emptyFill:
            "flex min-h-full flex-1 flex-col items-center justify-center gap-3 px-4 py-10 text-center",
        emptyFillIcon: "text-4xl leading-none text-app-muted/80",
        emptyFillText: "max-w-xs text-sm leading-relaxed text-app-muted",
        sheetStickyFooter,
        typography: {
            metaLine: "text-[11px] text-app-muted",
            sectionLabelUppercase:
                "mb-2 text-xs font-medium uppercase tracking-wide text-app-muted",
        },
        minWidth0: "min-w-0",
        contentStack: "space-y-2 sm:space-y-3",
    },

    cart: {
        headerBadge:
            "flex h-8 shrink-0 items-center rounded-none bg-neutral-950/88 px-3 text-xs text-app-canvas-fg",
    },

    profile: {
        headerIdentity: "flex min-w-0 items-center gap-2",
        avatar: "flex h-10 w-10 shrink-0 items-center justify-center rounded-none border border-app-accent/40 bg-neutral-950/88 text-sm font-semibold text-app-accent ",
        nameLine: "text-xs font-semibold text-app-canvas-fg",
        /**
         * Segment control: гость (Вход|Регистрация) и ЛК — всегда full-width sheet.
         */
        segmentSelector: {
            shell: "flex w-full shrink-0 flex-row overflow-hidden rounded-none border border-app-accent/35 bg-black/10",
            shellGuest: "w-full",
            cell: "relative flex min-h-[2.5rem] flex-1 items-center justify-center px-2 py-2 text-xs font-semibold tracking-wide transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-app-accent/60 sm:px-3 sm:text-sm",
            cellIdle: "bg-transparent text-app-muted hover:bg-black/10 hover:text-app-canvas-fg",
            cellSelected: "bg-app-accent text-white",
            cellDivider: "border-r border-app-border-on-surface last:border-r-0",
        },
        headerLogout:
            "shrink-0 rounded-none border border-red-600 bg-red-500 px-2.5 py-1 text-[11px] font-semibold text-white transition hover:bg-red-600 hover:text-white",
    },

    favorites: {
        emptyFill:
            "flex min-h-full flex-1 flex-col items-center justify-center gap-3 px-4 py-10 text-center",
        emptyFillIcon: "mdi mdi-heart-outline text-4xl leading-none text-app-muted/80",
        emptyFillText: "max-w-xs text-sm leading-relaxed text-app-muted",
        ul: "w-full space-y-2 text-xs sm:text-sm text-app-canvas-fg",
        row: "flex w-full items-center justify-between gap-3 rounded-none bg-app-accent-soft-bg px-3 py-2",
        productName: "truncate font-medium text-app-canvas-fg",
        productPrice: "mt-0.5 text-[11px] text-app-muted",
        actionRow: "flex items-center gap-3",
        actionAddToCart:
            "shrink-0 text-[11px] text-app-accent transition-colors hover:text-app-accent",
        qtyBar: "inline-flex shrink-0 items-center justify-between rounded-none border border-app-accent/60 bg-neutral-950/88 px-1.5 py-0.5 text-[11px] text-app-canvas-fg",
        qtyBtn: "flex h-6 w-6 items-center justify-center rounded-none bg-neutral-950/88 text-[13px] leading-none",
        qtyLabel:
            "min-w-[2.25rem] px-1 text-center text-[11px] font-semibold tabular-nums transition-transform duration-300",
        qtyLabelPulse: "scale-125 text-app-accent",
        actionRemove: "shrink-0 text-[11px] text-app-muted transition-colors hover:text-red-400",
    },
} as const;
