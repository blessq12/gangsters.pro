import { computed, onBeforeUnmount, ref } from "vue";
import { quoteOrder } from "../../api/orders.js";
import { useApi } from "./useApi.js";

/**
 * @param {Record<string, unknown>|null|undefined} line
 */
function quoteLineKind(line) {
    return String(line?.payload?.kind ?? line?.line_type ?? "regular");
}

/**
 * Debounce quote + производные (gift/complements/totals).
 * @param {{
 *   buildBody: (options?: { includeGift?: boolean }) => Record<string, unknown>|null,
 *   canQuote?: () => boolean,
 *   onError?: (message: string) => void,
 * }} options
 */
export function useOrderQuote(options) {
    const quoteApi = useApi();
    const quote = ref(/** @type {Record<string, unknown>|null} */ (null));
    let quoteTimer = /** @type {ReturnType<typeof setTimeout>|null} */ (null);

    const quoteLines = computed(() => {
        const lines = quote.value?.cart?.lines;
        return Array.isArray(lines) ? lines : [];
    });

    const freeComplementLines = computed(() =>
        quoteLines.value.filter((line) => quoteLineKind(line) === "complement"),
    );

    const giftLines = computed(() =>
        quoteLines.value.filter((line) => quoteLineKind(line) === "gift"),
    );

    const giftCandidates = computed(() => {
        const benefits = quote.value?.benefits;
        if (!benefits || typeof benefits !== "object") {
            return [];
        }
        return Array.isArray(benefits.gift_candidates) ? benefits.gift_candidates : [];
    });

    const giftEligible = computed(() => Boolean(quote.value?.benefits?.gift_eligible));

    const complementEntitled = computed(
        () => Math.max(0, Number(quote.value?.benefits?.complement_entitled) || 0),
    );

    const complementOffers = computed(() => {
        const rows = quote.value?.benefits?.complements;
        if (!Array.isArray(rows)) {
            return [];
        }
        return rows
            .map((row) => ({
                product_id: Number(row.product_id ?? row.id) || 0,
                name: String(row.name ?? ""),
            }))
            .filter((row) => row.product_id > 0);
    });

    const totals = computed(() => {
        const source = quote.value?.totals || quote.value?.cart?.totals || {};
        return {
            items: Number(source.items_total_rubles ?? source.items_rubles ?? 0),
            delivery: Number(source.delivery_fee_rubles ?? 0),
            grand: Number(source.grand_total_rubles ?? 0),
            items_kopecks: Number(source.items_total ?? 0),
            delivery_kopecks: Number(source.delivery_fee ?? 0),
            grand_kopecks: Number(source.grand_total ?? 0),
        };
    });

    const quoteInZone = computed(() => {
        const raw = quote.value?.delivery?.in_zone;
        if (raw === true) {
            return true;
        }
        if (raw === false) {
            return false;
        }
        return null;
    });

    /**
     * @param {{ includeGift?: boolean }} [buildOptions]
     */
    async function refreshQuote(buildOptions = {}) {
        if (typeof options.canQuote === "function" && !options.canQuote()) {
            quote.value = null;
            return null;
        }
        const body = options.buildBody(buildOptions);
        if (!body) {
            quote.value = null;
            return null;
        }
        try {
            quote.value = await quoteApi.run(() => quoteOrder(body));
            return quote.value;
        } catch (err) {
            quote.value = null;
            const message = err instanceof Error ? err.message : "Не удалось рассчитать заказ";
            options.onError?.(message);
            throw err;
        }
    }

    function scheduleQuote(delayMs = 320) {
        if (quoteTimer) {
            clearTimeout(quoteTimer);
        }
        quoteTimer = setTimeout(() => {
            refreshQuote().catch(() => {
                /* toast уже в onError */
            });
        }, delayMs);
    }

    function clearQuote() {
        quote.value = null;
        if (quoteTimer) {
            clearTimeout(quoteTimer);
            quoteTimer = null;
        }
    }

    onBeforeUnmount(() => {
        if (quoteTimer) {
            clearTimeout(quoteTimer);
            quoteTimer = null;
        }
    });

    return {
        quoteApi,
        quote,
        freeComplementLines,
        giftLines,
        giftCandidates,
        giftEligible,
        complementEntitled,
        complementOffers,
        totals,
        quoteInZone,
        refreshQuote,
        scheduleQuote,
        clearQuote,
    };
}

/**
 * Quote → body updateOrder: сохраняем size_* (иначе UpdateAdminOrderUseCase::mapLines получит null).
 * @param {Record<string, unknown>[]} lines
 * @returns {Array<{
 *   product_id: number,
 *   name: string,
 *   unit_price_kopecks: number,
 *   quantity: number,
 *   line_type: string,
 *   size_code: string|null,
 *   size_label: string|null,
 * }>}
 */
export function mapQuoteLinesToUpdate(lines) {
    return lines
        .map((line) => {
            const kind = quoteLineKind(line);
            const payload =
                line?.payload && typeof line.payload === "object" ? line.payload : {};
            const sizeCodeRaw = String(line.size_code ?? payload.size_code ?? "").trim();
            const sizeLabelRaw = String(line.size_label ?? payload.size_label ?? "").trim();
            const unitKopecks = Number(line.unit_price_kopecks);
            const unitFromRubles = Number(line.unit_price_rubles);
            return {
                product_id: Number(line.product_id),
                name: String(line.product_name ?? line.name ?? ""),
                unit_price_kopecks: Number.isFinite(unitKopecks)
                    ? unitKopecks
                    : Number.isFinite(unitFromRubles)
                      ? Math.round(unitFromRubles * 100)
                      : 0,
                quantity: Math.max(1, Number(line.quantity) || 1),
                line_type: kind,
                size_code: sizeCodeRaw !== "" ? sizeCodeRaw : null,
                size_label: sizeLabelRaw !== "" ? sizeLabelRaw : null,
            };
        })
        .filter((line) => Number.isFinite(line.product_id) && line.product_id > 0);
}
