import assert from "node:assert/strict";
import { describe, it } from "node:test";
import {
    matchAssembleReady,
    matchCourierSheet,
    matchDeliveries,
    matchLiveOrders,
    matchLogistics,
    matchPacking,
    matchQueue,
    matchTicketForOrder,
    matchTopbarReady,
} from "./opsListMatch.js";

describe("matchLiveOrders", () => {
    it("лочит kitchen/orders context и type prefixes", () => {
        assert.equal(matchLiveOrders({ context: "kitchen", type: "x" }), true);
        assert.equal(matchLiveOrders({ context: "orders", type: "order.placed" }), true);
        assert.equal(matchLiveOrders({ context: "system", type: "order.placed" }), true);
        assert.equal(matchLiveOrders({ context: "system", type: "foo" }), false);
    });
});

describe("matchPacking", () => {
    it("packing context и ticket_completed / packing.*", () => {
        assert.equal(matchPacking({ context: "packing", type: "packing.line_packed" }), true);
        assert.equal(matchPacking({ context: "orders", type: "kitchen.ticket_completed" }), true);
        assert.equal(matchPacking({ context: "orders", type: "kitchen.ticket_started" }), false);
    });
});

describe("matchTopbarReady", () => {
    it("packing / ticket_completed / fully_packed", () => {
        assert.equal(matchTopbarReady({ context: "packing", type: "x" }), true);
        assert.equal(matchTopbarReady({ context: "orders", type: "kitchen.ticket_completed" }), true);
        assert.equal(
            matchTopbarReady({ context: "orders", type: "packing.order_fully_packed" }),
            true,
        );
        assert.equal(matchTopbarReady({ context: "orders", type: "order.placed" }), false);
    });
});

describe("matchQueue", () => {
    it("kitchen context и ключевые types", () => {
        assert.equal(matchQueue({ context: "kitchen", type: "x" }), true);
        assert.equal(matchQueue({ context: "orders", type: "order.confirmed.kitchen" }), true);
        assert.equal(matchQueue({ context: "orders", type: "kitchen.ticket_started" }), true);
        assert.equal(matchQueue({ context: "orders", type: "order.cancelled" }), true);
        assert.equal(matchQueue({ context: "orders", type: "order.placed" }), false);
    });
});

describe("matchTicketForOrder", () => {
    it("только свой order_id и нужные types", () => {
        const match = matchTicketForOrder(42);
        assert.equal(match({ order_id: 42, type: "kitchen.line_done" }), true);
        assert.equal(match({ order_id: 42, type: "order.note_added" }), true);
        assert.equal(match({ order_id: 99, type: "kitchen.line_done" }), false);
        assert.equal(match({ order_id: 42, type: "order.placed" }), false);
    });
});

describe("matchLogistics", () => {
    it("delivery.* + fully_packed + cancelled/picked_up", () => {
        assert.equal(matchLogistics({ type: "delivery.sheet_taken" }), true);
        assert.equal(matchLogistics({ type: "packing.order_fully_packed" }), true);
        assert.equal(matchLogistics({ type: "order.cancelled" }), true);
        assert.equal(matchLogistics({ type: "order.placed" }), false);
    });
});

describe("matchAssembleReady", () => {
    it("fully_packed / ticket_completed / cancelled", () => {
        assert.equal(matchAssembleReady({ type: "packing.order_fully_packed" }), true);
        assert.equal(matchAssembleReady({ type: "kitchen.ticket_completed" }), true);
        assert.equal(matchAssembleReady({ type: "order.cancelled" }), true);
        assert.equal(matchAssembleReady({ type: "delivery.sheet_taken" }), false);
    });
});

describe("matchDeliveries", () => {
    it("по type delivery.* даже при чужом context", () => {
        assert.equal(
            matchDeliveries({ context: "orders", type: "delivery.stop_settled" }),
            true,
        );
        assert.equal(matchDeliveries({ context: "delivery", type: "delivery.sheet_taken" }), true);
        assert.equal(matchDeliveries({ context: "orders", type: "order.cancelled" }), false);
    });
});

describe("matchCourierSheet", () => {
    it("свой route_sheet_id", () => {
        const match = matchCourierSheet(7);
        assert.equal(match({ route_sheet_id: 7, type: "delivery.sheet_taken" }), true);
        assert.equal(match({ route_sheet_id: 7, type: "delivery.stop_settled" }), true);
        assert.equal(match({ route_sheet_id: 8, type: "delivery.stop_settled" }), false);
    });
});
