import { request } from "../http/transport.js";

/**
 * Кухня to-be (станции/единицы). Prefix: /production/kitchen/...
 * Flag OFF → 404 code kitchen_tobe_disabled.
 */

/**
 * @param {{
 *   branch_id: number|string,
 *   station_id: number|string,
 *   category: "ordinary"|"hot"|"cutter",
 *   account_number: string
 * }} data
 */
export function claimStation(data) {
    return request("POST", "/production/kitchen/stations/claim", data);
}

/**
 * @param {{ branch_id: number|string, station_id: number|string }} data
 */
export function releaseStation(data) {
    return request("POST", "/production/kitchen/stations/release", data);
}

/**
 * @param {number|string} stationId
 * @param {{ branch_id: number|string, category?: string }} query
 */
export function getStationBoard(stationId, query) {
    const params = new URLSearchParams({ branch_id: String(query.branch_id) });
    if (query.category) {
        params.set("category", String(query.category));
    }
    return request("GET", `/production/kitchen/stations/${stationId}/board?${params}`);
}

/**
 * @param {{
 *   branch_id: number|string,
 *   station_id: number|string,
 *   category?: string
 * }} query
 */
export function getKitchenQueue(query) {
    const params = new URLSearchParams({
        branch_id: String(query.branch_id),
        station_id: String(query.station_id),
    });
    if (query.category) {
        params.set("category", String(query.category));
    }
    return request("GET", `/production/kitchen/queue?${params}`);
}

/**
 * @param {number|string} orderId
 * @param {string} unitId
 * @param {number|string} stationId
 */
export function markUnitCooked(orderId, unitId, stationId) {
    return request("POST", `/production/kitchen/orders/${orderId}/units/${encodeURIComponent(unitId)}/cooked`, {
        station_id: stationId,
    });
}

/**
 * @param {number|string} orderId
 * @param {string} unitId
 * @param {number|string} stationId
 */
export function markUnitPacked(orderId, unitId, stationId) {
    return request("POST", `/production/kitchen/orders/${orderId}/units/${encodeURIComponent(unitId)}/packed`, {
        station_id: stationId,
    });
}

/**
 * @param {number|string} branchId
 */
export function listKitchenOrders(branchId) {
    const params = new URLSearchParams({ branch_id: String(branchId) });
    return request("GET", `/production/kitchen/orders?${params}`);
}
