<?php

namespace App\Application\Notification\Mapper;

use App\Domain\Core\Delivery\Event\OrderAddedToRoute;
use App\Domain\Core\Delivery\Event\RouteSheetTaken;
use App\Domain\Core\Delivery\Event\RouteStopSettled;
use App\Domain\Core\Delivery\Routing\Repository\RouteSheetRepository;
use App\Domain\Core\Order\Event\OrderCancelled;
use App\Domain\Core\Order\Event\OrderConfirmed;
use App\Domain\Core\Order\Event\OrderLinesChanged;
use App\Domain\Core\Order\Event\OrderNoteAdded;
use App\Domain\Core\Order\Event\OrderPickedUp;
use App\Domain\Core\Order\Event\OrderPlaced;
use App\Domain\Core\Order\Event\OrderStatusChanged;
use App\Domain\Core\Order\Repository\OrderRepository;
use App\Domain\Core\Production\Event\KitchenTicketCompleted;
use App\Domain\Core\Production\Event\KitchenTicketLineDone;
use App\Domain\Core\Production\Event\KitchenTicketLinePacked;
use App\Domain\Core\Production\Event\KitchenTicketStarted;
use App\Domain\Core\Production\Repository\KitchenTicketRepository;
use App\Domain\Supporting\Notification\NotificationMessage;
use DateTimeImmutable;

/**
 * Domain Event → 0..1 NotificationMessage (одна аудитория, без fan-out).
 */
final class DomainEventToNotificationMapper
{
    public function __construct(
        private readonly OrderRepository $orders,
        private readonly KitchenTicketRepository $tickets,
        private readonly RouteSheetRepository $sheets,
    ) {}

    /**
     * @return list<NotificationMessage>
     */
    public function map(object $event): array
    {
        return match (true) {
            $event instanceof OrderPlaced => $this->orderPlaced($event),
            $event instanceof OrderConfirmed => $this->orderConfirmed($event),
            $event instanceof OrderStatusChanged => $this->orderStatusChanged($event),
            $event instanceof OrderLinesChanged => $this->orderLinesChanged($event),
            $event instanceof KitchenTicketStarted => $this->ticketStarted($event),
            $event instanceof KitchenTicketLineDone => $this->lineDone($event),
            $event instanceof KitchenTicketCompleted => $this->ticketCompleted($event),
            $event instanceof KitchenTicketLinePacked => $this->linePacked($event),
            $event instanceof OrderAddedToRoute => $this->orderAddedToRoute($event),
            $event instanceof RouteSheetTaken => $this->routeSheetTaken($event),
            $event instanceof RouteStopSettled => $this->routeStopSettled($event),
            $event instanceof OrderCancelled => $this->orderCancelled($event),
            $event instanceof OrderPickedUp => $this->orderPickedUp($event),
            $event instanceof OrderNoteAdded => $this->orderNoteAdded($event),
            default => [],
        };
    }

    /**
     * @return list<NotificationMessage>
     */
    private function orderPlaced(OrderPlaced $event): array
    {
        return [
            $this->make(
                context: 'orders',
                audience: 'administrator',
                type: 'order.placed',
                severity: 'info',
                title: 'Новый заказ',
                message: "Заказ #{$event->orderId} оформлен",
                branchId: $event->branchId,
                orderId: $event->orderId,
                occurredAt: $event->occurredAt,
                actorEmployeeId: $event->actorEmployeeId,
            ),
        ];
    }

    /**
     * @return list<NotificationMessage>
     */
    private function orderConfirmed(OrderConfirmed $event): array
    {
        return [
            $this->make(
                context: 'kitchen',
                audience: 'kitchen',
                type: 'order.confirmed.kitchen',
                severity: 'info',
                title: 'Новый тикет',
                message: "Заказ #{$event->orderId} попал на кухню",
                branchId: $event->branchId,
                orderId: $event->orderId,
                actorEmployeeId: $event->actorEmployeeId,
            ),
        ];
    }

    /**
     * Silent ops sync для LiveOrders (в т.ч. scheduler release confirmed_preorder → confirmed).
     * Domain уже пишет OrderStatusChanged; сюда — только BO realtime на канал ops.
     *
     * @return list<NotificationMessage>
     */
    private function orderStatusChanged(OrderStatusChanged $event): array
    {
        $branchId = $this->branchIdForOrder($event->orderId);
        if ($branchId === null) {
            return [];
        }

        return [
            $this->make(
                context: 'orders',
                audience: 'administrator',
                type: 'order.status_changed',
                severity: 'info',
                title: 'Статус заказа',
                message: "Заказ #{$event->orderId}: {$event->fromStatus} → {$event->status}",
                branchId: $branchId,
                orderId: $event->orderId,
                occurredAt: $event->occurredAt,
                silent: true,
                data: [
                    'from_status' => $event->fromStatus,
                    'status' => $event->status,
                    'number' => $event->number,
                ],
            ),
        ];
    }

    /**
     * @return list<NotificationMessage>
     */
    private function orderLinesChanged(OrderLinesChanged $event): array
    {
        $branchId = $this->branchIdForOrder($event->orderId);
        if ($branchId === null) {
            return [];
        }

        return [
            $this->make(
                context: 'kitchen',
                audience: 'kitchen',
                type: 'order.lines_changed',
                severity: 'info',
                title: 'Состав заказа',
                message: "Заказ #{$event->orderId}: позиции обновлены",
                branchId: $branchId,
                orderId: $event->orderId,
                silent: true,
            ),
        ];
    }

    /**
     * @return list<NotificationMessage>
     */
    private function ticketStarted(KitchenTicketStarted $event): array
    {
        $branchId = $this->branchIdForTicketOrder($event->orderId);
        if ($branchId === null) {
            return [];
        }

        return [
            $this->make(
                context: 'orders',
                audience: 'administrator',
                type: 'kitchen.ticket_started',
                severity: 'info',
                title: 'Тикет в работе',
                message: "Заказ #{$event->orderId}: тикет взят в работу",
                branchId: $branchId,
                orderId: $event->orderId,
                ticketId: $event->ticketId,
                actorEmployeeId: $event->employeeId,
                occurredAt: $event->startedAt,
            ),
        ];
    }

    /**
     * @return list<NotificationMessage>
     */
    private function lineDone(KitchenTicketLineDone $event): array
    {
        $branchId = $this->branchIdForTicketOrder($event->orderId);
        if ($branchId === null) {
            return [];
        }

        return [
            $this->make(
                context: 'kitchen',
                audience: 'kitchen',
                type: 'kitchen.line_done',
                severity: 'success',
                title: 'Позиция готова',
                message: "Заказ #{$event->orderId}: позиция отмечена готовой",
                branchId: $branchId,
                orderId: $event->orderId,
                ticketId: $event->ticketId,
                actorEmployeeId: $event->employeeId,
                occurredAt: $event->doneAt,
                silent: true,
                data: ['line_id' => $event->lineId],
            ),
        ];
    }

    /**
     * @return list<NotificationMessage>
     */
    private function ticketCompleted(KitchenTicketCompleted $event): array
    {
        $branchId = $this->branchIdForTicketOrder($event->orderId);
        if ($branchId === null) {
            return [];
        }

        return [
            $this->make(
                context: 'orders',
                audience: 'administrator',
                type: 'kitchen.ticket_completed',
                severity: 'success',
                title: 'Кухня закрыла тикет',
                message: "Заказ #{$event->orderId}: готов к сборке",
                branchId: $branchId,
                orderId: $event->orderId,
                ticketId: $event->ticketId,
                actorEmployeeId: $event->employeeId,
                occurredAt: $event->completedAt,
            ),
        ];
    }

    /**
     * @return list<NotificationMessage>
     */
    private function linePacked(KitchenTicketLinePacked $event): array
    {
        $branchId = $this->branchIdForTicketOrder($event->orderId);
        if ($branchId === null) {
            return [];
        }

        return [
            $this->make(
                context: 'packing',
                audience: 'administrator',
                type: $event->allLinesPacked ? 'packing.order_fully_packed' : 'packing.line_packed',
                severity: 'success',
                title: $event->allLinesPacked ? 'Заказ собран' : 'Позиция собрана',
                message: $event->allLinesPacked
                    ? "Заказ #{$event->orderId}: все позиции на месте"
                    : "Заказ #{$event->orderId}: позиция на месте",
                branchId: $branchId,
                orderId: $event->orderId,
                ticketId: $event->ticketId,
                actorEmployeeId: $event->employeeId,
                occurredAt: $event->packedAt,
                silent: true,
                data: ['line_id' => $event->lineId, 'all_lines_packed' => $event->allLinesPacked],
            ),
        ];
    }

    /**
     * @return list<NotificationMessage>
     */
    private function orderAddedToRoute(OrderAddedToRoute $event): array
    {
        $branchId = $this->branchIdForSheet($event->routeSheetId) ?? $this->branchIdForOrder($event->orderId);
        if ($branchId === null) {
            return [];
        }

        return [
            $this->make(
                context: 'delivery',
                audience: 'courier',
                type: 'delivery.order_added_to_route',
                severity: 'info',
                title: 'В маршрутный лист',
                message: "Заказ #{$event->orderId} добавлен в лист #{$event->routeSheetId}",
                branchId: $branchId,
                orderId: $event->orderId,
                routeSheetId: $event->routeSheetId,
                silent: true,
            ),
        ];
    }

    /**
     * @return list<NotificationMessage>
     */
    private function routeSheetTaken(RouteSheetTaken $event): array
    {
        $branchId = $this->branchIdForSheet($event->routeSheetId);
        if ($branchId === null) {
            return [];
        }

        return [
            $this->make(
                context: 'delivery',
                audience: 'courier',
                type: 'delivery.sheet_taken',
                severity: 'info',
                title: 'Лист у курьера',
                message: "Лист #{$event->routeSheetId} взят в доставку",
                branchId: $branchId,
                routeSheetId: $event->routeSheetId,
                actorEmployeeId: $event->actorEmployeeId,
                recipientEmployeeId: $event->courierId,
                data: ['order_ids' => $event->orderIds, 'courier_id' => $event->courierId],
            ),
        ];
    }

    /**
     * @return list<NotificationMessage>
     */
    private function routeStopSettled(RouteStopSettled $event): array
    {
        $branchId = $this->branchIdForSheet($event->routeSheetId) ?? $this->branchIdForOrder($event->orderId);
        if ($branchId === null) {
            return [];
        }

        $delivered = $event->outcome === RouteStopSettled::OUTCOME_DELIVERED;

        return [
            $this->make(
                context: 'orders',
                audience: 'administrator',
                type: 'delivery.stop_settled',
                severity: $delivered ? 'success' : 'info',
                title: $delivered ? 'Доставлен' : 'Списан',
                message: $delivered
                    ? "Заказ #{$event->orderId} доставлен"
                    : "Заказ #{$event->orderId} списан",
                branchId: $branchId,
                orderId: $event->orderId,
                routeSheetId: $event->routeSheetId,
                actorEmployeeId: $event->authorEmployeeId,
                silent: ! $delivered,
                data: ['outcome' => $event->outcome, 'reason' => $event->reason],
            ),
        ];
    }

    /**
     * @return list<NotificationMessage>
     */
    private function orderCancelled(OrderCancelled $event): array
    {
        $branchId = $this->branchIdForOrder($event->orderId);
        if ($branchId === null) {
            return [];
        }

        return [
            $this->make(
                context: 'orders',
                audience: 'administrator',
                type: 'order.cancelled',
                severity: 'error',
                title: 'Заказ отменён',
                message: "Заказ #{$event->orderId} отменён",
                branchId: $branchId,
                orderId: $event->orderId,
                silent: true,
                data: ['from_status' => $event->fromStatus],
            ),
        ];
    }

    /**
     * @return list<NotificationMessage>
     */
    private function orderPickedUp(OrderPickedUp $event): array
    {
        $branchId = $this->branchIdForOrder($event->orderId);
        if ($branchId === null) {
            return [];
        }

        return [
            $this->make(
                context: 'orders',
                audience: 'administrator',
                type: 'order.picked_up',
                severity: 'success',
                title: 'Выдан',
                message: "Заказ #{$event->orderId} выдан клиенту",
                branchId: $branchId,
                orderId: $event->orderId,
            ),
        ];
    }

    /**
     * @return list<NotificationMessage>
     */
    private function orderNoteAdded(OrderNoteAdded $event): array
    {
        if ($event->branchId < 1) {
            return [];
        }

        $body = trim((string) ($event->note['body'] ?? ''));
        $preview = $this->previewNoteBody($body);

        return [
            $this->make(
                context: 'orders',
                audience: 'notes',
                type: 'order.note_added',
                severity: 'info',
                title: 'Комментарий к заказу',
                message: $preview !== ''
                    ? "{$preview} · #{$event->orderId}"
                    : "Заказ #{$event->orderId}",
                branchId: $event->branchId,
                orderId: $event->orderId,
                actorEmployeeId: $event->actorEmployeeId,
                occurredAt: $event->occurredAt,
                data: ['note' => $event->note],
            ),
        ];
    }

    private function previewNoteBody(string $body, int $max = 100): string
    {
        if ($body === '') {
            return '';
        }

        if (mb_strlen($body) <= $max) {
            return $body;
        }

        return rtrim(mb_substr($body, 0, $max - 1)).'…';
    }

    private function branchIdForOrder(int $orderId): ?int
    {
        if ($orderId < 1) {
            return null;
        }
        $order = $this->orders->findById($orderId);
        $branchId = $order?->branchId();

        return $branchId !== null && $branchId > 0 ? $branchId : null;
    }

    private function branchIdForTicketOrder(int $orderId): ?int
    {
        if ($orderId < 1) {
            return null;
        }
        $ticket = $this->tickets->findByOrderId($orderId);
        if ($ticket !== null) {
            return $ticket->branchId();
        }

        return $this->branchIdForOrder($orderId);
    }

    private function branchIdForSheet(int $sheetId): ?int
    {
        if ($sheetId < 1) {
            return null;
        }
        $sheet = $this->sheets->findById($sheetId);

        return $sheet !== null ? $sheet->branchId() : null;
    }

    /**
     * @param  'orders'|'packing'|'kitchen'|'delivery'|'system'  $context
     * @param  'administrator'|'kitchen'|'courier'|'notes'  $audience
     * @param  'success'|'error'|'info'  $severity
     * @param  array<string, mixed>|null  $data
     */
    private function make(
        string $context,
        string $audience,
        string $type,
        string $severity,
        string $title,
        string $message,
        int $branchId,
        bool $silent = false,
        ?int $orderId = null,
        ?int $ticketId = null,
        ?int $routeSheetId = null,
        ?int $actorEmployeeId = null,
        ?int $recipientEmployeeId = null,
        ?DateTimeImmutable $occurredAt = null,
        ?array $data = null,
    ): NotificationMessage {
        return new NotificationMessage(
            id: bin2hex(random_bytes(8)),
            context: $context,
            type: $type,
            severity: $severity,
            title: $title,
            message: $message,
            branchId: $branchId,
            audience: $audience,
            silent: $silent,
            orderId: $orderId,
            ticketId: $ticketId,
            routeSheetId: $routeSheetId,
            actorEmployeeId: $actorEmployeeId,
            recipientEmployeeId: $recipientEmployeeId,
            occurredAt: $occurredAt ?? new DateTimeImmutable,
            data: $data,
        );
    }
}
