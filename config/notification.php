<?php

use App\Application\Client\Event\ClientPushDeliveryRequested;
use App\Application\Notification\Event\StaffPushDeliveryRequested;
use App\Application\Notification\Listener\NotifyOnDomainEvent;
use App\Domain\Core\Delivery\Event\OrderAddedToRoute;
use App\Domain\Core\Delivery\Event\RouteSheetTaken;
use App\Domain\Core\Delivery\Event\RouteStopSettled;
use App\Domain\Core\Order\Event\OrderCancelled;
use App\Domain\Core\Order\Event\OrderConfirmed;
use App\Domain\Core\Order\Event\OrderLinesChanged;
use App\Domain\Core\Order\Event\OrderNoteAdded;
use App\Domain\Core\Order\Event\OrderPlaced;
use App\Domain\Core\Order\Event\OrderStatusChanged;
use App\Domain\Core\Production\Event\KitchenTicketCompleted;
use App\Domain\Core\Production\Event\KitchenTicketLineDone;
use App\Domain\Core\Production\Event\KitchenTicketLinePacked;
use App\Domain\Core\Production\Event\KitchenTicketStarted;
use App\Infrastructure\Client\Listener\DeliverClientPushOnRequested;
use App\Infrastructure\Notification\Listener\DeliverStaffPushOnRequested;
use App\Shared\Queue\QueueName;

/**
 * Staff-notify матрица (realtime + webpush) + delivery bus.
 *
 * Domain listen: Domain Event → NotifyOnDomainEvent (SYNC в HTTP вместе с write).
 * Phase 1 realtime: sync RealtimeNotifierPort (ShouldBroadcastNow) — BO list latency.
 * Phase 1 push: NotifyOnDomainEvent → StaffPushDeliveryRequested → queued listener queue=push.
 *
 * Очереди (канон App\Shared\Queue\QueueName): push, realtime, mail, sms, default.
 * realtime/mail/sms — зарезервированы; listener'ы mail/sms — позже.
 *
 * Worker:
 *   php artisan queue:work database --queue=push,realtime,mail,sms,default
 *
 * @return array{
 *     listen: array<class-string, list<class-string>>,
 *     delivery_listen: array<class-string, list<class-string>>,
 *     queues: list<string>
 * }
 */
return [
    'queues' => array_map(
        static fn (QueueName $q): string => $q->value,
        QueueName::cases(),
    ),

    'listen' => [
        OrderPlaced::class => [
            NotifyOnDomainEvent::class,
        ],
        OrderConfirmed::class => [
            NotifyOnDomainEvent::class,
        ],
        OrderStatusChanged::class => [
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

    /**
     * Integration delivery bus (ShouldQueue / after_commit).
     * Не писать Job::dispatch из UseCase — только event → listener.
     */
    'delivery_listen' => [
        StaffPushDeliveryRequested::class => [
            DeliverStaffPushOnRequested::class,
        ],
        ClientPushDeliveryRequested::class => [
            DeliverClientPushOnRequested::class,
        ],
    ],
];
