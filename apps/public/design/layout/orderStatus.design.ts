/**
 * Тонкий Order Status Strip над dock island (authed + active).
 * Одна строка: номер · статус. Без accordion / track.
 */

export const orderStatusDesign = {
    wrap: "mb-2 w-full max-w-4xl shrink-0 md:max-w-md",
    surface:
        "pointer-events-auto flex w-full items-center gap-2 rounded-none border border-app-accent/35 bg-app-canvas/95 px-3 py-2 text-app-canvas-fg backdrop-blur transition",
    surfacePulse: "border-app-accent/70",
    line: "min-w-0 flex-1 truncate text-left text-xs leading-snug sm:text-sm",
    number: "font-bold tracking-wide text-app-accent",
    sep: "text-app-muted",
    status: "font-medium text-app-canvas-fg",
} as const;
