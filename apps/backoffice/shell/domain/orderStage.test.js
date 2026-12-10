import assert from "node:assert/strict";
import { describe, it } from "node:test";
import {
    ORDER_STATUSES,
    administratorCommands,
    orderStatusLabel,
    orderStatusVariant,
    shortStage,
    stageHint,
    ticketHint,
} from "./orderStage.js";

describe("administratorCommands", () => {
    it("новый заказ: подтвердить и отменить, без готовки", () => {
        const ids = administratorCommands({ status: "new", delivery: { method: "courier" } }).map(
            (command) => command.id,
        );
        assert.deepEqual(ids, ["confirm", "cancel"]);
    });

    it("preorder: верифицировать, не отправлять на кухню", () => {
        const commands = administratorCommands({
            status: "preorder",
            delivery: { method: "courier" },
        });
        assert.deepEqual(
            commands.map((command) => command.id),
            ["confirm", "cancel"],
        );
        assert.equal(commands[0]?.label, "Верифицировать");
    });

    it("confirmed_preorder: только отмена, без confirm на кухню", () => {
        const ids = administratorCommands({
            status: "confirmed_preorder",
            delivery: { method: "courier" },
        }).map((command) => command.id);
        assert.deepEqual(ids, ["cancel"]);
    });

    it("подтверждённый: только отмена, без preparing/ready в обход кухни", () => {
        const ids = administratorCommands({
            status: "confirmed",
            delivery: { method: "pickup" },
        }).map((command) => command.id);
        assert.deepEqual(ids, ["cancel"]);
        assert.equal(ids.includes("confirm"), false);
    });

    it("готовится: кухня сама закрывает позиции, администратор может только отменить", () => {
        const ids = administratorCommands({
            status: "preparing",
            delivery: { method: "courier" },
        }).map((command) => command.id);
        assert.deepEqual(ids, ["cancel"]);
    });

    it("готов: ждём сборку, без выдачи и листа", () => {
        const ids = administratorCommands({
            status: "ready",
            delivery: { method: "pickup" },
        }).map((command) => command.id);
        assert.deepEqual(ids, ["cancel"]);
    });

    it("собран самовывоз: выдать, не класть в маршрутный лист", () => {
        const ids = administratorCommands({
            status: "packed",
            delivery: { method: "pickup" },
        }).map((command) => command.id);
        assert.deepEqual(ids, ["pickup", "cancel"]);
    });

    it("собран курьером: в маршрутный лист, не выдавать как самовывоз", () => {
        const ids = administratorCommands({
            status: "packed",
            delivery: { method: "courier" },
        }).map((command) => command.id);
        assert.deepEqual(ids, ["toRoute", "cancel"]);
    });

    it("в пути и терминальные этапы без команд", () => {
        for (const status of ["in_transit", "delivered", "written_off", "cancelled"]) {
            assert.deepEqual(
                administratorCommands({ status, delivery: { method: "courier" } }),
                [],
            );
        }
    });

    it("в листе ещё можно отменить, но не закрыть остановку админом", () => {
        const ids = administratorCommands({
            status: "assigned_to_route",
            delivery: { method: "courier" },
        }).map((command) => command.id);
        assert.deepEqual(ids, ["cancel"]);
        assert.equal(ids.includes("pickup"), false);
        assert.equal(ids.includes("toRoute"), false);
    });
});

describe("shortStage / stageHint / ticketHint", () => {
    it("канон shortStage по шагам", () => {
        assert.equal(shortStage({ status: "confirmed" }), "Ждать старта кухни");
        assert.equal(shortStage({ status: "preparing" }), "Закрыть позиции тикета");
        assert.equal(
            shortStage({ status: "ready", delivery: { method: "pickup" } }),
            "Собрать позиции",
        );
        assert.equal(
            shortStage({ status: "packed", delivery: { method: "pickup" } }),
            "Выдать самовывоз",
        );
        assert.equal(
            shortStage({ status: "packed", delivery: { method: "courier" } }),
            "Собрать маршрутный лист",
        );
        assert.equal(
            shortStage({ status: "assigned_to_route", delivery: { method: "courier" } }),
            "Взять маршрутный лист",
        );
        assert.equal(
            shortStage({ status: "in_transit", delivery: { method: "courier" } }),
            "Закрыть остановку",
        );
    });

    it("stageHint: confirmed не врёт про мгновенный preparing", () => {
        const hint = stageHint({ status: "confirmed" });
        assert.match(hint, /Тикет в очереди/);
        assert.equal(hint.includes("сразу уходит"), false);
        assert.match(stageHint({ status: "assigned_to_route" }), /берёт лист/);
        assert.match(stageHint({ status: "in_transit" }), /закрыть остановку/i);
    });

    it("ticketHint queued: старт кухни переводит заказ в preparing", () => {
        const queued = ticketHint("queued");
        assert.match(queued, /Начни первую позицию/i);
        assert.match(queued, /Подтверждён/);
        assert.equal(queued.includes("уже «Готовится»"), false);
        assert.match(ticketHint("started"), /Готовится/);
    });

    it("confirmed_preorder: ждать автовыпуска, не accept→kitchen", () => {
        assert.equal(orderStatusLabel("confirmed_preorder"), "Подтверждённый предзаказ");
        assert.match(shortStage({ status: "confirmed_preorder" }), /Ждать автовыпуска/);
        assert.match(stageHint({ status: "confirmed_preorder" }), /автоматически/);
        assert.equal(stageHint({ status: "confirmed_preorder" }).includes("принять на кухню"), false);
    });
});

describe("orderStatusVariant", () => {
    it("каждый ORDER_STATUSES — уникальный variant (без warning-коллапса)", () => {
        const variants = ORDER_STATUSES.map((status) => orderStatusVariant(status));
        assert.equal(variants.length, ORDER_STATUSES.length);
        assert.equal(new Set(variants).size, ORDER_STATUSES.length);

        const active = ["confirmed", "preparing", "ready", "assigned_to_route", "in_transit"];
        const activeVariants = active.map((status) => orderStatusVariant(status));
        assert.equal(new Set(activeVariants).size, active.length);
        assert.equal(activeVariants.every((v) => v === "warning"), false);
    });
});
