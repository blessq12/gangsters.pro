import assert from "node:assert/strict";
import { describe, it } from "node:test";
import {
    formatOrderJourneyStepRu,
    getOrderJourneySteps,
    isActiveOrderStatus,
    pickActiveOrder,
    progressPercentForOrderStatus,
    resolveOrderJourneyStepIndex,
} from "./orderJourney.js";

describe("isActiveOrderStatus", () => {
    it("исключает terminal", () => {
        assert.equal(isActiveOrderStatus("delivered"), false);
        assert.equal(isActiveOrderStatus("cancelled"), false);
        assert.equal(isActiveOrderStatus("written_off"), false);
        assert.equal(isActiveOrderStatus("preparing"), true);
        assert.equal(isActiveOrderStatus(""), false);
    });
});

describe("getOrderJourneySteps", () => {
    it("pickup — 4 ступени, courier — 5", () => {
        assert.equal(getOrderJourneySteps("pickup").length, 4);
        assert.equal(getOrderJourneySteps("courier").length, 5);
        assert.equal(getOrderJourneySteps("pickup")[2].label, "Можно забирать");
        assert.equal(getOrderJourneySteps("courier")[3].label, "В пути");
    });
});

describe("resolveOrderJourneyStepIndex / formatOrderJourneyStepRu", () => {
    it("маппит статусы на ступени", () => {
        assert.equal(resolveOrderJourneyStepIndex("confirmed", "courier"), 0);
        assert.equal(resolveOrderJourneyStepIndex("preparing", "courier"), 1);
        assert.equal(resolveOrderJourneyStepIndex("packed", "courier"), 2);
        assert.equal(resolveOrderJourneyStepIndex("in_transit", "courier"), 3);
        assert.equal(formatOrderJourneyStepRu("ready", "pickup"), "Можно забирать");
        assert.equal(resolveOrderJourneyStepIndex("cancelled", "courier"), -1);
    });
});

describe("progressPercentForOrderStatus", () => {
    it("растёт L→R по ступеням; pickup короче courier", () => {
        assert.equal(progressPercentForOrderStatus("cancelled", "courier"), 0);
        assert.equal(progressPercentForOrderStatus("confirmed", "courier"), 20);
        assert.equal(progressPercentForOrderStatus("preparing", "courier"), 40);
        assert.equal(progressPercentForOrderStatus("in_transit", "courier"), 80);
        assert.equal(progressPercentForOrderStatus("delivered", "courier"), 100);
        assert.equal(progressPercentForOrderStatus("confirmed", "pickup"), 25);
        assert.equal(progressPercentForOrderStatus("ready", "pickup"), 75);
        assert.equal(progressPercentForOrderStatus("delivered", "pickup"), 100);
    });
});

describe("pickActiveOrder", () => {
    it("берёт самый свежий незавершённый", () => {
        const picked = pickActiveOrder([
            { id: 1, status: "delivered", created_at: "2026-01-02T10:00:00Z" },
            { id: 2, status: "preparing", created_at: "2026-01-01T10:00:00Z" },
            { id: 3, status: "confirmed", created_at: "2026-01-03T10:00:00Z" },
        ]);
        assert.equal(picked?.id, 3);
    });

    it("null если только terminal", () => {
        assert.equal(pickActiveOrder([{ id: 1, status: "cancelled" }]), null);
        assert.equal(pickActiveOrder([]), null);
    });
});
