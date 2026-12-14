import { defineStore } from "pinia";

function emptyForm() {
    return {
        name: "",
        phone: "",
        clientId: /** @type {number|null} */ (null),
        method: "pickup",
        street: "",
        house: "",
        entrance: "",
        floor: "",
        apartment: "",
        comment: "",
        city: "",
        lat: "",
        lng: "",
        payment_method: "cash",
        scheduled_at: "",
    };
}

function newRequestId() {
    return `admin-${Date.now()}-${Math.random().toString(36).slice(2, 8)}`;
}

/**
 * @param {unknown} raw
 * @returns {Array<{ product_id: number, name: string, quantity: number, size_code: string|null, size_label: string|null }>}
 */
function normalizeComposition(raw) {
    if (!Array.isArray(raw)) {
        return [];
    }
    return raw
        .map((part) => {
            const productId = Number(part?.product_id ?? part?.catalog_item_id ?? 0);
            const sizeCodeRaw = String(part?.size_code ?? "").trim();
            const sizeLabelRaw = String(part?.size_label ?? "").trim();
            return {
                product_id: productId,
                name: String(part?.name || `Товар #${productId}`),
                quantity: Math.max(1, Number(part?.quantity) || 1),
                size_code: sizeCodeRaw !== "" ? sizeCodeRaw : null,
                size_label: sizeLabelRaw !== "" ? sizeLabelRaw : null,
            };
        })
        .filter((part) => Number.isFinite(part.product_id) && part.product_id > 0);
}

/**
 * @param {Record<string, unknown>} order
 * @returns {Array<{ key: string, id: number, kind: string, name: string, quantity: number, size_code: string|null, size_label: string|null, composition: Array<{ product_id: number, name: string, quantity: number, size_code: string|null, size_label: string|null }> }>}
 */
function cartFromOrder(order) {
    const lines = Array.isArray(order?.cart?.lines)
        ? order.cart.lines
        : Array.isArray(order?.lines)
          ? order.lines
          : [];
    return lines
        .filter((line) => {
            const type = String(line?.line_type ?? line?.payload?.kind ?? "regular");
            return type === "regular" || type === "set";
        })
        .map((line) => {
            const id = Number(line.product_id);
            const kind = String(line.line_type ?? line?.payload?.kind) === "set" ? "set" : "product";
            const payload =
                line?.payload && typeof line.payload === "object" ? line.payload : {};
            const sizeCodeRaw = String(line.size_code ?? payload.size_code ?? "").trim();
            const sizeLabelRaw = String(line.size_label ?? payload.size_label ?? "").trim();
            const sizeCode = sizeCodeRaw !== "" ? sizeCodeRaw : null;
            const sizeLabel = sizeLabelRaw !== "" ? sizeLabelRaw : null;
            const baseName = String(line.name ?? line.product_name ?? `Товар #${id}`);
            const name =
                sizeLabel && !baseName.includes(` · ${sizeLabel}`)
                    ? `${baseName} · ${sizeLabel}`
                    : baseName;
            return {
                key: kind === "product" && sizeCode ? `product:${id}:${sizeCode}` : `${kind}:${id}`,
                id,
                kind,
                name,
                quantity: Math.max(1, Number(line.quantity) || 1),
                size_code: sizeCode,
                size_label: sizeLabel,
                composition:
                    kind === "set"
                        ? normalizeComposition(payload.composition ?? line.composition)
                        : [],
            };
        })
        .filter((line) => Number.isFinite(line.id) && line.id > 0);
}

/**
 * @param {Record<string, unknown>} order
 * @returns {Record<number, number>}
 */
function complementSelectionsFromOrder(order) {
    const lines = Array.isArray(order?.cart?.lines)
        ? order.cart.lines
        : Array.isArray(order?.lines)
          ? order.lines
          : [];
    /** @type {Record<number, number>} */
    const selections = {};
    for (const line of lines) {
        const type = String(line?.line_type ?? line?.payload?.kind ?? "");
        if (type !== "complement") {
            continue;
        }
        const id = Number(line.product_id);
        const qty = Math.max(0, Number(line.quantity) || 0);
        if (!Number.isFinite(id) || id < 1 || qty < 1) {
            continue;
        }
        selections[id] = (selections[id] || 0) + qty;
    }
    return selections;
}

/**
 * Workspace заказа: create | edit | view (Memento формы + корзина).
 */
export const useOrderWorkspaceStore = defineStore("order-workspace", {
    state: () => ({
        active: false,
        /** @type {'create'|'edit'|'view'} */
        mode: "create",
        orderId: /** @type {number|null} */ (null),
        /** @type {Record<string, unknown>|null} */
        sourceOrder: null,
        form: emptyForm(),
        /** @type {Array<{ key: string, id: number, kind: string, name: string, quantity: number, size_code: string|null, size_label: string|null, composition?: Array<{ product_id: number, name: string, quantity: number, size_code: string|null, size_label: string|null }> }>} */
        cart: [],
        /** @type {null|number|'declined'} */
        giftDecision: null,
        giftPromptedForEligible: false,
        /** productId → qty бесплатных комплектных (per-SKU ≤ entitled; пусто = авто max на quote). */
        complementSelections: /** @type {Record<number, number>} */ ({}),
        complementEntitledSnapshot: 0,
        clientRequestId: newRequestId(),
    }),
    getters: {
        cartCount(state) {
            return state.cart.reduce((sum, line) => sum + Number(line.quantity || 0), 0);
        },
        isReadonly(state) {
            return state.mode === "view";
        },
        cartSignature(state) {
            return state.cart.map((line) => `${line.key}:${line.quantity}`).join("|");
        },
        complementSelectionsSignature(state) {
            return Object.entries(state.complementSelections ?? {})
                .map(([id, qty]) => `${id}:${qty}`)
                .sort()
                .join("|");
        },
    },
    actions: {
        activateCreate() {
            this.reset();
            this.active = true;
            this.mode = "create";
        },
        /**
         * @param {Record<string, unknown>} order
         * @param {'edit'|'view'} mode
         */
        hydrateFromOrder(order, mode = "edit") {
            this.reset();
            this.active = true;
            this.mode = mode;
            this.sourceOrder = order;
            const id = Number(order?.id);
            this.orderId = Number.isFinite(id) && id > 0 ? id : null;

            const client = order?.client && typeof order.client === "object" ? order.client : {};
            const delivery =
                order?.delivery && typeof order.delivery === "object" ? order.delivery : {};
            const address =
                delivery.address && typeof delivery.address === "object" ? delivery.address : {};

            this.form.name = String(client.name ?? "");
            this.form.phone = String(client.phone ?? "");
            this.form.clientId = client.id != null ? Number(client.id) : null;
            this.form.method = delivery.method === "courier" ? "courier" : "pickup";
            this.form.street = String(address.street ?? "");
            this.form.house = String(address.house ?? "");
            this.form.entrance = String(address.entrance ?? "");
            this.form.floor = String(address.floor ?? "");
            this.form.apartment = String(address.apartment ?? "");
            this.form.comment = String(address.comment ?? "");
            this.form.lat = address.lat != null && address.lat !== "" ? String(address.lat) : "";
            this.form.lng = address.lng != null && address.lng !== "" ? String(address.lng) : "";
            this.form.payment_method = String(
                order.payment_method ?? order.payment?.method ?? "cash",
            );
            const scheduled = order.scheduled_at;
            if (typeof scheduled === "string" && scheduled.trim() !== "") {
                // datetime-local: YYYY-MM-DDTHH:mm
                const d = new Date(scheduled);
                if (!Number.isNaN(d.getTime())) {
                    const pad = (n) => String(n).padStart(2, "0");
                    this.form.scheduled_at = `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`;
                } else {
                    this.form.scheduled_at = scheduled.slice(0, 16);
                }
            } else {
                this.form.scheduled_at = "";
            }

            this.cart = cartFromOrder(order);
            this.complementSelections = complementSelectionsFromOrder(order);

            const giftLine = (Array.isArray(order?.cart?.lines) ? order.cart.lines : []).find(
                (line) => String(line?.line_type) === "gift",
            );
            this.giftDecision = giftLine?.product_id != null ? Number(giftLine.product_id) : null;
            this.giftPromptedForEligible = false;
            this.clientRequestId = newRequestId();
        },
        /**
         * Повтор: create с предзаполнением из заказа.
         * @param {Record<string, unknown>} order
         */
        hydrateRepeat(order) {
            this.hydrateFromOrder(order, "edit");
            this.mode = "create";
            this.orderId = null;
            this.sourceOrder = null;
            this.form.scheduled_at = "";
            this.giftDecision = null;
            this.giftPromptedForEligible = false;
            this.complementSelections = {};
            this.complementEntitledSnapshot = 0;
            this.clientRequestId = newRequestId();
        },
        /**
         * Снимок заказа в текущий workspace (корзина + delivery + payment).
         * Не меняет mode / orderId / sourceOrder.
         *
         * @param {Record<string, unknown>} order
         * @param {{ keepClient?: boolean }} [options]
         */
        applyOrderSnapshot(order, options = {}) {
            const keepClient = Boolean(options.keepClient);
            const keptClient = keepClient
                ? {
                      name: this.form.name,
                      phone: this.form.phone,
                      clientId: this.form.clientId,
                  }
                : null;

            const client = order?.client && typeof order.client === "object" ? order.client : {};
            const delivery =
                order?.delivery && typeof order.delivery === "object" ? order.delivery : {};
            const address =
                delivery.address && typeof delivery.address === "object" ? delivery.address : {};

            if (!keepClient) {
                this.form.name = String(client.name ?? "");
                this.form.phone = String(client.phone ?? "");
                this.form.clientId = client.id != null ? Number(client.id) : null;
            }

            this.form.method = delivery.method === "courier" ? "courier" : "pickup";
            this.form.street = String(address.street ?? "");
            this.form.house = String(address.house ?? "");
            this.form.entrance = String(address.entrance ?? "");
            this.form.floor = String(address.floor ?? "");
            this.form.apartment = String(address.apartment ?? "");
            this.form.comment = String(address.comment ?? "");
            this.form.lat = address.lat != null && address.lat !== "" ? String(address.lat) : "";
            this.form.lng = address.lng != null && address.lng !== "" ? String(address.lng) : "";
            this.form.payment_method = String(
                order.payment_method ?? order.payment?.method ?? "cash",
            );
            this.form.scheduled_at = "";

            this.cart = cartFromOrder(order);
            this.complementSelections = {};
            this.complementEntitledSnapshot = 0;
            this.giftDecision = null;
            this.giftPromptedForEligible = false;
            this.clientRequestId = newRequestId();

            if (keptClient) {
                this.form.name = keptClient.name;
                this.form.phone = keptClient.phone;
                this.form.clientId = keptClient.clientId;
            }
        },
        reset() {
            this.active = false;
            this.mode = "create";
            this.orderId = null;
            this.sourceOrder = null;
            this.form = emptyForm();
            this.cart = [];
            this.giftDecision = null;
            this.giftPromptedForEligible = false;
            this.complementSelections = {};
            this.complementEntitledSnapshot = 0;
            this.clientRequestId = newRequestId();
        },
        /**
         * Per-SKU потолок: qty ≤ entitled (не общий бюджет).
         * @param {number} productId
         * @param {number} quantity
         * @param {number} entitled
         */
        setComplementSelection(productId, quantity, entitled) {
            const id = Number(productId);
            if (!Number.isFinite(id) || id < 1) {
                return;
            }
            const cap = Math.max(0, Number(entitled) || 0);
            const nextQty = Math.max(0, Math.min(cap, Number(quantity) || 0));
            this.complementSelections = {
                ...this.complementSelections,
                [id]: nextQty,
            };
        },
        /**
         * Авто max: пустой/новый id → entitled; рост entitled добивает до потолка.
         * @param {number} entitled
         * @param {number[]} productIds
         */
        syncComplementSelections(entitled, productIds = []) {
            const cap = Math.max(0, Number(entitled) || 0);
            const prev = Number(this.complementEntitledSnapshot) || 0;
            const ids = (Array.isArray(productIds) ? productIds : [])
                .map((id) => Number(id))
                .filter((id) => Number.isFinite(id) && id > 0);

            if (cap <= 0) {
                this.complementSelections = {};
                this.complementEntitledSnapshot = 0;
                return;
            }

            if (ids.length === 0) {
                this.complementEntitledSnapshot = cap;
                return;
            }

            const next = { ...this.complementSelections };
            const entitlementJustOpened = prev <= 0 && cap > 0;
            const allZeroOrMissing = ids.every((id) => {
                const value = next[id];
                return value === undefined || Number(value) === 0;
            });
            for (const id of ids) {
                let selected = next[id];
                if (entitlementJustOpened || allZeroOrMissing || selected === undefined) {
                    selected = cap;
                } else if (selected > cap) {
                    selected = cap;
                } else if (cap > prev && Number(selected) === prev) {
                    selected = cap;
                }
                next[id] = Math.max(0, Math.min(cap, Number(selected) || 0));
            }
            this.complementSelections = next;
            this.complementEntitledSnapshot = cap;
        },
        /**
         * @param {number} entitled
         * @param {number[]} [productIds]
         */
        clampComplementSelections(entitled, productIds = []) {
            this.syncComplementSelections(entitled, productIds);
        },
        /**
         * @param {{
         *   id: number,
         *   kind: string,
         *   name: string,
         *   size_code?: string|null,
         *   size_label?: string|null,
         *   product_id?: number,
         *   composition?: unknown,
         * }} item
         */
        addToCart(item) {
            const kind = String(item.kind || "product");
            const id = Number(item.id ?? item.product_id);
            const sizeCode =
                item.size_code != null && String(item.size_code).trim() !== ""
                    ? String(item.size_code).trim()
                    : null;
            if (kind === "product" && item.has_sizes && !sizeCode) {
                throw new Error("Для товара с размерами нужен размер.");
            }
            const key =
                kind === "product" && sizeCode
                    ? `product:${id}:${sizeCode}`
                    : `${kind}:${id}`;
            const existing = this.cart.find((line) => line.key === key);
            if (existing) {
                existing.quantity += 1;
                if (
                    kind === "set" &&
                    (!Array.isArray(existing.composition) || existing.composition.length === 0)
                ) {
                    existing.composition = normalizeComposition(item.composition);
                }
                return;
            }
            this.cart.push({
                key,
                id,
                kind,
                name: String(item.name || `Товар #${id}`),
                quantity: 1,
                size_code: sizeCode,
                size_label:
                    item.size_label != null && String(item.size_label).trim() !== ""
                        ? String(item.size_label).trim()
                        : null,
                composition: kind === "set" ? normalizeComposition(item.composition) : [],
            });
        },

        /**
         * Composition наборов из меню (имена/size_label) — после hydrate и loadMenu.
         * @param {Array<{ id: number, kind?: string, composition?: unknown }>} menuItems
         */
        enrichSetCompositionFromMenu(menuItems) {
            if (!Array.isArray(menuItems) || menuItems.length === 0) {
                return;
            }
            /** @type {Map<number, unknown>} */
            const byId = new Map();
            for (const item of menuItems) {
                if (String(item?.kind) !== "set") {
                    continue;
                }
                const id = Number(item.id);
                if (Number.isFinite(id) && id > 0) {
                    byId.set(id, item.composition);
                }
            }
            for (const line of this.cart) {
                if (line.kind !== "set") {
                    continue;
                }
                const fromMenu = byId.get(Number(line.id));
                if (fromMenu == null) {
                    continue;
                }
                const normalized = normalizeComposition(fromMenu);
                if (normalized.length > 0) {
                    line.composition = normalized;
                }
            }
        },
        /**
         * @param {string} key
         * @param {number} delta
         */
        changeQty(key, delta) {
            const line = this.cart.find((item) => item.key === key);
            if (!line) {
                return;
            }
            line.quantity += delta;
            if (line.quantity <= 0) {
                this.cart = this.cart.filter((item) => item.key !== key);
            }
        },
        /**
         * @param {string} key
         */
        removeLine(key) {
            this.cart = this.cart.filter((item) => item.key !== key);
        },
        /**
         * Live quote mid-edit — без подарка. Gift только на submit (includeGift).
         * @param {number} branchId
         * @param {{ includeGift?: boolean }} [options]
         * @returns {Record<string, unknown>|null}
         */
        buildCheckoutBody(branchId, options = {}) {
            const id = Number(branchId);
            if (!Number.isFinite(id) || id < 1 || this.cart.length === 0) {
                return null;
            }

            const includeGift = options.includeGift === true;
            const giftProductId =
                includeGift && typeof this.giftDecision === "number" ? this.giftDecision : null;
            const clientId = this.form.clientId != null ? Number(this.form.clientId) : null;

            /** @type {Record<string, unknown>} */
            const body = {
                branch_id: id,
                lines: this.cart.map((line) => {
                    /** @type {Record<string, unknown>} */
                    const row = {
                        product_id: line.id,
                        quantity: line.quantity,
                        kind: line.kind === "set" ? "set" : "product",
                    };
                    const sizeCode =
                        line.size_code != null && String(line.size_code).trim() !== ""
                            ? String(line.size_code).trim()
                            : "";
                    if (sizeCode !== "") {
                        row.size_code = sizeCode;
                    }
                    const sizeLabel =
                        line.size_label != null && String(line.size_label).trim() !== ""
                            ? String(line.size_label).trim()
                            : "";
                    if (sizeLabel !== "") {
                        row.size_label = sizeLabel;
                    }
                    return row;
                }),
                delivery_method: this.form.method,
                client:
                    clientId != null && clientId > 0
                        ? {
                              kind: "client",
                              id: clientId,
                              name: this.form.name.trim() || null,
                              phone: this.form.phone.trim() || null,
                          }
                        : {
                              kind: "guest",
                              name: this.form.name.trim() || null,
                              phone: this.form.phone.trim() || null,
                          },
                payment_method: this.form.payment_method,
                change_from_rubles: null,
                gift_product_id: giftProductId,
                complement_selections: Object.entries(this.complementSelections ?? {})
                    .map(([productId, quantity]) => ({
                        product_id: Number(productId),
                        quantity: Math.max(0, Number(quantity) || 0),
                    }))
                    .filter((row) => Number.isFinite(row.product_id) && row.product_id > 0),
                scheduled_at: this.form.scheduled_at.trim() || null,
                address: null,
            };

            if (this.form.method === "courier") {
                body.address = {
                    street: this.form.street.trim(),
                    house: this.form.house.trim(),
                    entrance: this.form.entrance.trim() || null,
                    floor: this.form.floor.trim() || null,
                    apartment: this.form.apartment.trim() || null,
                    // Workspace не пишет comment к адресу (паритет public → OrderNote).
                    comment: null,
                    lat: this.form.lat === "" ? null : Number(this.form.lat),
                    lng: this.form.lng === "" ? null : Number(this.form.lng),
                };
            }

            return body;
        },
    },
});
