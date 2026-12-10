import assert from "node:assert/strict";
import { describe, it } from "node:test";
import { formatSlaRemaining, slaUrgencyClass } from "./slaClock.js";

describe("formatSlaRemaining", () => {
    it("пусто для null/undefined", () => {
        assert.equal(formatSlaRemaining(null), "");
        assert.equal(formatSlaRemaining(undefined), "");
    });

    it("MM:SS для минут и секунд", () => {
        assert.equal(formatSlaRemaining(90), "1:30");
        assert.equal(formatSlaRemaining(600), "10:00");
        assert.equal(formatSlaRemaining(45), "0:45");
    });

    it("H:MM:SS когда больше часа", () => {
        assert.equal(formatSlaRemaining(90 * 60), "1:30:00");
        assert.equal(formatSlaRemaining(75 * 60 + 30), "1:15:30");
    });

    it("просрочка — минус перед временем", () => {
        assert.equal(formatSlaRemaining(-125), "−2:05");
        assert.equal(formatSlaRemaining(-90 * 60), "−1:30:00");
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