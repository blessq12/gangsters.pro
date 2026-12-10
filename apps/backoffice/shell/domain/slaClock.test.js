import assert from "node:assert/strict";
import { describe, it } from "node:test";
import {
    formatSlaRemaining,
    slaCountdownTone,
    slaUrgencyClass,
    SLA_TICK_MS,
} from "./slaClock.js";

describe("formatSlaRemaining", () => {
    it("пусто для null/undefined", () => {
        assert.equal(formatSlaRemaining(null), "");
        assert.equal(formatSlaRemaining(undefined), "");
    });

    it("минуты:секунды без часов", () => {
        assert.equal(formatSlaRemaining(90), "1:30");
        assert.equal(formatSlaRemaining(600), "10:00");
        assert.equal(formatSlaRemaining(45), "0:45");
        assert.equal(formatSlaRemaining(90 * 60), "90:00");
        assert.equal(formatSlaRemaining(75 * 60 + 30), "75:30");
        assert.equal(formatSlaRemaining(0), "0:00");
        assert.equal(formatSlaRemaining(9), "0:09");
        assert.equal(formatSlaRemaining(125 * 60 + 7), "125:07");
    });

    it("просрочка — минус перед временем", () => {
        assert.equal(formatSlaRemaining(-125), "−2:05");
        assert.equal(formatSlaRemaining(-90 * 60), "−90:00");
        assert.equal(formatSlaRemaining(-1), "−0:01");
    });
});

describe("SLA_TICK_MS", () => {
    it("живой тик раз в секунду", () => {
        assert.equal(SLA_TICK_MS, 1000);
    });
});

describe("slaCountdownTone", () => {
    it("danger при overdue или ≤0", () => {
        assert.equal(slaCountdownTone(3600, true), "danger");
        assert.equal(slaCountdownTone(null, true), "danger");
        assert.equal(slaCountdownTone(0, false), "danger");
        assert.equal(slaCountdownTone(-1, false), "danger");
    });

    it("warn при 0 < remaining ≤ 10 мин", () => {
        assert.equal(slaCountdownTone(600, false), "warn");
        assert.equal(slaCountdownTone(1, false), "warn");
        assert.equal(slaCountdownTone(59, false), "warn");
    });

    it("ok вне порога", () => {
        assert.equal(slaCountdownTone(601, false), "ok");
        assert.equal(slaCountdownTone(90 * 60, false), "ok");
        assert.equal(slaCountdownTone(null, false), "ok");
    });
});

describe("slaUrgencyClass", () => {
    it("красный при danger", () => {
        assert.equal(slaUrgencyClass(3600, true), "text-red-300");
        assert.equal(slaUrgencyClass(0, false), "text-red-300");
    });

    it("янтарный при warn", () => {
        assert.equal(slaUrgencyClass(600, false), "text-amber-200");
    });

    it("без класса для ok", () => {
        assert.equal(slaUrgencyClass(601, false), "");
        assert.equal(slaUrgencyClass(null, false), "");
    });
});
