import assert from "node:assert/strict";
import { describe, it } from "node:test";
import {
    formatTicketLinesPreview,
    groupTicketLinesBySet,
    isSetGroupPacked,
    setPackedProgress,
} from "./groupTicketLinesBySet.js";

describe("groupTicketLinesBySet", () => {
    it("группирует по set_ref и сохраняет порядок", () => {
        const sections = groupTicketLinesBySet([
            { id: 1, name: "Ролл", set_ref: "set:0:50", set_name: "Комбо", set_id: 50 },
            { id: 2, name: "Суп", set_ref: "set:0:50", set_name: "Комбо", set_id: 50 },
            { id: 3, name: "Соус", quantity: 1 },
            { id: 4, name: "Ролл", set_ref: "set:1:50", set_name: "Комбо", set_id: 50 },
        ]);

        assert.equal(sections.length, 3);
        assert.equal(sections[0].type, "set");
        assert.equal(sections[0].key, "set:0:50");
        assert.equal(sections[0].lines.length, 2);
        assert.equal(sections[1].type, "single");
        assert.equal(sections[2].type, "set");
        assert.equal(sections[2].key, "set:1:50");
    });

    it("считает прогресс сборки набора", () => {
        const lines = [
            { id: 1, packed_by: 1 },
            { id: 2, packed_by: null },
        ];
        assert.deepEqual(setPackedProgress(lines), { packed: 1, total: 2, complete: false });
        assert.equal(isSetGroupPacked(lines), false);
        assert.equal(isSetGroupPacked([{ packed_by: 1 }, { packed_by: 2 }]), true);
    });

    it("сворачивает наборы в превью очереди", () => {
        const preview = formatTicketLinesPreview([
            { name: "Ролл", set_ref: "set:0:1", set_name: "Комбо" },
            { name: "Суп", set_ref: "set:0:1", set_name: "Комбо" },
            { name: "Соус", quantity: 2 },
        ]);
        assert.match(preview, /Набор «Комбо» \(Ролл, Суп\)/);
        assert.match(preview, /Соус × 2/);
    });
});
