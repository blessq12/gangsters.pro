/**
 * Order Status Strip над dock island (authed + active).
 * Номер слева / статус справа; progress fill L→R muted accent.
 */

export const orderStatusDesign = {
    wrap: "mb-2 w-full max-w-4xl shrink-0 md:max-w-md",
    surface:
        "pointer-events-auto relative flex min-h-10 w-full items-center overflow-hidden rounded-none border border-app-accent/70 bg-app-accent-soft-bg px-3.5 py-2.5 text-app-canvas-fg backdrop-blur transition-[border-color,box-shadow] duration-300",
    surfacePulse: "border-app-accent shadow-[0_0_0_1px_var(--app-accent)]",
    progress:
        "pointer-events-none absolute inset-y-0 left-0 z-0 bg-app-accent/25 transition-[width] duration-500 ease-out",
    content: "relative z-10 flex w-full min-w-0 items-center justify-between gap-3",
    number: "min-w-0 shrink truncate text-left text-sm font-bold tracking-wide text-app-accent",
    status: "min-w-0 truncate text-right text-sm font-semibold text-app-canvas-fg",
} as const;
