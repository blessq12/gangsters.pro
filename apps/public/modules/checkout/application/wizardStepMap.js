/**
 * Маппинг suggested_step с сервера → id шага public wizard.
 * Вынесен из wizard.js, чтобы checkout/store не тянул dynamic import() шагов
 * (fulfillment/datepicker) в critical path layout через GiftSelectionModal.
 */

/** @param {unknown} serverStep */
export function mapServerWizardStep(serverStep) {
    if (serverStep == null || serverStep === "") {
        return null;
    }
    if (serverStep === "guest") {
        return "fulfillment";
    }
    if (["upsell", "fulfillment", "confirm"].includes(serverStep)) {
        return serverStep;
    }
    const aliases = {
        delivery: "fulfillment",
        payment: "fulfillment",
        drinks: "upsell",
    };
    return aliases[serverStep] ?? null;
}
