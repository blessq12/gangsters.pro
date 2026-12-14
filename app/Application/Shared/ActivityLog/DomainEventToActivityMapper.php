<?php

namespace App\Application\Shared\ActivityLog;

use App\Domain\Core\Delivery\Event\OrderAddedToRoute;
use App\Domain\Core\Delivery\Event\RouteSheetTaken;
use App\Domain\Core\Delivery\Event\RouteStopSettled;
use App\Domain\Core\Order\Event\OrderAdminEdited;
use App\Domain\Core\Order\Event\OrderCancelled;
use App\Domain\Core\Order\Event\OrderConfirmed;
use App\Domain\Core\Order\Event\OrderLinesChanged;
use App\Domain\Core\Order\Event\OrderNoteAdded;
use App\Domain\Core\Order\Event\OrderPickedUp;
use App\Domain\Core\Order\Event\OrderPlaced;
use App\Domain\Core\Order\Event\OrderStatusChanged;
use App\Domain\Core\Production\Event\KitchenTicketCompleted;
use App\Domain\Core\Production\Event\KitchenTicketStarted;
use DateTimeImmutable;

/**
 * Strategy: domain event → ActivityEntry (или null, если вне каталога v1).
 */
final class DomainEventToActivityMapper
{
    public function map(object $event): ?ActivityEntry
    {
        return match (true) {
            $event instanceof OrderPlaced => $this->orderPlaced($event),
            $event instanceof OrderConfirmed => $this->orderConfirmed($event),
            $event instanceof OrderStatusChanged => $this->orderStatusChanged($event),
            $event instanceof OrderLinesChanged => $this->orderLinesChanged($event),
            $event instanceof OrderAdminEdited => $this->orderAdminEdited($event),
            $event instanceof OrderCancelled => $this->orderCancelled($event),
            $event instanceof OrderPickedUp => $this->orderPickedUp($event),
            $event instanceof OrderNoteAdded => $this->orderNoteAdded($event),
            $event instanceof KitchenTicketStarted => $this->ticketStarted($event),
            $event instanceof KitchenTicketCompleted => $this->ticketCompleted($event),
            $event instanceof OrderAddedToRoute => $this->addedToRoute($event),
            $event instanceof RouteSheetTaken => null, // разворачивается в per-order в listener
            $event instanceof RouteStopSettled => $this->stopSettled($event),
            default => null,
        };
    }

    /**
     * @return list<ActivityEntry>
     */
    public function mapMany(object $event): array
    {
        if ($event instanceof RouteSheetTaken) {
            return $this->routeTakenEntries($event);
        }

        $one = $this->map($event);

        return $one !== null ? [$one] : [];
    }

    private function orderPlaced(OrderPlaced $event): ActivityEntry
    {
        return $this->entry(
            subjectId: $event->orderId,
            action: 'order.placed',
            occurredAt: $event->occurredAt,
            summary: 'Заказ оформлен',
            actorEmployeeId: $event->actorEmployeeId,
            source: $event->actorEmployeeId !== null ? 'backoffice' : 'public',
            consequences: [
                'status' => $event->status,
                'branch_id' => $event->branchId,
            ],
            correlationId: sprintf('order.placed:%d', $event->orderId),
        );
    }

    private function orderConfirmed(OrderConfirmed $event): ActivityEntry
    {
        return $this->entry(
            subjectId: $event->orderId,
            action: 'order.confirmed',
            occurredAt: new DateTimeImmutable,
            summary: 'Заказ подтверждён',
            actorEmployeeId: $event->actorEmployeeId,
            source: 'backoffice',
            consequences: [
                'branch_id' => $event->branchId,
                'amount_kopecks' => $event->amountKopecks,
                'payment_method' => $event->paymentMethod,
            ],
            correlationId: sprintf('order.confirmed:%d', $event->orderId),
        );
    }

    private function orderStatusChanged(OrderStatusChanged $event): ActivityEntry
    {
        return $this->entry(
            subjectId: $event->orderId,
            action: 'order.status_changed',
            occurredAt: $event->occurredAt,
            summary: sprintf('Статус: %s → %s', $event->fromStatus, $event->status),
            actorEmployeeId: $event->actorEmployeeId,
            source: $event->actorEmployeeId !== null ? 'backoffice' : 'listener',
            before: ['status' => $event->fromStatus],
            after: ['status' => $event->status],
            consequences: ['status' => $event->status],
            correlationId: sprintf(
                'order.status_changed:%d:%s:%s:%s',
                $event->orderId,
                $event->fromStatus,
                $event->status,
                $event->occurredAt->format('Y-m-d\TH:i:s.u'),
            ),
        );
    }

    private function orderLinesChanged(OrderLinesChanged $event): ActivityEntry
    {
        $count = count($event->productionLines) + count($event->packingComplements);

        return $this->entry(
            subjectId: $event->orderId,
            action: 'order.lines_changed',
            occurredAt: new DateTimeImmutable,
            summary: sprintf('Состав изменён (%d поз.)', $count),
            actorType: ActivityEntry::ACTOR_SYSTEM,
            source: 'listener',
            consequences: [
                'production_lines_count' => count($event->productionLines),
                'packing_complements_count' => count($event->packingComplements),
                'grand_total_kopecks' => $event->grandTotalKopecks,
            ],
        );
    }

    private function orderAdminEdited(OrderAdminEdited $event): ActivityEntry
    {
        $fields = array_values(array_map(
            static fn (array $row): string => (string) $row['field'],
            $event->changes,
        ));

        return $this->entry(
            subjectId: $event->orderId,
            action: 'order.admin_updated',
            occurredAt: $event->occurredAt,
            summary: $fields === []
                ? 'Админ-правка заказа'
                : 'Админ-правка: '.implode(', ', $fields),
            actorEmployeeId: $event->actorEmployeeId,
            source: 'backoffice',
            changes: $event->changes,
            correlationId: sprintf(
                'order.admin_updated:%d:%s',
                $event->orderId,
                $event->occurredAt->format('Y-m-d\TH:i:s.u'),
            ),
        );
    }

    private function orderCancelled(OrderCancelled $event): ActivityEntry
    {
        return $this->entry(
            subjectId: $event->orderId,
            action: 'order.cancelled',
            occurredAt: new DateTimeImmutable,
            summary: sprintf('Заказ отменён (было: %s)', $event->fromStatus),
            actorEmployeeId: $event->actorEmployeeId,
            source: $event->actorEmployeeId !== null ? 'backoffice' : 'listener',
            before: ['status' => $event->fromStatus],
            after: ['status' => 'cancelled'],
            consequences: [
                'amount_kopecks' => $event->amountKopecks,
                'payment_method' => $event->paymentMethod,
            ],
            correlationId: sprintf('order.cancelled:%d', $event->orderId),
        );
    }

    private function orderPickedUp(OrderPickedUp $event): ActivityEntry
    {
        return $this->entry(
            subjectId: $event->orderId,
            action: 'order.picked_up',
            occurredAt: new DateTimeImmutable,
            summary: 'Самовывоз выдан',
            actorEmployeeId: $event->actorEmployeeId,
            source: $event->actorEmployeeId !== null ? 'backoffice' : 'listener',
            consequences: [
                'amount_kopecks' => $event->amountKopecks,
                'payment_method' => $event->paymentMethod,
            ],
            correlationId: sprintf('order.picked_up:%d', $event->orderId),
        );
    }

    private function orderNoteAdded(OrderNoteAdded $event): ActivityEntry
    {
        $noteId = isset($event->note['id']) ? (int) $event->note['id'] : 0;
        $source = isset($event->note['source']) ? (string) $event->note['source'] : 'staff';

        return $this->entry(
            subjectId: $event->orderId,
            action: 'order.note_added',
            occurredAt: $event->occurredAt,
            summary: 'Добавлена заметка',
            actorEmployeeId: $event->actorEmployeeId,
            source: 'backoffice',
            consequences: [
                'note_id' => $noteId > 0 ? $noteId : null,
                'note_source' => $source,
            ],
            meta: ['branch_id' => $event->branchId],
            correlationId: $noteId > 0
                ? sprintf('order.note_added:%d:%d', $event->orderId, $noteId)
                : null,
        );
    }

    private function ticketStarted(KitchenTicketStarted $event): ActivityEntry
    {
        return $this->entry(
            subjectId: $event->orderId,
            action: 'production.ticket_started',
            occurredAt: $event->startedAt,
            summary: 'Кухня взяла в работу',
            actorEmployeeId: $event->employeeId,
            source: 'backoffice',
            consequences: ['ticket_id' => $event->ticketId],
            correlationId: sprintf('production.ticket_started:%d:%d', $event->orderId, $event->ticketId),
        );
    }

    private function ticketCompleted(KitchenTicketCompleted $event): ActivityEntry
    {
        return $this->entry(
            subjectId: $event->orderId,
            action: 'production.ticket_completed',
            occurredAt: $event->completedAt,
            summary: 'Кухня завершила',
            actorEmployeeId: $event->employeeId,
            source: 'backoffice',
            consequences: ['ticket_id' => $event->ticketId],
            correlationId: sprintf('production.ticket_completed:%d:%d', $event->orderId, $event->ticketId),
        );
    }

    private function addedToRoute(OrderAddedToRoute $event): ActivityEntry
    {
        return $this->entry(
            subjectId: $event->orderId,
            action: 'delivery.added_to_route',
            occurredAt: new DateTimeImmutable,
            summary: 'Заказ добавлен в маршрутный лист',
            actorType: ActivityEntry::ACTOR_SYSTEM,
            source: 'listener',
            consequences: ['route_sheet_id' => $event->routeSheetId],
            meta: ['route_sheet_id' => $event->routeSheetId],
            correlationId: sprintf(
                'delivery.added_to_route:%d:%d',
                $event->orderId,
                $event->routeSheetId,
            ),
        );
    }

    /**
     * @return list<ActivityEntry>
     */
    private function routeTakenEntries(RouteSheetTaken $event): array
    {
        $entries = [];
        foreach ($event->orderIds as $orderId) {
            $orderId = (int) $orderId;
            if ($orderId < 1) {
                continue;
            }
            $entries[] = $this->entry(
                subjectId: $orderId,
                action: 'delivery.route_taken',
                occurredAt: new DateTimeImmutable,
                summary: 'Маршрут взят курьером',
                actorEmployeeId: $event->actorEmployeeId,
                source: 'backoffice',
                consequences: [
                    'route_sheet_id' => $event->routeSheetId,
                    'courier_id' => $event->courierId,
                ],
                meta: ['route_sheet_id' => $event->routeSheetId],
                correlationId: sprintf(
                    'delivery.route_taken:%d:%d',
                    $orderId,
                    $event->routeSheetId,
                ),
            );
        }

        return $entries;
    }

    private function stopSettled(RouteStopSettled $event): ActivityEntry
    {
        $outcomeLabel = match ($event->outcome) {
            RouteStopSettled::OUTCOME_DELIVERED => 'доставлено',
            RouteStopSettled::OUTCOME_WRITTEN_OFF => 'списано',
            default => $event->outcome,
        };

        return $this->entry(
            subjectId: $event->orderId,
            action: 'delivery.stop_settled',
            occurredAt: new DateTimeImmutable,
            summary: 'Остановка закрыта: '.$outcomeLabel,
            actorEmployeeId: $event->authorEmployeeId,
            source: 'backoffice',
            consequences: [
                'outcome' => $event->outcome,
                'payment_method' => $event->paymentMethod,
                'reason' => $event->reason,
            ],
            meta: ['route_sheet_id' => $event->routeSheetId],
            correlationId: sprintf(
                'delivery.stop_settled:%d:%d:%s',
                $event->orderId,
                $event->routeSheetId,
                $event->outcome,
            ),
        );
    }

    /**
     * @param  list<array{field: string, old: mixed, new: mixed}>|null  $changes
     * @param  array<string, mixed>|null  $consequences
     * @param  array<string, mixed>|null  $meta
     */
    private function entry(
        int $subjectId,
        string $action,
        DateTimeImmutable $occurredAt,
        string $summary,
        ?int $actorEmployeeId = null,
        ?string $actorType = null,
        ?string $source = null,
        mixed $before = null,
        mixed $after = null,
        ?array $changes = null,
        ?array $consequences = null,
        ?array $meta = null,
        ?string $correlationId = null,
    ): ActivityEntry {
        $resolvedActorType = $actorType;
        $resolvedActorId = null;
        if ($actorEmployeeId !== null && $actorEmployeeId > 0) {
            $resolvedActorType = ActivityEntry::ACTOR_EMPLOYEE;
            $resolvedActorId = $actorEmployeeId;
        } elseif ($resolvedActorType === null) {
            $resolvedActorType = ActivityEntry::ACTOR_SYSTEM;
        }

        $payload = ['summary' => $summary];
        if ($before !== null) {
            $payload['before'] = $before;
        }
        if ($after !== null) {
            $payload['after'] = $after;
        }
        if ($changes !== null) {
            $payload['changes'] = $changes;
        }
        if ($consequences !== null) {
            $payload['consequences'] = $consequences;
        }
        if ($meta !== null) {
            $payload['meta'] = $meta;
        }

        return new ActivityEntry(
            subjectType: ActivityEntry::SUBJECT_ORDER,
            subjectId: $subjectId,
            action: $action,
            occurredAt: $occurredAt,
            payload: $payload,
            actorType: $resolvedActorType,
            actorId: $resolvedActorId,
            source: $source,
            correlationId: $correlationId,
        );
    }
}
