import assert from "node:assert/strict";
import { describe, it } from "node:test";
import { formatSlaRemaining, slaUrgencyClass, SLA_TICK_MS } from "./slaClock.js";

describe("formatSlaRemaining", () => {
    it("пусто для null/undefined", () => {
        assert.equal(formatSlaRemaining(null), "");
        assert.equal(formatSlaRemaining(undefined), "");
    });

    it("минуты, не часы", () => {
        assert.equal(formatSlaRemaining(90), "2 мин");
        assert.equal(formatSlaRemaining(600), "10 мин");
        assert.equal(formatSlaRemaining(45), "1 мин");
        assert.equal(formatSlaRemaining(90 * 60), "90 мин");
        assert.equal(formatSlaRemaining(75 * 60 + 30), "76 мин");
        assert.equal(formatSlaRemaining(0), "0 мин");
    });

    it("просрочка — минус перед минутами", () => {
        assert.equal(formatSlaRemaining(-125), "−3 мин");
        assert.equal(formatSlaRemaining(-90 * 60), "−90 мин");
    });
});

describe("SLA_TICK_MS", () => {
    it("живой тик раз в секунду", () => {
        assert.equal(SLA_TICK_MS, 1000);
    });
});

describe("slaUrgencyClass", () => {
    it("красный при overdue", () => {
        assert.equal(slaUrgencyClass(3600, true), "text-red-300");
        assert.equal(slaUrgencyClass(null, true), "text-red-300");
    });

    it("красный при remaining ≤ 10 мин", () => {
        assert.equal(slaUrgencyClass(600, false), "text-red-300");
        assert.equal(slaUrgencyClass(0, false), "text-red-300");
        assert.equal(slaUrgencyClass(-1, false), "text-red-300");
    });

    it("без класса вне порога", () => {
        assert.equal(slaUrgencyClass(601, false), "");
        assert.equal(slaUrgencyClass(90 * 60, false), "");
        assert.equal(slaUrgencyClass(null, false), "");
    });
});
