import assert from "node:assert/strict";
import { describe, it } from "node:test";
import { Mask } from "maska";
import {
    formatRuPhoneCanonical,
    normalizeRuPhoneDigits,
    RU_PHONE_MASKA_PATTERN,
    RU_PHONE_MASKA_TOKENS,
    validateRuPhoneForSubmit,
} from "./ruPhone.js";

describe("normalizeRuPhoneDigits", () => {
    it("paste 89… / 79… → 10 цифр с 9", () => {
        assert.equal(normalizeRuPhoneDigits("89001234567"), "9001234567");
        assert.equal(normalizeRuPhoneDigits("79001234567"), "9001234567");
        assert.equal(normalizeRuPhoneDigits("+7 900 123-45-67"), "9001234567");
    });

    it("не оставляет 7/8 первой национальной цифрой", () => {
        assert.equal(normalizeRuPhoneDigits("7"), "");
        assert.equal(normalizeRuPhoneDigits("8"), "");
        assert.equal(normalizeRuPhoneDigits("7001234567"), "001234567");
        assert.equal(normalizeRuPhoneDigits("8001234567"), "001234567");
        assert.equal(normalizeRuPhoneDigits("9001234567"), "9001234567");
    });
});

describe("маска: первая цифра не 7/8", () => {
    const mask = new Mask({
        mask: RU_PHONE_MASKA_PATTERN,
        tokens: { ...RU_PHONE_MASKA_TOKENS },
    });

    it("H принимает 9, отвергает 7 и 8", () => {
        assert.equal(mask.masked("9001234567"), "+7 (900) 123-45-67");
        assert.notEqual(mask.masked("7001234567"), "+7 (700) 123-45-67");
        assert.ok(!String(mask.masked("7")).includes("(7"));
        assert.ok(!String(mask.masked("8")).includes("(8"));
    });

    it("masked(900…) без буквы H; ввод 9xx не показывает H", () => {
        const full = mask.masked("9001234567");
        assert.equal(full, "+7 (900) 123-45-67");
        assert.ok(!full.includes("H"));

        const partial = mask.masked("999");
        assert.equal(partial, "+7 (999");
        assert.ok(!partial.includes("H"));
        assert.ok(!mask.masked("9").includes("H"));
    });
});

describe("validateRuPhoneForSubmit", () => {
    it("полный 9xx валиден", () => {
        const r = validateRuPhoneForSubmit("9001234567");
        assert.equal(r.ok, true);
        assert.equal(r.formatted, formatRuPhoneCanonical("9001234567"));
    });
});
