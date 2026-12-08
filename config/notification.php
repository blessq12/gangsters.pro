<?php

use App\Application\Notification\Listener\NotifyOnDomainEvent;
use App\Domain\Core\Delivery\Event\OrderAddedToRoute;
use App\Domain\Core\Delivery\Event\RouteSheetTaken;
use App\Domain\Core\Delivery\Event\RouteStopSettled;
use App\Domain\Core\Order\Event\OrderCancelled;
use App\Domain\Core\Order\Event\OrderConfirmed;
use App\Domain\Core\Order\Event\OrderLinesChanged;
use App\Domain\Core\Order\Event\OrderNoteAdded;
use App\Domain\Core\Order\Event\OrderPlaced;
use App\Domain\Core\Production\Event\KitchenTicketCompleted;
use App\Domain\Core\Production\Event\KitchenTicketLineDone;
use App\Domain\Core\Production\Event\KitchenTicketLinePacked;
use App\Domain\Core\Production\Event\KitchenTicketStarted;

/**
 * Единственная матрица staff-notify (realtime + webpush).
 * Аналог domain_events, отдельно от write-цепочек.
 * Чужие BC не вызывают Notification напрямую — только Domain Events → сюда.
 *
 * Audience → channel kind (NotificationMessage::realtimeChannelKind):
 * administrator→ops, kitchen→kitchen, courier→delivery, notes→notes.
 * Кто join'ит kind: FE opsToastPolicy.channelKindsForRole + routes/channels.php
 * (admin/owner: ops+notes; kitchen: kitchen+notes; courier: delivery+notes).
 * Packing-экраны = admin на ops (отдельной staff-роли packing нет).
 *
 * @return array{
 *     listen: array<class-string, list<class-string>>
 * }
 */
return [
    'listen' => [
        OrderPlaced::class => [
            NotifyOnDomainEvent::class,
        ],
        OrderConfirmed::class => [
            NotifyOnDomainEvent::class,
        ],
        OrderLinesChanged::class => [
            NotifyOnDomainEvent::class,
        ],
        KitchenTicketStarted::class => [
            NotifyOnDomainEvent::class,
        ],
        KitchenTicketLineDone::class => [
            NotifyOnDomainEvent::class,
        ],
        KitchenTicketCompleted::class => [
            NotifyOnDomainEvent::class,
        ],
        KitchenTicketLinePacked::class => [
            NotifyOnDomainEvent::class,
        ],
        OrderAddedToRoute::class => [
            NotifyOnDomainEvent::class,
        ],
        RouteSheetTaken::class => [
            NotifyOnDomainEvent::class,
        ],
        RouteStopSettled::class => [
            NotifyOnDomainEvent::class,
        ],
        OrderCancelled::class => [
            NotifyOnDomainEvent::class,
        ],
        // OrderPickedUp: staff notify/push выключен (выдача самовывоза без order.picked_up).
        // Write MarkPaymentPaidOnOrderPickedUp остаётся в config/domain_events.php.
        OrderNoteAdded::class => [
            NotifyOnDomainEvent::class,
        ],
    ],
];
