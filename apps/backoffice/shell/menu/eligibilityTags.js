/** System tag codes — на товаре; совпадают с SystemTagCodes бэкенда. */
export const SYSTEM_ELIGIBILITY_CODES = Object.freeze([
    "roll",
    "hot",
    "complement_pool",
    "gift_pool",
    "accompanying_pool",
]);

/**
 * @param {string|null|undefined} code
 */
export function isSystemEligibilityCode(code) {
    return SYSTEM_ELIGIBILITY_CODES.includes(String(code || "").trim());
}
