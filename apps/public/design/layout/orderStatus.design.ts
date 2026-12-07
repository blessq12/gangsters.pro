/**
 * Order Status Strip над dock island (только authed + active).
 */

const stripSurface =
    "pointer-events-auto w-full max-w-4xl rounded-none border border-app-accent/40 bg-app-canvas/95 text-app-canvas-fg shadow-[0_-8px_28px_rgba(0,0,0,0.35)] backdrop-blur md:max-w-md";

export const orderStatusDesign = {
    wrap: "mb-2 w-full max-w-4xl shrink-0 px-0 md:max-w-md",
    surface: stripSurface,
    surfacePulse: "ring-1 ring-app-accent/70",
    collapsedBtn:
        "flex w-full items-center justify-between gap-3 px-3 py-2.5 text-left transition hover:bg-black/10",
    collapsedMain: "min-w-0 flex-1",
    number: "truncate text-xs font-bold tracking-wide text-app-accent",
    step: "mt-0.5 truncate text-sm font-semibold text-app-canvas-fg",
    hint: "mt-0.5 truncate text-[11px] text-app-muted",
    chevron: "mdi shrink-0 text-xl leading-none text-app-muted",
    expanded: "border-t border-app-accent/20 px-3 pb-3 pt-2",
    track: "flex items-stretch gap-1",
    trackStep: "flex min-w-0 flex-1 flex-col items-center gap-1",
    trackDot:
        "flex h-2.5 w-2.5 shrink-0 items-center justify-center rounded-none border border-app-border-on-surface bg-black/20",
    trackDotDone: "border-app-accent bg-app-accent",
    trackDotCurrent: "border-app-accent bg-app-accent ring-2 ring-app-accent/35",
    trackLabel: "w-full truncate text-center text-[9px] font-medium uppercase tracking-wide text-app-muted",
    trackLabelActive: "text-app-accent",
    expandedMeta: "mt-2 flex flex-wrap items-center gap-x-2 gap-y-0.5 text-[11px] text-app-muted",
    terminal: "px-3 py-2.5 text-sm font-semibold text-app-canvas-fg",
    terminalAccent: "text-app-accent",
} as const;
