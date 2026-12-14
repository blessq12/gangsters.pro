import { request } from "../http/transport.js";

/**
 * Owner analytics v1 за закрытый срез периода.
 *
 * @param {{
 *   period: 'yesterday'|'last_week'|'last_month'|'quarter',
 *   branch_id?: number|string,
 * }} query
 */
export function getOwnerAnalyticsSummary(query) {
    const params = new URLSearchParams();
    params.set("period", query.period);
    if (query.branch_id) {
        params.set("branch_id", String(query.branch_id));
    }
    return request("GET", `/analytics/summary?${params.toString()}`);
}
