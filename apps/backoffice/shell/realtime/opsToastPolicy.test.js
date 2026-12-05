import assert from "node:assert/strict";
import { describe, it } from "node:test";
import {
    audienceForRole,
    channelKindsForRole,
    shouldShowOpsToast,
} from "./opsToastPolicy.js";

describe("channelKindsForRole", () => {
    it("admin/owner слушают ops+kitchen+delivery+notes", () => {
        assert.deepEqual(channelKindsForRole("administrator"), [
            "ops",
            "kitchen",
            "delivery",
            "notes",
        ]);
        assert.deepEqual(channelKindsForRole("owner"), [
            "ops",
            "kitchen",
            "delivery",
            "notes",
        ]);
    });

    it("kitchen слушает kitchen+ops+notes", () => {
        assert.deepEqual(channelKindsForRole("kitchen"), ["kitchen", "ops", "notes"]);
    });

    it("courier слушает delivery+notes", () => {
        assert.deepEqual(channelKindsForRole("courier"), ["delivery", "notes"]);
    });

    it("неизвестная роль — пусто", () => {
        assert.deepEqual(channelKindsForRole(null), []);
        assert.deepEqual(channelKindsForRole("guest"), []);
    });
});

describe("audienceForRole", () => {
    it("маппит роли на toast-audience", () => {
        assert.equal(audienceForRole("administrator"), "administrator");
        assert.equal(audienceForRole("owner"), "administrator");
        assert.equal(audienceForRole("kitchen"), "kitchen");
        assert.equal(audienceForRole("courier"), "courier");
        assert.equal(audienceForRole("x"), null);
    });
});

describe("shouldShowOpsToast", () => {
    const base = {
        silent: false,
        audience: "administrator",
        actor_employee_id: 2,
        recipient_employee_id: null,
        title: "x",
        message: "y",
        severity: "info",
    };

    it("silent → нет toast", () => {
        assert.equal(
            shouldShowOpsToast({
                payload: { ...base, silent: true },
                role: "administrator",
                selfEmployeeId: 1,
            }),
            false,
        );
    });

    it("актор не видит свой toast", () => {
        assert.equal(
            shouldShowOpsToast({
                payload: { ...base, actor_employee_id: 1 },
                role: "administrator",
                selfEmployeeId: 1,
            }),
            false,
        );
    });

    it("kitchen не тостит administrator audience", () => {
        assert.equal(
            shouldShowOpsToast({
                payload: { ...base, audience: "administrator" },
                role: "kitchen",
                selfEmployeeId: 1,
            }),
            false,
        );
    });

    it("admin тостит administrator audience", () => {
        assert.equal(
            shouldShowOpsToast({
                payload: base,
                role: "administrator",
                selfEmployeeId: 1,
            }),
            true,
        );
    });

    it("courier: чужой recipient → нет", () => {
        assert.equal(
            shouldShowOpsToast({
                payload: {
                    ...base,
                    audience: "courier",
                    recipient_employee_id: 9,
                },
                role: "courier",
                selfEmployeeId: 1,
            }),
            false,
        );
    });

    it("courier: свой recipient → да", () => {
        assert.equal(
            shouldShowOpsToast({
                payload: {
                    ...base,
                    audience: "courier",
                    recipient_employee_id: 1,
                    actor_employee_id: 2,
                },
                role: "courier",
                selfEmployeeId: 1,
            }),
            true,
        );
    });

    it("notes audience → нет ops toast", () => {
        assert.equal(
            shouldShowOpsToast({
                payload: { ...base, audience: "notes" },
                role: "administrator",
                selfEmployeeId: 1,
            }),
            false,
        );
    });
});
