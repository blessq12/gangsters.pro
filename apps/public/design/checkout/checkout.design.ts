/**
 * Презентация чекаута: все шаги и общие паттерны полей/кнопок.
 */

import { dockDesign } from "../layout/dock.design";
import { secondarySurfaces, shellColorRoles, shellTypography } from "../layout/shell.design";
const nestedCard = secondarySurfaces.nestedCard;
const chromePillInactive = dockDesign.shared.chromePillInactive;

export const checkoutDesign = {
    shared: {
        stepKicker: `${shellTypography.body.checkoutKicker} ${shellColorRoles.muted}`,
        stepKickerAccent: `${shellTypography.body.checkoutKickerAccent} ${shellColorRoles.accent}`,
        /**
         * Единая шкала визарда (type / space / control).
         * Type: progress → total → waiter → overline → body → meta → tableCell
         * Space: header 1.5 · flow 4 · section 2 · field 1.5 · row 1.5
         * Control: primary h-11 · toggle h-10 · qty product h-8 · qty compact h-6
         */
        /** Колонка шага в scroll body; CTA уезжает в #footer через sheetNav. */
        flowBody: `flex min-h-full flex-1 flex-col gap-4 text-sm ${shellColorRoles.canvasFg}`,
        /** Контент шага (скролл — у DockPanelLayout body). */
        flowContent: "flex min-h-0 flex-1 flex-col gap-4",
        /** Вертикальный ритм смысловых блоков шага. */
        blockGap: "flex flex-col gap-4",
        /** CTA в #footer панели (вне overflow-y-auto); chrome у самой кнопки. */
        flowNav: "shrink-0",
        headingSm: `${shellTypography.body.checkoutHeadingSm} ${shellColorRoles.accent}`,
        /** Заголовки ключевых секций визарда — акцент, не muted. */
        headingCardMuted: "text-xs font-bold uppercase tracking-[0.12em] text-app-accent",
        /** Section overline внутри шага (КАК / КУДА / СОСТАВ…). */
        sectionOverline: "text-[11px] font-semibold uppercase tracking-[0.12em] text-app-muted",
        headingQuiet: "text-[11px] font-semibold uppercase tracking-[0.12em] text-app-muted",
        sectionQuiet: "space-y-2",
        spaceField: "mt-1.5",
        typeMeta: "text-xs leading-snug text-app-muted",
        typeTableCell: "text-xs leading-snug text-app-muted",
        subsectionKickerSm: `${shellTypography.body.checkoutSubsectionKicker} ${shellColorRoles.muted}`,
        subsectionKickerXs:
            "text-[11px] font-semibold uppercase tracking-[0.12em] text-app-muted",
        subsectionKickerXsSpaced:
            "pt-1.5 text-[11px] font-semibold uppercase tracking-[0.12em] text-app-muted",
        /** Primary input (phone / address) — h-11. */
        primaryField:
            "h-11 w-full rounded-none border border-app-accent/45 bg-white/[0.12] px-3 text-sm text-app-canvas-fg placeholder:text-app-muted focus:border-app-accent focus:outline-none focus:ring-1 focus:ring-app-accent/60",
        /** Trigger VueDatePicker (предзаказ). */
        scheduleTrigger:
            "flex h-11 w-full items-center gap-2 rounded-none border px-3 text-left text-sm font-medium transition-colors",
        scheduleTriggerIdle:
            "border-app-border-on-surface bg-white/[0.08] text-app-muted hover:border-app-accent/40 hover:text-app-canvas-fg",
        scheduleTriggerActive:
            "border-app-accent/55 bg-app-accent/15 text-app-canvas-fg",
        /** Secondary inputs (подъезд / этаж / кв) — h-10; textarea тоже через этот класс (min-h). */
        secondaryField:
            "min-h-10 w-full min-w-0 rounded-none border border-app-border-on-surface bg-white/[0.08] px-2.5 py-2 text-sm text-app-canvas-fg placeholder:text-app-muted focus:border-app-accent/50 focus:outline-none focus:ring-1 focus:ring-app-accent/40",
        fieldHintMuted: "mt-1 text-[11px] leading-snug text-app-muted",
        pillRound: "rounded-none px-3 py-1 transition",
        pillRoundText: "rounded-none px-3 py-1 text-xs transition",
        pillActive: "bg-app-accent text-white",
        pillInactive: "bg-black/5 text-app-canvas-fg hover:bg-black/8",
        introMuted: "text-sm text-app-muted",
        stepHint: "text-sm leading-snug text-app-muted",
        storyHeader: "space-y-1.5 border-b border-app-accent/25 pb-3",
        storyHeaderRow: "flex items-start justify-between gap-3",
        storyProgress: "text-xs font-bold uppercase tracking-[0.14em] text-app-accent",
        storyWaiterLine: "text-sm font-medium leading-snug text-app-canvas-fg sm:text-base",
        storyTotal: "shrink-0 text-base font-semibold tabular-nums leading-none text-app-accent",
        offerCard:
            "flex items-center gap-3 rounded-none border border-app-accent/20 bg-app-accent/8 px-3 py-2.5",
        offerCardQuiet:
            "flex min-h-[3rem] items-center gap-3 rounded-none border border-app-border-on-surface/60 bg-black/[0.03] px-2.5 py-2",
        offerCardCompact:
            "flex items-center justify-between gap-2 rounded-none border border-app-accent/30 bg-app-accent/10 px-3 py-3",
        offerCardDense:
            "flex items-center justify-between gap-2 rounded-none border border-app-border-on-surface/50 bg-black/[0.04] px-2 py-1.5",
        offerCardGrid: "grid grid-cols-1 gap-1.5 sm:grid-cols-2",
        /** Комплект на cart — табличные строки, не card-grid. */
        complementTable: "w-full divide-y divide-app-divider-on-canvas/70",
        complementRow: "flex min-h-[2rem] items-center gap-2 py-1.5 first:pt-0 last:pb-0",
        complementName: "min-w-0 flex-1 truncate text-xs font-medium text-app-muted",
        complementProgress:
            "mb-1.5 text-[11px] leading-snug text-app-muted",
        offerCardTitle: "truncate text-sm font-semibold text-app-canvas-fg",
        offerCardTitleDense: "truncate text-xs font-medium text-app-muted",
        offerCardMeta: "mt-0.5 text-xs text-app-muted",
        offerCardBody: "min-w-0 flex-1 space-y-1",
        offerCardTitleRow: "flex min-w-0 items-center gap-2",
        offerFreeBadge:
            "inline-flex shrink-0 items-center px-1 py-0.5 text-[9px] font-semibold uppercase tracking-[0.08em] text-emerald-300/90",
        offerPaidBadge:
            "inline-flex shrink-0 items-center px-1 py-0.5 text-[9px] font-medium tabular-nums tracking-wide text-app-muted",
        offerAddBtn:
            "inline-flex h-8 shrink-0 items-center justify-center rounded-none border border-app-accent/45 bg-app-accent/10 px-2.5 text-xs font-semibold text-app-accent transition hover:bg-app-accent/20",
        /** qty compact ≤ product qty (h-6). */
        qtyBarDense:
            "inline-flex h-6 items-center rounded-none border border-app-border-on-surface/60 bg-transparent px-0.5 text-xs text-app-canvas-fg",
        qtyBtnDense:
            "flex h-6 w-6 items-center justify-center rounded-none text-sm text-app-muted hover:text-app-canvas-fg disabled:opacity-40",
        qtyLabelDense: "min-w-[1.25rem] px-0.5 text-center text-xs font-semibold tabular-nums",
        offerPaidMeta: "text-xs font-medium text-app-muted",
        offerSectionHint: "text-sm leading-snug text-app-muted",
        teaserCard:
            "rounded-none border border-app-accent/30 bg-app-accent/10 px-3 py-2.5 text-sm leading-snug text-app-canvas-fg",
        teaserCardAccent: "font-medium text-app-accent",
        registerPitchCard:
            "space-y-3 rounded-none border border-app-accent/30 bg-app-accent/8 px-3.5 py-3.5",
        registerPitchEyebrow: "text-[11px] font-bold uppercase tracking-[0.14em] text-app-accent",
        registerPitchTitle: "text-base font-semibold leading-snug text-app-canvas-fg",
        registerPitchList: "space-y-1.5 text-sm leading-snug text-app-muted",
        registerPitchListItem: "flex gap-2",
        registerPitchListMark: "mt-0.5 shrink-0 text-app-accent",
        registerPitchBtn:
            "inline-flex w-full items-center justify-center rounded-none bg-app-accent px-4 py-3 text-sm font-bold text-white transition hover:bg-app-accent-hover",
        sectionInset: `${nestedCard} space-y-2 px-3 py-3`,
        /** Светлая панель формы адреса (курьер) — без тёмного glass-island. */
        sectionForm:
            "space-y-2 rounded-none border border-app-accent/25 bg-white/[0.07] px-3 py-3",
        fieldLabel: "text-xs font-medium text-app-muted",
        guestIsland: `${nestedCard} space-y-2 px-3 py-3`,
        grid2: "grid grid-cols-1 gap-3 md:grid-cols-2",
        grid3: "grid grid-cols-3 gap-2",
        grid4: "grid grid-cols-2 gap-2 sm:grid-cols-4",
        addressEmptyHint: `${nestedCard} border-dashed border-neutral-500/60 px-4 py-3 text-sm text-app-muted`,
        addressLi: `flex items-center gap-2 ${nestedCard} px-3 py-2`,
        labelAddress: "flex-1 cursor-pointer text-sm text-app-canvas-fg",
        addressTitle: "block font-medium text-app-canvas-fg",
        addressMeta: "block text-xs text-app-muted",
        borderSectionTop: "space-y-2 border-t border-app-divider-on-canvas pt-3",
        expandRowBtn:
            "flex h-10 w-full items-center justify-between rounded-none bg-black/5 px-3 text-sm font-medium text-app-canvas-fg hover:bg-black/8",
        expandRowChevronMuted: "text-xs text-app-muted",
        newAddressWrap: "space-y-2 pt-1",
        inputFieldCol2:
            "col-span-2 h-11 w-full rounded-none border border-app-border-on-surface bg-white/[0.1] px-3 text-sm text-app-canvas-fg placeholder:text-app-muted focus:border-app-accent focus:outline-none focus:ring-1 focus:ring-app-accent/60",
        inputFieldFull:
            "h-11 w-full rounded-none border border-app-border-on-surface bg-white/[0.1] px-3 text-sm text-app-canvas-fg placeholder:text-app-muted focus:border-app-accent focus:outline-none focus:ring-1 focus:ring-app-accent/60",
        inputFieldGridCell:
            "h-10 w-full min-w-0 rounded-none border border-app-border-on-surface bg-white/[0.1] px-2.5 text-sm text-app-canvas-fg placeholder:text-app-muted focus:border-app-accent focus:outline-none focus:ring-1 focus:ring-app-accent/60",
        textareaAddress:
            "w-full rounded-none border border-app-border-on-surface bg-white/[0.1] px-3 py-2.5 text-sm text-app-canvas-fg placeholder:text-app-muted focus:border-app-accent focus:outline-none focus:ring-1 focus:ring-app-accent/60",
        textareaFlow:
            "w-full rounded-none border border-app-border-on-surface bg-white/[0.1] px-3 py-2.5 text-sm text-app-canvas-fg placeholder:text-app-muted outline-none focus:border-app-accent",
        checkboxLabelRow: "flex items-center gap-2 text-xs leading-snug text-app-muted",
        saveSecondaryBtn:
            "inline-flex w-full items-center justify-center rounded-none bg-black/5 px-3 py-2 text-sm font-medium text-app-canvas-fg transition hover:bg-black/8 disabled:opacity-50",
        navFooterRow: "mt-2 flex items-center justify-between text-xs text-app-muted",
        linkUnderline:
            "text-sm underline-offset-2 hover:underline text-app-accent hover:text-app-accent",
        btnPrimarySm:
            "inline-flex items-center justify-center rounded-none bg-app-accent px-3 py-2 text-sm font-semibold text-white transition hover:bg-app-accent-hover",
        btnPrimarySmBusy:
            "inline-flex items-center justify-center rounded-none bg-app-accent px-3 py-2 text-sm font-semibold text-white transition hover:bg-app-accent-hover disabled:opacity-60",
        /** Единая primary-кнопка навигации визарда (nav footer, success). */
        btnPrimaryNav:
            "inline-flex items-center justify-center rounded-none bg-app-accent px-4 py-2.5 text-sm font-bold text-white transition hover:bg-app-accent-hover disabled:opacity-60",
        btnPrimaryNavBusy:
            "inline-flex items-center justify-center rounded-none bg-app-accent px-4 py-2.5 text-sm font-bold text-white transition hover:bg-app-accent-hover disabled:opacity-60",
        btnPrimaryMd:
            "inline-flex items-center justify-center rounded-none bg-app-accent px-4 py-2.5 text-sm font-bold text-white transition hover:bg-app-accent-hover",
        btnAuthSecondary:
            "inline-flex w-full items-center justify-center rounded-none border border-black/15 bg-black/5 px-4 py-2.5 text-sm font-medium text-app-canvas-fg transition hover:bg-black/8",
        btnSecondaryOutline:
            "inline-flex w-full items-center justify-center rounded-none border border-black/15 bg-black/5 px-4 py-2.5 text-sm font-medium text-app-canvas-fg transition hover:bg-black/8",
        btnSecondaryOutlineCompact:
            "w-full rounded-none border border-app-border-on-surface bg-black/5 px-3 py-2.5 text-center text-sm font-medium text-app-canvas-fg transition hover:bg-black/8",
        errorBanner:
            "rounded-none border border-red-500/40 bg-red-950/40 px-3 py-2.5 text-sm text-red-200",
        errorLine: "text-sm text-red-400",
        mutedNote: "text-sm text-app-muted",
        textBodyXs: "text-sm text-app-canvas-fg",
        textMutedLine: "text-sm text-app-muted",
        textSuccessLead: "text-base font-semibold text-app-canvas-fg",
        textSuccessBody: "text-sm text-app-muted",
        monoAccent: "font-mono text-app-accent",
        spacerAfterComment: "space-y-1",
    },

    cart: {
        emptyFill:
            "flex min-h-full flex-1 flex-col items-center justify-center gap-3 px-4 py-10 text-center",
        emptyFillIcon: "mdi mdi-cart-outline text-4xl leading-none text-app-muted/80",
        emptyFillText: "max-w-xs text-sm leading-relaxed text-app-muted",
        userList: "w-full space-y-2 text-sm text-app-canvas-fg",
        /** Product qty — h-8 (> complement h-6). */
        qtyBar:
            "inline-flex h-8 items-center justify-between rounded-none border border-app-accent/55 bg-neutral-950/88 px-1.5 text-sm text-app-canvas-fg",
        qtyBtn: "flex h-8 w-8 items-center justify-center rounded-none bg-neutral-950/88 text-base",
        qtyLabel: "min-w-[1.5rem] px-1.5 text-center font-bold tabular-nums",
        /** Компактный stepper персон на cart (не form-card). */
        personsCompactRow: "flex items-center justify-between gap-3 pt-1",
        personsCompactLabel: "text-xs font-medium text-app-muted",
        personsCompactBar:
            "inline-flex h-8 items-center rounded-none border border-app-border-on-surface bg-black/10 px-1 text-sm text-app-canvas-fg",
        personsCompactBtn:
            "flex h-8 w-8 items-center justify-center rounded-none text-base text-app-muted hover:text-app-canvas-fg disabled:opacity-40",
        personsCompactValue: "min-w-[1.75rem] px-1 text-center text-sm font-semibold tabular-nums",
        userLineItem:
            "flex min-h-[3.25rem] items-center justify-between gap-3 rounded-none bg-app-accent-soft-bg px-3 py-2",
        lineThumb: "h-11 w-11 shrink-0 overflow-hidden rounded-none bg-black/20",
        lineThumbImg: "h-full w-full object-cover",
        lineThumbPlaceholder:
            "flex h-full w-full items-center justify-center text-[10px] font-medium uppercase tracking-wide text-app-muted",
        lineTitle: "truncate text-sm font-semibold text-app-canvas-fg",
        lineSub: "mt-0.5 text-xs text-app-muted",
        lineActions: "flex items-center gap-2",
        removeLink:
            "shrink-0 text-xs font-medium text-app-muted transition-colors hover:text-red-400",
        sizeChangeLink:
            "shrink-0 text-xs font-medium text-app-accent transition-colors hover:text-app-accent-hover",
        sizeLabelChip: "mt-0.5 text-[11px] font-medium text-app-accent/90",
        sizePickerList: "space-y-2",
        sizePickerOption:
            "flex w-full items-center justify-between gap-3 border border-app-canvas-fg/20 bg-black/30 px-3 py-2.5 text-left transition-colors hover:border-app-accent/50",
        sizePickerOptionActive: "border-app-accent bg-app-accent/15 text-app-accent",
        sizePickerOptionLabel: "text-sm font-semibold text-app-canvas-fg",
        sizePickerOptionMeta: "text-xs tabular-nums text-app-muted",
        sizePickerApplyBtn:
            "inline-flex w-full items-center justify-center bg-app-accent px-4 py-3 text-sm font-bold text-black transition hover:bg-app-accent-hover disabled:opacity-40",
        systemList:
            "mt-2 rounded-none border border-app-accent/25 bg-app-accent/8 px-2.5 py-2 text-sm text-app-canvas-fg",
        systemLine: "mt-1 flex items-center justify-between gap-2 rounded-none px-1 py-0.5",
        systemLineName: "min-w-0 truncate text-app-canvas-fg",
        systemLineMeta: "shrink-0 text-app-muted",
        totalsCard:
            "mt-3 space-y-1.5 rounded-none border border-app-border-on-surface bg-app-glass-fill px-3 py-2.5 text-sm",
        totalsRow: "flex items-center justify-between",
        totalsLabelMuted: "text-app-muted",
        totalsLabelStrong: "font-semibold text-app-canvas-fg",
        totalsValue: "font-medium text-app-canvas-fg",
        totalsDivider: "flex items-center justify-between border-t border-app-accent/30 pt-2",
        grandTotal: "text-base font-bold text-app-accent",
        giftCard:
            "mt-3 rounded-none border border-app-accent/30 bg-app-accent/10 px-3 py-2.5 text-sm",
        giftRow: "flex items-center justify-between gap-2",
        giftTitle: "text-sm font-bold text-app-accent",
        giftSelectedHint: "mt-0.5 truncate text-xs text-app-muted",
        giftCta: `shrink-0 ${chromePillInactive} px-3 py-1.5 text-xs font-bold text-app-accent`,
        authActions: "mt-3 flex flex-col gap-2",
        authCtaBtn:
            "checkout-auth-cta relative inline-flex w-full items-center justify-center overflow-hidden rounded-none bg-app-accent px-4 py-3 text-sm font-bold text-white transition hover:bg-app-accent-hover",
        complementProgressCard: "text-[11px] leading-snug text-app-muted",
        zoneStatusIn:
            "rounded-none border border-emerald-500/30 bg-emerald-950/20 px-3 py-2 text-[11px] text-emerald-200",
        zoneStatusOut:
            "rounded-none border border-amber-500/30 bg-amber-950/20 px-3 py-2 text-[11px] text-amber-100",
        previewLoading:
            "rounded-none border border-app-border-on-surface bg-black/5 px-3 py-2 text-[11px] text-app-muted animate-pulse",
        loginLink:
            "text-center text-xs text-app-muted underline-offset-2 hover:text-app-accent hover:underline",
        giftModalList: "space-y-3",
        giftCandidateCard:
            "group relative flex w-full cursor-pointer overflow-hidden border bg-black/5 text-left shadow-[0_10px_32px_rgba(0,0,0,0.45)] transition hover:border-app-accent/50",
        giftCandidateCardSelected: "border-app-accent ring-1 ring-app-accent/60",
        giftCandidateCardIdle: "border-app-border-on-surface",
        drinkUpsellList: "space-y-2 text-xs sm:text-sm text-app-canvas-fg",
        drinkUpsellRow: "flex items-center gap-3 rounded-none bg-app-accent-soft-bg px-3 py-2",
        drinkUpsellThumb: "h-12 w-12 shrink-0 object-cover bg-black/20",
        drinkUpsellThumbPlaceholder:
            "flex h-12 w-12 shrink-0 items-center justify-center bg-black/20 text-[10px] text-app-muted",
        giftCandidateThumbCol: "relative w-28 shrink-0 overflow-hidden aspect-[4/3] sm:w-32",
        giftCandidateBody: "flex min-w-0 flex-1 flex-col justify-center gap-1.5 p-2.5 sm:p-3",
        giftCandidateTitle: "text-sm font-medium leading-snug text-app-canvas-fg",
        giftCandidateComposition: "text-[11px] leading-snug text-app-muted line-clamp-3",
        giftCandidateBadge:
            "absolute right-2 top-2 inline-flex items-center border border-app-accent/50 bg-app-accent/15 px-1.5 py-0.5 text-[10px] font-semibold uppercase tracking-wide text-app-accent",
        giftFooterRow: "flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between",
        giftFooterHint: "text-xs text-app-muted",
        giftApplyBtn:
            "relative flex min-h-14 flex-1 items-center justify-center overflow-hidden rounded-none bg-app-accent py-4 text-white transition hover:bg-app-accent-hover",
    },

    inlineOption: {
        group: "flex gap-2",
        groupVertical: "flex flex-col md:flex-row gap-2",
        btn: "inline-flex flex-1 items-center justify-center border px-3 py-2 text-xs font-semibold transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-app-accent/60",
        btnIdle:
            "border-app-border-on-surface bg-black/5 text-app-canvas-fg hover:border-app-accent/40 hover:bg-black/10",
        btnSelected: "border-app-accent bg-app-accent/15 text-app-accent ring-1 ring-app-accent/50",
    },

    /**
     * Segmented choice (оплата / получение / время).
     * Selected = accent fill + contrasting label; idle = muted ghost. h-10.
     */
    methodState: {
        shell: "flex h-10 flex-row overflow-hidden rounded-none border border-app-border-on-surface/80 bg-black/[0.03]",
        cell: "relative flex h-full flex-1 flex-row items-center justify-center gap-1 px-2 text-center transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-app-accent/50",
        cellIdle: "bg-transparent text-app-muted hover:bg-black/8 hover:text-app-canvas-fg",
        cellSelected: "bg-app-accent text-white",
        cellDivider: "border-r border-app-border-on-surface/60 last:border-r-0",
        icon: "shrink-0 text-sm leading-none",
        label: "text-[11px] font-semibold leading-none tracking-wide",
    },

    optionCard: {
        listStack: "flex flex-col gap-2",
        card: "group relative flex w-full cursor-pointer border text-left transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-app-accent/60",
        cardSelected: "border-app-accent bg-app-accent/10 ring-1 ring-app-accent/50 ",
        cardIdle:
            "border-app-border-on-surface bg-app-glass-fill hover:border-app-accent/40 hover:bg-black/5",
        inner: "flex w-full items-start gap-3 px-3 py-3 sm:px-4 sm:py-3.5",
        iconWrap: "flex h-10 w-10 shrink-0 items-center justify-center border text-lg transition",
        iconWrapIdle: "border-app-border-on-surface bg-black/10 text-app-canvas-fg",
        iconWrapSelected: "border-app-accent bg-app-accent/15 text-app-accent",
        body: "min-w-0 flex-1 space-y-0.5",
        title: "text-sm font-semibold leading-snug text-app-canvas-fg",
        hint: "text-[11px] leading-snug text-app-muted",
        badge: "absolute right-2.5 top-2.5 inline-flex items-center border border-app-accent/50 bg-app-accent/15 px-1.5 py-0.5 text-[10px] font-semibold uppercase tracking-wide text-app-accent",
        addressCard:
            "relative flex w-full cursor-pointer border text-left transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-app-accent/60",
        addressInner: "flex w-full flex-col gap-0.5 px-3 py-3",
        addressTitle: "text-base font-semibold text-app-canvas-fg",
        addressMeta: "text-sm leading-snug text-app-muted",
    },

    nav: {
        row: "flex w-full items-stretch gap-2",
        backBtn:
            "flex h-auto w-12 shrink-0 items-center justify-center rounded-none border border-app-accent/50 bg-neutral-950/88 text-app-canvas-fg transition hover:border-app-accent hover:text-app-accent",
        backIcon: "mdi mdi-arrow-left text-2xl leading-none",
        sheen: "checkout-wizard-cta-sheen pointer-events-none absolute inset-0 z-0",
        primaryContent: "relative z-10 flex w-full items-center justify-center gap-3 px-4",
        primaryLabel: "text-base font-bold leading-none",
        totalLabel: "text-base font-bold tabular-nums leading-none text-white/85",
        btnPrimary:
            "checkout-wizard-cta relative flex min-h-14 flex-1 items-center justify-center overflow-hidden rounded-none bg-app-accent py-4 text-white transition hover:bg-app-accent-hover",
        btnPrimaryBusy:
            "checkout-wizard-cta relative flex min-h-14 flex-1 items-center justify-center overflow-hidden rounded-none bg-app-accent py-4 text-white transition hover:bg-app-accent-hover disabled:opacity-60",
    },

    summaryRow: {
        /** Таблица: label | value | Изменить в одну линию. */
        row: "grid grid-cols-[5.5rem_minmax(0,1fr)_auto] items-center gap-x-2 gap-y-0 py-1.5 first:pt-0 last:pb-0",
        body: "contents",
        label: "text-[10px] font-semibold uppercase tracking-[0.08em] text-app-muted",
        value: "min-w-0 truncate text-sm leading-snug text-app-canvas-fg",
        editLink:
            "shrink-0 text-xs font-medium text-app-accent underline-offset-2 hover:underline",
    },

    promo: {
        wrap: "space-y-2",
        cartBody: "space-y-2",
    },

    payment: {
        optionList: "flex flex-col gap-2",
        cashExtra:
            "space-y-2 rounded-none border border-app-border-on-surface bg-black/5 px-3 py-3",
        cashExtraLabel: "text-sm font-medium text-app-canvas-fg",
        cashExtraHint: "text-xs text-app-muted",
    },

    delivery: {
        zonePanel: "rounded-none border px-3 py-2.5 text-sm leading-snug",
        zoneStatusIdle: "border-app-border-on-surface bg-black/5 text-app-muted",
        zoneStatusPending: "border-app-border-on-surface bg-black/5 text-app-muted animate-pulse",
        zoneStatusFree: "border-emerald-500/30 bg-emerald-950/20 text-emerald-200",
        zoneStatusRemote: "border-orange-500/35 bg-orange-950/25 text-orange-100",
        zoneStatusPaid: "border-sky-500/30 bg-sky-950/20 text-sky-100",
        zoneStatusUnavailable: "space-y-2 border-rose-500/35 bg-rose-950/25 text-rose-100",
        zoneUnavailableTitle: "text-sm font-bold text-rose-50",
        zoneUnavailableBody: "text-sm leading-snug text-rose-100/90",
        zoneUnavailableCta:
            "inline-flex w-full items-center justify-center rounded-none bg-rose-100 px-3 py-2 text-sm font-bold text-rose-950 transition hover:bg-white",
        zoneStatusUnknown: "border-amber-500/30 bg-amber-950/20 text-amber-100",
        emptyHero: `${nestedCard} space-y-3 border border-app-accent/25 bg-app-accent/8 px-4 py-4`,
        emptyTitle: `${shellTypography.body.checkoutHeadingSm} ${shellColorRoles.accent}`,
        emptyLead: "text-sm leading-snug text-app-muted",
        profileLink: "text-sm text-app-accent underline-offset-2 hover:underline",
        savePrimaryBtn:
            "inline-flex w-full items-center justify-center rounded-none bg-app-accent px-3 py-2.5 text-sm font-bold text-white transition hover:bg-app-accent-hover disabled:opacity-60",
        listSection: "space-y-2",
    },

    confirm: {
        stack: "space-y-4",
        summaryCard:
            "space-y-1 rounded-none border border-app-accent/25 bg-white/[0.07] px-3.5 py-2.5",
        summaryList: "divide-y divide-app-divider-on-canvas",
        /** Плотный рекап фактов без form-card. */
        reviewList: "divide-y divide-app-divider-on-canvas/80",
        reviewBlock: "space-y-1",
        submitAnchor: "space-y-3 border-t border-app-divider-on-canvas pt-3",
        benefitsCard:
            "space-y-2 rounded-none border border-app-accent/20 bg-app-accent/5 px-3 py-3 text-sm",
        benefitLine: "text-sm text-app-canvas-fg",
        benefitLineMuted: "text-sm text-app-muted",
        orderList: "divide-y divide-app-divider-on-canvas text-sm",
        orderLineRow: "flex items-center justify-between gap-3 py-1.5 first:pt-0 last:pb-0",
        orderLineTruncate: "min-w-0 truncate text-sm text-app-canvas-fg",
        orderLineMuted: "shrink-0 text-xs tabular-nums text-app-muted",
        orderLineComplement: "flex items-center justify-between gap-3 py-1 first:pt-0 last:pb-0",
        orderLineComplementName: "min-w-0 truncate text-xs text-app-muted",
        orderLineComplementMeta: "shrink-0 text-[11px] tabular-nums text-app-muted/80",
        systemLineAccent: "flex items-center justify-between gap-3 py-1.5 first:pt-0 last:pb-0",
        badgeTiny: "ml-1 text-[10px] font-medium text-app-muted",
        totalsCard:
            "space-y-1.5 rounded-none border border-app-accent/30 bg-white/[0.08] px-3 py-2.5 text-sm",
        totalsInset: "mt-1.5 space-y-1 border-t border-app-divider-on-canvas pt-1.5 text-sm",
        blockMuted:
            "space-y-1 rounded-none border border-app-border-on-surface/60 bg-transparent px-0 py-1",
        metaRow: "grid grid-cols-1 gap-3 md:grid-cols-2",
        giftCard: "rounded-none border border-app-accent/35 bg-app-accent/10 px-3.5 py-3 text-sm",
        giftCardPrompt: "checkout-gift-prompt",
        mutedInline: "ml-1 text-app-muted",
    },

    success: {
        orderTitle: "text-2xl font-bold tracking-tight text-app-accent",
        supportHint: "text-sm leading-relaxed text-app-muted",
        metaLine: "text-sm text-app-muted",
        summaryStack: "mt-4 space-y-3",
        totalRow:
            "flex items-center justify-between gap-2 border-t border-app-accent/30 pt-2 text-base font-bold text-app-canvas-fg",
        footerActions: "mt-4 flex justify-end",
    },
} as const;
