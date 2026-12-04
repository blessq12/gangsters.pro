import assert from "node:assert/strict";
import { describe, it, beforeEach } from "node:test";
import { list, remove, touchIfPresent, upsertFromEmployee } from "./deviceAccountRoster.js";

const STORAGE_KEY = "bo.device.account_roster.v2";

/** @type {Map<string, string>} */
const memory = new Map();

beforeEach(() => {
    memory.clear();
    globalThis.window = {
        localStorage: {
            getItem(key) {
                return memory.has(key) ? memory.get(key) : null;
            },
            setItem(key, value) {
                memory.set(key, String(value));
            },
            removeItem(key) {
                memory.delete(key);
            },
        },
    };
});

describe("deviceAccountRoster v2 pin-ready", () => {
    it("не пишет аккаунт без has_pin", () => {
        const result = upsertFromEmployee({
            id: 1,
            name: "NoPin",
            roles: ["administrator"],
            branch_id: 1,
            has_pin: false,
        });
        assert.equal(result, null);
        assert.equal(list().length, 0);
    });

    it("remove убирает stale плитку после login без PIN", () => {
        upsertFromEmployee({
            id: 7,
            name: "Stale",
            roles: ["kitchen"],
            branch_id: 1,
            has_pin: true,
        });
        remove(7);
        assert.equal(list().length, 0);
    });

    it("пишет только PIN-ready и держит multi-account", () => {
        upsertFromEmployee({
            id: 1,
            name: "A",
            roles: ["administrator"],
            branch_id: 1,
            has_pin: true,
        });
        upsertFromEmployee({
            id: 2,
            name: "B",
            roles: ["kitchen"],
            branch_id: 1,
            has_pin: true,
        });

        const items = list();
        assert.equal(items.length, 2);
        assert.ok(items.every((item) => item.pin_ready === true));
        assert.equal(memory.has(STORAGE_KEY), true);
    });

    it("touchIfPresent не создаёт новую плитку", () => {
        assert.equal(touchIfPresent(99), false);
        upsertFromEmployee({
            id: 3,
            name: "C",
            roles: ["courier"],
            branch_id: 1,
            has_pin: true,
        });
        assert.equal(touchIfPresent(3), true);
        assert.equal(list().length, 1);
    });

    it("remove забывает одну плитку", () => {
        upsertFromEmployee({ id: 1, name: "A", roles: ["kitchen"], branch_id: 1, has_pin: true });
        upsertFromEmployee({ id: 2, name: "B", roles: ["kitchen"], branch_id: 1, has_pin: true });
        remove(1);
        assert.deepEqual(
            list().map((item) => item.employee_id),
            [2],
        );
    });
});
