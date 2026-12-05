# Ops list-sync Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Backoffice листинги заказов / производства / доставки обновляются по ops-realtime без F5; toast-матрица и Web Push не смешиваются.

**Architecture:** Observer-шина `opsRealtimeBus` всегда получает payload (sync). Toast в `useOpsRealtime` — отдельно, с audience↔role фильтром. Экраны подключаются через Facade `useOpsListSync` (debounce + Strategy match). Каналы Echo расширены; backend fan-out не возвращаем. Poll оставляем как fallback с большим интервалом.

**Tech Stack:** Vue 3 composables, Pinia auth, Echo/Reverb, PHPUnit mapper tests, `node:test` для JS helpers.

## Global Constraints

- Toast: одна audience; actor без toast; recipient для courier; silent без banner.
- Sync шире toast; актор обновляет список.
- Public не трогать. Notes-канал и ShellLayout notes оставить.
- Не трогать Web Push / logout revoke в этих коммитах.
- Коммиты: фаза 1 → 2–3 → 4.
- Spec: `docs/superpowers/specs/2026-12-05-ops-list-sync-design.md`

---

## File map

| File | Role |
|---|---|
| `apps/backoffice/shell/realtime/opsToastPolicy.js` | Pure: `channelKindsForRole`, `shouldShowOpsToast` |
| `apps/backoffice/shell/realtime/opsToastPolicy.test.js` | node:test |
| `apps/backoffice/shell/composables/useOpsRealtime.js` | Wire policy + emit always |
| `apps/backoffice/shell/composables/useOpsListSync.js` | Facade debounce sync |
| `apps/backoffice/shell/composables/useOpsListSync.test.js` | match/debounce unit (без Vue если возможно через export helpers) |
| Screens + ShellTopbar | Replace hand-rolled `onOpsNotification` |
| Queue/Deliveries poll | 90s |
| Mapper PHPUnit | Regression only (no fan-out) |

---

### Task 1: Toast/sync policy + channelKinds (фаза 1)

**Files:**
- Create: `apps/backoffice/shell/realtime/opsToastPolicy.js`
- Create: `apps/backoffice/shell/realtime/opsToastPolicy.test.js`
- Modify: `apps/backoffice/shell/composables/useOpsRealtime.js`
- Test: PHPUnit mapper (regression run)

**Interfaces:**
- Produces: `channelKindsForRole(role): Array<'ops'|'kitchen'|'delivery'|'notes'>`
- Produces: `shouldShowOpsToast({ payload, role, selfEmployeeId }): boolean`
- Produces: `audienceForRole(role): 'administrator'|'kitchen'|'courier'|null`

- [ ] **Step 1: Write failing tests for policy**

```js
// apps/backoffice/shell/realtime/opsToastPolicy.test.js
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
    it("emit-path: silent → нет toast", () => {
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
    it("kitchen не тостит administrator audience (sync-only на ops)", () => {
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
    it("courier: recipient чужой → нет", () => {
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

describe("audienceForRole", () => {
    it("маппит роли", () => {
        assert.equal(audienceForRole("administrator"), "administrator");
        assert.equal(audienceForRole("owner"), "administrator");
        assert.equal(audienceForRole("kitchen"), "kitchen");
        assert.equal(audienceForRole("courier"), "courier");
        assert.equal(audienceForRole("x"), null);
    });
});
```

- [ ] **Step 2: Run tests — expect FAIL (module missing)**

Run: `node --test apps/backoffice/shell/realtime/opsToastPolicy.test.js`

- [ ] **Step 3: Implement `opsToastPolicy.js`**

```js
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
 * @param {string|null|undefined} role
 * @returns {Array<'ops'|'kitchen'|'delivery'|'notes'>}
 */
export function channelKindsForRole(role) {
    switch (role) {
        case "administrator":
        case "owner":
            return ["ops", "kitchen", "delivery", "notes"];
        case "kitchen":
            return ["kitchen", "ops", "notes"];
        case "courier":
            return ["delivery", "notes"];
        default:
            return [];
    }
}

/**
 * Toast-фильтр. Sync идёт отдельно через emit до этого вызова.
 * @param {{ payload: Record<string, unknown>, role: string|null|undefined, selfEmployeeId: number }} args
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
```

- [ ] **Step 4: Wire `useOpsRealtime.js`**

- Import policy helpers; remove local `channelKindsForRole`.
- `onPayload`: always `emitOpsNotification(payload)`; if `!shouldShowOpsToast(...)` return; else existing toast.success/error.

- [ ] **Step 5: Run JS + PHPUnit mapper**

```bash
node --test apps/backoffice/shell/realtime/opsToastPolicy.test.js
php artisan test --filter=DomainEventToOpsNotificationMapperTest
```

- [ ] **Step 6: Commit фазы 1**

```bash
git add apps/backoffice/shell/realtime/opsToastPolicy.js \
  apps/backoffice/shell/realtime/opsToastPolicy.test.js \
  apps/backoffice/shell/composables/useOpsRealtime.js
git commit -m "$(cat <<'EOF'
Развести ops toast и sync: каналы по роли + audience-фильтр toast.

EOF
)"
```

---

### Task 2: `useOpsListSync` (фаза 2)

**Files:**
- Create: `apps/backoffice/shell/composables/useOpsListSync.js`
- Create: `apps/backoffice/shell/realtime/opsListMatch.js` (pure match helpers + tests)
- Create: `apps/backoffice/shell/realtime/opsListMatch.test.js`

**Interfaces:**
- Consumes: `onOpsNotification` from `opsRealtimeBus.js`
- Produces: `useOpsListSync({ match, onSync, debounceMs?: number }): { stop: () => void }`
- Produces match helpers used by screens (optional shared predicates)

- [ ] **Step 1: Tests for match helpers**

```js
// examples
matchLiveOrders({ context: "kitchen", type: "x" }) === true
matchPacking({ type: "kitchen.ticket_completed" }) === true
matchQueue({ type: "order.confirmed.kitchen" }) === true
matchDeliveries({ type: "delivery.stop_settled", context: "orders" }) === true
```

- [ ] **Step 2: Implement `opsListMatch.js` + `useOpsListSync.js`**

```js
import { onMounted, onUnmounted } from "vue";
import { onOpsNotification } from "../realtime/opsRealtimeBus.js";

export function useOpsListSync({ match, onSync, debounceMs = 400 }) {
    /** @type {null | (() => void)} */
    let stopSub = null;
    /** @type {ReturnType<typeof setTimeout>|null} */
    let timer = null;

    function flush() {
        timer = null;
        onSync();
    }

    function onPayload(payload) {
        if (!match(payload)) {
            return;
        }
        if (timer != null) {
            clearTimeout(timer);
        }
        timer = setTimeout(flush, debounceMs);
    }

    function stop() {
        stopSub?.();
        stopSub = null;
        if (timer != null) {
            clearTimeout(timer);
            timer = null;
        }
    }

    onMounted(() => {
        stopSub = onOpsNotification(onPayload);
    });
    onUnmounted(stop);

    return { stop };
}
```

- [ ] **Step 3: Run node tests, commit together with Task 3 OR keep uncommitted until screens wired**

Prefer: wire screens in Task 3 same commit (фаза 2–3).

---

### Task 3: Screens (фаза 3)

**Files modify:**
- `LiveOrdersScreen.vue` — `useOpsListSync` + `matchLiveOrders`
- `PackingScreen.vue` — `matchPacking`
- `ShellTopbar.vue` — `matchTopbarReady`
- `QueueScreen.vue` — `matchQueue`
- `TicketScreen.vue` — order_id match
- `ProductionReadScreen.vue` — `matchQueue`
- `LogisticsScreen.vue` — `matchLogistics`
- `RouteSheetAssembleScreen.vue` — `matchAssembleReady`
- `DeliveriesScreen.vue` — `matchDeliveries`
- `CourierRouteSheetScreen.vue` — route_sheet_id match

- [ ] Replace `onOpsNotification` hand wiring with `useOpsListSync({ match, onSync: () => load(...) })`
- [ ] Ticket/CourierRouteSheet: match closure over current id
- [ ] Commit фазы 2–3

```bash
git commit -m "$(cat <<'EOF'
Подключить useOpsListSync к ops-листингам заказов, кухни и доставки.

EOF
)"
```

---

### Task 4: Poll (фаза 4)

**Files:**
- `QueueScreen.vue` — `POLL_MS = 90_000`
- `DeliveriesScreen.vue` — `POLL_MS = 90_000`
- ShellTopbar — оставить 60s

- [ ] Change intervals only; do not remove poll
- [ ] Commit

```bash
git commit -m "$(cat <<'EOF'
Увеличить poll fallback Queue/Deliveries до 90s после realtime sync.

EOF
)"
```

---

### Task 5: Verify

- [ ] `node --test apps/backoffice/shell/realtime/*.test.js`
- [ ] `php artisan test --filter=DomainEventToOpsNotificationMapperTest`
- [ ] Manual checklist from spec (two browsers) — note for human

---

## Out of scope (enforce)

- Web Push, VAPID, `useWebPush`, SW push handlers
- Public app
- Mapper silent dual-audience (unless acceptance finds a hole)
- Fan-out in `broadcastChannels`
