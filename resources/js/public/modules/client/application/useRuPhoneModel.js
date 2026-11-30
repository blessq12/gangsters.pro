import { Mask } from "maska";
import { reactive, watch } from "vue";
import {
    formatRuPhoneCanonical,
    normalizeRuPhoneDigits,
    RU_PHONE_MASKA_PATTERN,
} from "../../../platform/ruPhone";

const ruMask = new Mask({
    mask: RU_PHONE_MASKA_PATTERN,
});

function digitsToMaskedDisplay(digitsNormalized) {
    if (!digitsNormalized) {
        return "";
    }
    return ruMask.masked(digitsNormalized);
}

function onlyDigits(value) {
    return String(value ?? "").replace(/\D/g, "");
}

/**
 * Поле телефона с Maska v2: v-model на `phoneMask.masked`, директива `v-maska="phoneMask"`.
 * В форме (`formRef`) в поле `fieldKey` хранится канон +7 (XXX) XXX-XX-XX.
 * Ведущие 7/8 тихо срезаются через normalizeRuPhoneDigits.
 * @param {import('vue').Ref<Record<string, unknown>>} formRef
 * @param {string} fieldKey
 */
export function useRuPhoneModel(formRef, fieldKey = "phone") {
    const phoneMask = reactive({
        masked: "",
        unmasked: "",
        completed: false,
    });

    let skipFormToMask = false;

    watch(
        () => phoneMask.unmasked,
        (u) => {
            const raw = onlyDigits(u);
            const n = normalizeRuPhoneDigits(u);

            if (raw !== n) {
                const m = digitsToMaskedDisplay(n);
                if (phoneMask.masked !== m) {
                    phoneMask.masked = m;
                }
            }

            const cur = normalizeRuPhoneDigits(
                String(formRef.value[fieldKey] ?? ""),
            );
            if (cur === n) {
                return;
            }
            skipFormToMask = true;
            formRef.value[fieldKey] = formatRuPhoneCanonical(n) || n;
        },
    );

    watch(
        () => formRef.value[fieldKey],
        () => {
            if (skipFormToMask) {
                skipFormToMask = false;
                return;
            }
            const raw = String(formRef.value[fieldKey] ?? "");
            const n = normalizeRuPhoneDigits(raw);
            const maskUn = normalizeRuPhoneDigits(phoneMask.unmasked);
            if (n === maskUn) {
                const canonical = formatRuPhoneCanonical(n);
                if (canonical && raw !== canonical) {
                    skipFormToMask = true;
                    formRef.value[fieldKey] = canonical;
                }
                return;
            }
            const m = digitsToMaskedDisplay(n);
            if (phoneMask.masked !== m) {
                phoneMask.masked = m;
            }
            const canonical = formatRuPhoneCanonical(n);
            if (canonical && raw !== canonical) {
                skipFormToMask = true;
                formRef.value[fieldKey] = canonical;
            }
        },
        { immediate: true },
    );

    return { phoneMask };
}
