import assert from "node:assert/strict";
import { describe, it } from "node:test";
import {
    buildMergeGuestFavoritesPayload,
    buildToggleFavoritePayload,
    extractFavoritesList,
    normalizeFavoritesList,
    rublesToKopecks,
} from "./favoritesContract.js";

describe("normalizeFavoritesList", () => {
    it("принимает product_id и productId", () => {
        const list = normalizeFavoritesList([
            { product_id: 7 },
            { productId: 8, productSnapshot: { name: "Ролл", price: 12.5 } },
        ]);
        assert.deepEqual(
            list.map((x) => x.productId),
            [7, 8],
        );
        assert.equal(list[1].productSnapshot.name, "Ролл");
        assert.equal(list[1].productSnapshot.price, 12.5);
    });
});

describe("extractFavoritesList", () => {
    it("array и {favorites}", () => {
        assert.deepEqual(extractFavoritesList([{ product_id: 1 }]), [{ product_id: 1 }]);
        assert.deepEqual(extractFavoritesList({ favorites: [{ product_id: 2 }] }), [
            { product_id: 2 },
        ]);
        assert.equal(extractFavoritesList({ added: true, product_id: 3 }), null);
        assert.deepEqual(extractFavoritesList([]), []);
    });
});

describe("price_kopecks / merge payload", () => {
    it("рубли → int копейки", () => {
        assert.equal(rublesToKopecks(199.5), 19950);
        assert.equal(buildToggleFavoritePayload({ name: "X", price: 10.01 }).price_kopecks, 1001);
    });

    it("merge шлёт favorites, не items", () => {
        const payload = buildMergeGuestFavoritesPayload([
            { productId: 3, productSnapshot: { name: "A", price: 1 } },
        ]);
        assert.ok(Array.isArray(payload.favorites));
        assert.equal(payload.items, undefined);
        assert.equal(payload.favorites[0].product_id, 3);
    });
});
