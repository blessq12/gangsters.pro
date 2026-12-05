# Ops list-sync (backoffice) — design

Дата: 2026-12-05  
Ветка: `develop`  
Цель: все ops-листинги (заказы / производство / доставка) обновляются без F5. Toast-матрицу не ломать.

## Инварианты (фаза 0)

- Toast: одна audience на сообщение; актор без toast; recipient для courier; `silent` без banner.
- Sync: шире toast; актор тоже обновляет свой список (`emit` до toast-фильтра).
- Public не трогать.
- Notes-канал и ShellLayout `order.note_added` оставить как есть.
- Backend: `broadcastChannels` без fan-out kitchen→ops (не возвращать).
- Не мешать с logout / Web Push регрессиями.

## Подход

Рекомендация (утверждено): расширить подписки Echo + toast-фильтр по audience; mapper без silent-копий в фазах 1–3.

Kitchen подписывается на `ops` (вариант A), чтобы ловить admin-origin sync без dual-message в mapper.

Silent-копии в mapper — только если после приёмки останется дырка (событие только на чужом канале, роль на него не подписана).

## Фаза 1 — Шина (toast ≠ sync)

### `channelKindsForRole`

| Роль | Каналы |
|---|---|
| `administrator` \| `owner` | `ops`, `kitchen`, `delivery`, `notes` |
| `kitchen` | `kitchen`, `ops`, `notes` |
| `courier` | `delivery`, `notes` |

Файл: `apps/backoffice/shell/composables/useOpsRealtime.js`.

### `onPayload`

1. Всегда `emitOpsNotification(payload)` — sync для всех слушателей шины.
2. Toast только если:
   - `silent !== true`;
   - actor ≠ self;
   - recipient: если задан — только self;
   - **audience соответствует роли:**
     - `administrator` \| `owner` ← audience `administrator`
     - `kitchen` ← audience `kitchen`
     - `courier` ← audience `courier`
3. Notes toast не через ops-banner; notes flow в ShellLayout без изменений.

### Backend

Mapper / `OpsNotificationMessage::broadcastChannels` — без изменений в фазе 1 (одна audience → один канал).

### Тесты фазы 1

- Unit mapper: audience / silent без регрессии toast-матрицы.
- Покрыть/зафиксировать toast audience-filter на фронте, если в репо есть/добавляется unit на composable; иначе — ручная приёмка матрицы.

## Фаза 2 — `useOpsListSync`

Файл: `apps/backoffice/shell/composables/useOpsListSync.js`

```text
useOpsListSync({ match, onSync, debounceMs = 400 })
```

- Подписка на `onOpsNotification` в lifecycle экрана.
- Если `match(payload)` → debounce 300–500ms (default 400) → `onSync()`.
- `match` — чистая функция: `context` и/или `type` (exact / prefix / list).
- Возвращает `stop()`; рукописные `stopOps` на листингах заменить этим composable.
- ShellLayout notes **не** переводить на `useOpsListSync`.

Паттерны: Facade (единая точка sync), Strategy (`match` per screen), Observer (шина).

## Фаза 3 — Экраны

| Экран | match |
|---|---|
| LiveOrdersScreen | context `orders` \| `packing` \| `delivery` \| `kitchen` **или** type prefix `order.` \| `kitchen.` \| `packing.` \| `delivery.` |
| PackingScreen | context `packing` **или** type `kitchen.ticket_completed*` **или** `packing.*` |
| ShellTopbar ready | packing / `ticket_completed` / `fully_packed` (как сейчас, через sync) |
| QueueScreen | context `kitchen` **или** type ∈ `order.confirmed.kitchen`, `order.lines_changed`, `kitchen.ticket_*`, `kitchen.line_done`, `order.cancelled` |
| TicketScreen | reload если `payload.order_id === current` и type ∈ `kitchen.line_done`, `order.lines_changed` (notes / `order.note_added` — опционально в реализации) |
| ProductionReadScreen | тот же match, что Queue |
| LogisticsScreen | type `delivery.*` **или** `packing.order_fully_packed` **или** `order.cancelled` / `order.picked_up` |
| RouteSheetAssembleScreen | reload ready на `packing.order_fully_packed` / `kitchen.ticket_completed` / `order.cancelled` |
| DeliveriesScreen | type prefix `delivery.` (включая `delivery.stop_settled`) — match по type даже если context не `delivery` |
| CourierRouteSheetScreen | reload sheet если `route_sheet_id` совпал и type ∈ `delivery.sheet_taken`, `delivery.stop_settled`, `order.note_added` |

Актор: toast нет, список обновляется.

## Фаза 4 — Poll

После рабочего sync:

| Место | Сейчас | Цель |
|---|---|---|
| QueueScreen | 20s | 90s |
| DeliveriesScreen | 30s | 90s |
| ShellTopbar ready | 60s | оставить / не вырезать |

- Poll не удалять вслепую в том же PR без проверки.
- Предпочтительно: интервал 90s; опционально `VITE_OPS_POLL_FALLBACK` (если `false` — poll off) — включать выключение только после ручной приёмки sync.
- В коммите фазы 4: сначала поднять интервал до 90s; hard-off за флагом — если явно решим в реализации.

## Коммиты

1. Фаза 1 — шина: каналы + toast audience filter (+ тесты матрицы).
2. Фазы 2–3 — `useOpsListSync` + экраны / Topbar.
3. Фаза 4 — poll interval / flag.

Не смешивать с logout / webpush.

## Приёмка

### Unit

- Mapper: audience / silent без регрессии toast-матрицы.

### Ручной (два браузера, один `branch_id`)

1. Public create → LiveOrders без F5.
2. Confirm → Queue kitchen + LiveOrders status.
3. Start/complete ticket → LiveOrders + Packing/ready badge; Queue обновляется.
4. Fully packed → Assemble + Logistics.
5. Take sheet → Deliveries у курьера + Logistics у admin.
6. Settle delivered → LiveOrders + Logistics + лист курьера.
7. Актор не видит свой toast, но видит обновление списка.

## Out of scope

- Public frontend.
- Изменение смысла notes / Web Push / logout revoke.
- Возврат fan-out в `broadcastChannels`.
- Silent dual-audience в mapper (только hotfix после дырки на приёмке).
