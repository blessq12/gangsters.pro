import { request } from "../http/transport.js";

/**
 * @param {{
 *   from?: string,
 *   to?: string,
 * }} [query]
 */
export function getSlaSummary(query = {}) {
    const params = new URLSearchParams();
    if (query.from) {
        params.set("from", query.from);
    }
    if (query.to) {
        params.set("to", query.to);
    }
    const qs = params.toString();
    return request("GET", `/analytics/sla-summary${qs ? `?${qs}` : ""}`);
}
