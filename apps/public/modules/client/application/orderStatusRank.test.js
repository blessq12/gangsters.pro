import assert from "node:assert/strict";
import { describe, it } from "node:test";
import {
    applyStatusHintsToOrders,
    clientOrderStatusRank,
    isIncomingStatusPreferred,
} from "./orderStatusRank.js";

describe("clientOrderStatusRank / isIncomingStatusPreferred", () => {
    it("монотонный pipeline; abort terminal выше", () => {
        assert.ok(clientOrderStatusRank("preparing") > clientOrderStatusRank("confirmed"));
        assert.ok(clientOrderStatusRank("ready") > clientOrderStatusRank("preparing"));
        assert.ok(clientOrderStatusRank("cancelled") > clientOrderStatusRank("delivered"));
        assert.equal(isIncomingStatusPreferred("preparing", "confirmed"), false);
        assert.equal(isIncomingStatusPreferred("confirmed", "preparing"), true);
        assert.equal(isIncomingStatusPreferred("preparing", "preparing"), true);
    });
});

describe("applyStatusHintsToOrders", () => {
    it("hint preparing не откатывается stale confirmed; затем принимает preparing/ready", () => {
        const hints = {
            "1": { status: "preparing", at: 1, number: "ORD-1" },
        };

        const stale = applyStatusHintsToOrders([{ id: 1, status: "confirmed", number: "ORD-1" }], hints);
        assert.equal(stale.orders[0].status, "preparing");
        assert.equal(stale.hints["1"]?.status, "preparing");

        const same = applyStatusHintsToOrders(
            [{ id: 1, status: "preparing", number: "ORD-1" }],
            stale.hints,
        );
        assert.equal(same.orders[0].status, "preparing");
        assert.equal(same.hints["1"], undefined);

        const ahead = applyStatusHintsToOrders(
            [{ id: 1, status: "ready", number: "ORD-1" }],
            { "1": { status: "preparing", at: 2 } },
        );
        assert.equal(ahead.orders[0].status, "ready");
        assert.equal(ahead.hints["1"], undefined);
    });
});
