/**
 * Политика toast vs sync для ops-realtime.
 * Sync всегда через emit; toast — только при shouldShowOpsToast.
 *
 * Целевая матрица role → Echo channels (выровнено с routes/channels.php + WebPush):
 *
 * | role            | channels              | toast audience   | push (silent=false)        |
 * |-----------------|-----------------------|------------------|----------------------------|
 * | administrator   | ops, notes            | administrator    | audience administrator     |
 * | owner           | ops, notes            | administrator    | audience administrator     |
 * | kitchen         | kitchen, notes        | kitchen          | audience kitchen           |
 * | packing*        | ops, notes            | administrator    | как admin (отдельной роли нет) |
 * | courier         | delivery, notes       | courier          | recipient_employee_id      |
 *
 * * packing — экраны admin/owner на ops (packing.* → audience administrator, silent).
 * Кросс-subscribe (admin→kitchen, kitchen→ops) запрещён: kitchen-only не течёт к admin
 * без роли kitchen; list sync kitchen↔ops — poll fallback / L10.
 */

/**
 * @param {string|null|undefined} role
 * @returns {'administrator'|'kitchen'|'courier'|null}
 */
export function audienceForRole(role) {
    switch (role) {
        case "administrator":
        case "owner":
            return "administrator";
        case "kitchen":
            return "kitchen";
        case "courier":
            return "courier";
        default:
            return null;
    }
}

/**
 * Каналы Echo по активной роли (+ notes). Без кросс-subscribe чужих kind.
 * @param {string|null|undefined} role
 * @returns {Array<'ops'|'kitchen'|'delivery'|'notes'>}
 */
export function channelKindsForRole(role) {
    switch (role) {
        case "administrator":
        case "owner":
            return ["ops", "notes"];
        case "kitchen":
            return ["kitchen", "notes"];
        case "courier":
            return ["delivery", "notes"];
        default:
            return [];
    }
}

/**
 * Toast-фильтр. Вызывать после emitOpsNotification.
 * @param {{
 *   payload: Record<string, unknown>,
 *   role: string|null|undefined,
 *   selfEmployeeId: number,
 * }} args
 * @returns {boolean}
 */
export function shouldShowOpsToast({ payload, role, selfEmployeeId }) {
    if (!payload || typeof payload !== "object") {
        return false;
    }
    if (payload.silent === true) {
        return false;
    }

    const expected = audienceForRole(role);
    if (expected == null || String(payload.audience || "") !== expected) {
        return false;
    }

    const selfId = Number(selfEmployeeId);
    const actorId = Number(payload.actor_employee_id);
    if (Number.isFinite(actorId) && actorId > 0 && actorId === selfId) {
        return false;
    }

    const recipientId = Number(payload.recipient_employee_id);
    if (Number.isFinite(recipientId) && recipientId > 0 && recipientId !== selfId) {
        return false;
    }

    return true;
}
